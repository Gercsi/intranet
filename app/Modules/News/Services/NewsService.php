<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Database\Connection;
use Intranet\Modules\News\DTO\NewsInput;
use Intranet\Modules\News\Entities\News;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsAudienceRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use RuntimeException;

final class NewsService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly NewsRepository $news,
        private readonly NewsAudienceRepository $audiences,
        private readonly NewsPolicy $policy,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly NewsSlugger $slugger,
        private readonly AuditLogger $audit,
        private readonly AuthContext $auth,
    ) {
    }

    public function create(NewsInput $input, array $auditContext = []): int
    {
        $actor = $this->requireActor();
        if (!$this->policy->canCreate($input->ownerOrganizationalUnitId)) { throw new NewsAccessDenied('news.create denied'); }
        $this->assertPublicAccess($input);
        $this->assertAudienceScope($input->audience, $input->ownerOrganizationalUnitId, ['news.create']);
        $input = $this->sanitize($input);
        return $this->connection->transaction(function () use ($input, $actor, $auditContext): int {
            $id = $this->news->create($input, $actor, $this->slugger->slug($input->title));
            $this->audiences->replace($id, $input->audience);
            $this->audit->record('news.created', $actor, 'news', (string) $id, newValues: ['title' => $input->title, 'locale' => $input->locale], metadata: $auditContext);
            $this->audit->record('news.audience_updated', $actor, 'news', (string) $id, newValues: $this->audienceArray($input), metadata: $auditContext);
            return $id;
        });
    }

    public function update(int $id, NewsInput $input, int $version, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $existing = $this->requireNews($id);
        if (!$this->policy->canEdit($existing)) { throw new NewsAccessDenied('news.edit denied'); }
        if ($existing->public !== $input->public && !$this->policy->canPublishPublic($existing->ownerOrganizationalUnitId)) { throw new NewsAccessDenied('news.publish_public denied'); }
        $this->assertPublicAccess($input);
        if (!in_array($existing->effectiveState(), ['draft','rejected'], true)) { throw new RuntimeException('Only draft or rejected news can be edited.'); }
        $this->assertAudienceScope($input->audience, $input->ownerOrganizationalUnitId, ['news.edit', 'news.edit_own']);
        $input = $this->sanitize($input);
        $oldAudience = $this->audiences->get($id, $existing->companyWide);
        $this->connection->transaction(function () use ($id, $input, $version, $actor, $existing, $oldAudience, $auditContext): void {
            $this->news->update($id, $input, $version);
            $this->audiences->replace($id, $input->audience);
            $this->audit->record('news.updated', $actor, 'news', (string) $id,
                oldValues: ['title' => $existing->title, 'publish_at' => $existing->publishAt],
                newValues: ['title' => $input->title, 'publish_at' => $input->publishAt], metadata: $auditContext);
            if ($existing->publishAt !== $input->publishAt) {
                $this->audit->record('news.publish_time_updated', $actor, 'news', (string) $id,
                    oldValues: ['publish_at' => $existing->publishAt], newValues: ['publish_at' => $input->publishAt], metadata: $auditContext);
            }
            if (json_encode($oldAudience) !== json_encode($input->audience)) {
                $this->audit->record('news.audience_updated', $actor, 'news', (string) $id,
                    oldValues: ['audience' => $oldAudience], newValues: $this->audienceArray($input), metadata: $auditContext);
            }
        });
    }

    public function submitForApproval(int $id, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $news = $this->requireNews($id);
        if (!$this->policy->canSubmit($news)) { throw new NewsAccessDenied('news.submit_for_approval denied'); }
        if (!in_array($news->effectiveState(), ['draft','rejected'], true)) { throw new RuntimeException('News is not in a submittable state.'); }
        $this->assertAudienceScope($this->audiences->get($id, $news->companyWide), $news->ownerOrganizationalUnitId, ['news.submit_for_approval']);
        $now = $this->now();
        $this->connection->transaction(function () use ($id, $actor, $now, $auditContext): void {
            $this->news->transition($id, ['status' => 'draft', 'approval_status' => 'pending_approval', 'submitted_by_user_id' => $actor, 'submitted_at' => $now, 'rejection_reason' => null]);
            $this->news->recordApprovalAction($id, $actor, 'submitted');
            $this->audit->record('news.submitted_for_approval', $actor, 'news', (string) $id, newValues: ['approval_status' => 'pending_approval'], metadata: $auditContext);
        });
    }

    public function approve(int $id, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $news = $this->requireNews($id);
        if (!$this->policy->canApprove($news)) { throw new NewsAccessDenied('news.approve denied'); }
        if ($news->public && !$this->policy->canPublishPublic($news->ownerOrganizationalUnitId)) { throw new NewsAccessDenied('news.publish_public denied'); }
        if ($news->approvalStatus !== 'pending_approval') { throw new RuntimeException('News is not pending approval.'); }
        $this->assertAudienceScope($this->audiences->get($id, $news->companyWide), $news->ownerOrganizationalUnitId, ['news.approve']);
        $publicationScope = $this->publicationScope('news.approve', $news->ownerOrganizationalUnitId);
        $scheduled = $this->isFuture($news->publishAt);
        $now = $this->now();
        $this->connection->transaction(function () use ($id, $actor, $news, $scheduled, $now, $publicationScope, $auditContext): void {
            $this->news->transition($id, [
                'status' => $scheduled ? 'scheduled' : 'published', 'approval_status' => 'approved',
                'approved_by_user_id' => $actor, 'approved_at' => $now,
                'published_by_user_id' => $actor, 'published_at' => $scheduled ? null : $now,
                'publication_scope_organizational_unit_id' => $publicationScope,
            ]);
            $this->news->recordApprovalAction($id, $actor, 'approved');
            if (!$scheduled) { $this->audiences->materializeRecipients($id, $news->companyWide, $publicationScope); }
            $this->audit->record('news.approved', $actor, 'news', (string) $id, newValues: ['status' => $scheduled ? 'scheduled' : 'published'], metadata: $auditContext);
            if (!$scheduled) {
                $this->audit->record('news.published', $actor, 'news', (string) $id, newValues: ['status' => 'published', 'source' => 'approval'], metadata: $auditContext);
            }
        });
    }

    public function reject(int $id, ?string $reason, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $news = $this->requireNews($id);
        if (!$this->policy->canApprove($news)) { throw new NewsAccessDenied('news.approve denied'); }
        if ($news->approvalStatus !== 'pending_approval') { throw new RuntimeException('News is not pending approval.'); }
        $now = $this->now();
        $reason = trim((string) $reason) ?: null;
        $this->connection->transaction(function () use ($id, $actor, $reason, $now, $auditContext): void {
            $this->news->transition($id, ['status' => 'draft', 'approval_status' => 'rejected', 'rejected_by_user_id' => $actor, 'rejected_at' => $now, 'rejection_reason' => $reason]);
            $this->news->recordApprovalAction($id, $actor, 'rejected', $reason);
            $this->audit->record('news.rejected', $actor, 'news', (string) $id, newValues: ['approval_status' => 'rejected', 'reason' => $reason], metadata: $auditContext);
        });
    }

    public function publish(int $id, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $news = $this->requireNews($id);
        if (!$this->policy->canPublish($news)) { throw new NewsAccessDenied('news.publish denied'); }
        if ($news->public && !$this->policy->canPublishPublic($news->ownerOrganizationalUnitId)) { throw new NewsAccessDenied('news.publish_public denied'); }
        if ($news->status === 'archived') { throw new RuntimeException('Archived news cannot be published.'); }
        $this->assertAudienceScope($this->audiences->get($id, $news->companyWide), $news->ownerOrganizationalUnitId, ['news.publish']);
        $publicationScope = $this->publicationScope('news.publish', $news->ownerOrganizationalUnitId);
        $scheduled = $this->isFuture($news->publishAt);
        $now = $this->now();
        $this->connection->transaction(function () use ($id, $actor, $news, $scheduled, $now, $publicationScope, $auditContext): void {
            $this->news->transition($id, [
                'status' => $scheduled ? 'scheduled' : 'published', 'approval_status' => 'not_required',
                'published_by_user_id' => $actor, 'published_at' => $scheduled ? null : $now,
                'publication_scope_organizational_unit_id' => $publicationScope,
            ]);
            $this->news->recordApprovalAction($id, $actor, $scheduled ? 'scheduled' : 'direct_published');
            if (!$scheduled) { $this->audiences->materializeRecipients($id, $news->companyWide, $publicationScope); }
            $this->audit->record($scheduled ? 'news.scheduled' : 'news.published', $actor, 'news', (string) $id, newValues: ['status' => $scheduled ? 'scheduled' : 'published'], metadata: $auditContext);
        });
    }

    public function archive(int $id, array $auditContext = []): void
    {
        $actor = $this->requireActor();
        $news = $this->requireNews($id);
        if (!$this->policy->canArchive($news)) { throw new NewsAccessDenied('news.archive denied'); }
        $this->connection->transaction(function () use ($id, $actor, $auditContext): void {
            $this->news->transition($id, ['status' => 'archived', 'archived_at' => $this->now()]);
            $this->news->recordApprovalAction($id, $actor, 'archived');
            $this->audit->record('news.archived', $actor, 'news', (string) $id, newValues: ['status' => 'archived'], metadata: $auditContext);
        });
    }

    public function publishScheduled(News $news): void
    {
        if ($news->status !== 'scheduled' || $this->isFuture($news->publishAt)) { return; }
        $this->connection->transaction(function () use ($news): void {
            $this->news->transition($news->id, ['status' => 'published', 'published_at' => $this->now()]);
            $count = $this->audiences->materializeRecipients($news->id, $news->companyWide, $news->publicationScopeOrganizationalUnitId);
            $this->audit->record('news.published_by_scheduler', null, 'news', (string) $news->id, newValues: ['status' => 'published'], metadata: ['recipient_count' => $count]);
        });
    }

    private function requireActor(): int
    {
        return $this->auth->id() ?? throw new NewsAccessDenied('Authentication required.');
    }

    private function requireNews(int $id): News
    {
        return $this->news->find($id) ?? throw new RuntimeException('News not found.');
    }

    private function sanitize(NewsInput $input): NewsInput
    {
        return new NewsInput($input->categoryId, $input->ownerOrganizationalUnitId, $input->title, $input->summary,
            $this->sanitizer->sanitize($input->body), $input->locale, $input->featured, $input->requiresAcknowledgement,
            $input->publishAt, $input->expiresAt, $input->audience, $input->translationGroupId,
            $input->public, $input->showAuthorPublic,$input->commentsEnabled,$input->reactionsEnabled);
    }

    private function isFuture(?string $date): bool
    {
        return $date !== null && strtotime($date . ' UTC') > time();
    }

    private function assertPublicAccess(NewsInput $input): void
    {
        if (!$input->public) { return; }
        if ($input->commentsEnabled || $input->reactionsEnabled) { throw new RuntimeException('Public news cannot enable comments or reactions.'); }
        if (!$this->policy->canPublishPublic($input->ownerOrganizationalUnitId)) {
            throw new NewsAccessDenied('news.publish_public denied');
        }
        if (!$input->audience->companyWide || $input->audience->organizationalUnitIds !== [] || $input->audience->groupIds !== [] || $input->audience->roleIds !== [] || $input->audience->userIds !== []) {
            throw new RuntimeException('Public news must target only the whole company.');
        }
    }

    private function now(): string { return gmdate('Y-m-d H:i:s'); }
    /** @param list<string> $permissions */
    private function assertAudienceScope(\Intranet\Modules\News\DTO\NewsAudience $audience, ?int $ownerOrganizationalUnitId, array $permissions): void
    {
        foreach ($permissions as $permission) {
            if ($this->policy->hasGlobalPermission($permission)) { return; }
        }
        if ($ownerOrganizationalUnitId === null || !$this->audiences->isRestrictedToOrganizationalUnit($audience, $ownerOrganizationalUnitId)) {
            throw new NewsAccessDenied('News audience exceeds the permitted organizational scope.');
        }
    }
    private function publicationScope(string $permission, ?int $ownerOrganizationalUnitId): ?int
    {
        return $this->policy->hasGlobalPermission($permission) ? null : $ownerOrganizationalUnitId;
    }
    /** @return array<string, mixed> */
    private function audienceArray(NewsInput $input): array { return ['audience' => $input->audience]; }
}
