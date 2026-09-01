<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Modules\News\DTO\NewsAudience;
use Intranet\Modules\News\DTO\NewsInput;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsAudienceRepository;
use Intranet\Modules\News\Repositories\NewsReadRepository;
use Intranet\Modules\News\Repositories\NewsReportRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\News\Services\NewsReadService;
use Intranet\Modules\News\Services\NewsScheduler;
use Intranet\Modules\News\Services\NewsService;
use Intranet\Modules\News\Services\NewsSlugger;
use PDO;
use Tests\Support\DatabaseTestCase;

final class NewsWorkflowFeatureTest extends DatabaseTestCase
{
    private string $suffix;
    private int $categoryId;
    private int $editorId;
    private int $otherEditorId;
    private int $publisherId;
    private int $approverId;
    private int $unauthorizedId;
    private int $orgMemberId;
    private int $childMemberId;
    private int $groupMemberId;
    private int $rootOrgId;
    private int $childOrgId;
    private int $groupId;
    private int $approverRoleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = bin2hex(random_bytes(5));
        $this->editorId = $this->createUser('editor');
        $this->otherEditorId = $this->createUser('other-editor');
        $this->publisherId = $this->createUser('publisher');
        $this->approverId = $this->createUser('approver');
        $this->unauthorizedId = $this->createUser('unauthorized');
        $this->orgMemberId = $this->createUser('org-member');
        $this->childMemberId = $this->createUser('child-member');
        $this->groupMemberId = $this->createUser('group-member');

        $this->assignRole($this->editorId, 'communication_editor');
        $this->assignRole($this->otherEditorId, 'communication_editor');
        $this->assignRole($this->publisherId, 'communication_publisher');
        $this->assignRole($this->approverId, 'communication_approver');
        $this->approverRoleId = $this->roleId('communication_approver');

        $pdo = self::$connection->pdo();
        $statement = $pdo->prepare("INSERT INTO news_categories (code, slug, name_hu, name_en, sort_order, is_active) VALUES (:code, :slug, 'Teszt', 'Test', 10, 1)");
        $statement->execute(['code' => 'test_' . $this->suffix, 'slug' => 'test-' . $this->suffix]);
        $this->categoryId = (int) $pdo->lastInsertId();

        $this->rootOrgId = $this->createOrg('root', null, 'division');
        $this->childOrgId = $this->createOrg('child', $this->rootOrgId, 'department');
        $closure = $pdo->prepare('INSERT INTO organizational_unit_closure (ancestor_id, descendant_id, depth) VALUES (?, ?, ?)');
        $closure->execute([$this->rootOrgId, $this->rootOrgId, 0]);
        $closure->execute([$this->childOrgId, $this->childOrgId, 0]);
        $closure->execute([$this->rootOrgId, $this->childOrgId, 1]);
        $membership = $pdo->prepare('INSERT INTO user_organizational_units (user_id, organizational_unit_id, is_primary) VALUES (?, ?, 1)');
        $membership->execute([$this->orgMemberId, $this->rootOrgId]);
        $membership->execute([$this->childMemberId, $this->childOrgId]);

        $pdo->prepare('INSERT INTO user_groups (code, name) VALUES (?, ?)')->execute(['group_' . $this->suffix, 'Group ' . $this->suffix]);
        $this->groupId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO user_group_members (group_id, user_id) VALUES (?, ?)')->execute([$this->groupId, $this->groupMemberId]);
    }

    public function testAuthorizedCreationSanitizesHtmlAndAuditsWhileUnauthorizedCreationIsDenied(): void
    {
        $id = $this->serviceFor($this->editorId)->create($this->input(
            new NewsAudience(false, userIds: [$this->editorId]),
            body: '<h2 onclick="bad()">Hello</h2><script>alert(1)</script><p><strong>safe</strong></p>',
        ));
        $news = (new NewsRepository(self::$connection))->find($id);

        self::assertNotNull($news);
        self::assertSame('draft', $news->effectiveState());
        self::assertSame('hu', $news->locale);
        self::assertStringContainsString('<strong>safe</strong>', $news->body);
        self::assertStringNotContainsString('<script', $news->body);
        self::assertStringNotContainsString('onclick', $news->body);
        self::assertSame(1, $this->countRows('audit_logs', "event_type = 'news.created' AND entity_id = " . $id));

        $this->expectException(NewsAccessDenied::class);
        $this->serviceFor($this->unauthorizedId)->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId])));
    }

    public function testOwnNewsCanBeEditedButAnotherEditorsNewsCannot(): void
    {
        $repository = new NewsRepository(self::$connection);
        $service = $this->serviceFor($this->editorId);
        $id = $service->create($this->input(new NewsAudience(false, userIds: [$this->editorId])));
        $service->update($id, $this->input(new NewsAudience(false, userIds: [$this->editorId]), title: 'Updated'), $repository->find($id)?->version ?? 0);
        self::assertSame('Updated', $repository->find($id)?->title);

        $this->expectException(NewsAccessDenied::class);
        $this->serviceFor($this->otherEditorId)->update($id, $this->input(new NewsAudience(false, userIds: [$this->otherEditorId]), title: 'Forbidden'), $repository->find($id)?->version ?? 0);
    }

    public function testDirectPublicationRequiresPublishPermission(): void
    {
        $publisherService = $this->serviceFor($this->publisherId);
        $publishedId = $publisherService->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId])));
        $publisherService->publish($publishedId);
        self::assertSame('published', (new NewsRepository(self::$connection))->find($publishedId)?->status);
        self::assertSame(1, $this->countRows('news_recipients', 'news_id = ' . $publishedId . ' AND user_id = ' . $this->unauthorizedId));

        $editorService = $this->serviceFor($this->editorId);
        $draftId = $editorService->create($this->input(new NewsAudience(false, userIds: [$this->editorId])));
        $this->expectException(NewsAccessDenied::class);
        $editorService->publish($draftId);
    }

    public function testApprovalAndRejectionWorkflowStoreActorsTimestampsReasonAndAuditTrail(): void
    {
        $editor = $this->serviceFor($this->editorId);
        $approver = $this->serviceFor($this->approverId);
        $repository = new NewsRepository(self::$connection);

        $approvedId = $editor->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId])));
        $editor->submitForApproval($approvedId);
        self::assertSame('pending_approval', $repository->find($approvedId)?->effectiveState());
        $approver->approve($approvedId);
        self::assertSame('published', $repository->find($approvedId)?->effectiveState());

        $rejectedId = $editor->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId]), title: 'Reject me'));
        $editor->submitForApproval($rejectedId);
        $approver->reject($rejectedId, 'Needs revision');
        $rejected = $repository->find($rejectedId);
        self::assertSame('rejected', $rejected?->effectiveState());
        self::assertSame('Needs revision', $rejected?->rejectionReason);

        $row = self::$connection->pdo()->query("SELECT submitted_by_user_id, submitted_at, rejected_by_user_id, rejected_at FROM news WHERE id = {$rejectedId}")->fetch();
        self::assertSame($this->editorId, (int) $row['submitted_by_user_id']);
        self::assertNotNull($row['submitted_at']);
        self::assertSame($this->approverId, (int) $row['rejected_by_user_id']);
        self::assertNotNull($row['rejected_at']);
        self::assertSame(2, $this->countRows('news_approval_actions', 'news_id = ' . $rejectedId));
    }

    public function testScheduledPublicationIsProcessedAndExpiredNewsIsHidden(): void
    {
        $service = $this->serviceFor($this->publisherId);
        $id = $service->create($this->input(
            new NewsAudience(false, userIds: [$this->unauthorizedId]),
            publishAt: gmdate('Y-m-d H:i:s', time() + 3600),
        ));
        $service->publish($id);
        $repository = new NewsRepository(self::$connection);
        self::assertSame('scheduled', $repository->find($id)?->status);
        self::assertNotContains($id,array_map('intval',array_column($repository->feedForUser($this->unauthorizedId),'id')));

        self::$connection->pdo()->exec("UPDATE news SET publish_at = UTC_TIMESTAMP(6) - INTERVAL 1 MINUTE WHERE id = {$id}");
        self::assertGreaterThanOrEqual(1, (new NewsScheduler($repository, $service))->run());
        self::assertSame('published', $repository->find($id)?->status);
        self::assertContains($id,array_map('intval',array_column($repository->feedForUser($this->unauthorizedId),'id')));

        self::$connection->pdo()->exec("UPDATE news SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id = {$id}");
        self::assertNotContains($id,array_map('intval',array_column($repository->feedForUser($this->unauthorizedId),'id')));
        self::assertNull($repository->findVisible($id, $this->unauthorizedId));
    }

    public function testAudienceTargetsAreCombinedWithOrAndEnforcedByServerSideQueries(): void
    {
        $id = $this->serviceFor($this->publisherId)->create($this->input(new NewsAudience(
            false,
            organizationalUnitIds: [$this->rootOrgId],
            includeOrganizationalDescendants: true,
            groupIds: [$this->groupId],
            roleIds: [$this->approverRoleId],
            userIds: [$this->unauthorizedId],
        )));
        $this->serviceFor($this->publisherId)->publish($id);
        $repository = new NewsRepository(self::$connection);

        foreach ([$this->orgMemberId, $this->childMemberId, $this->groupMemberId, $this->approverId, $this->unauthorizedId] as $targetedUserId) {
            self::assertNotNull($repository->findVisible($id, $targetedUserId));
        }
        self::assertNull($repository->findVisible($id, $this->otherEditorId));
        self::assertGreaterThanOrEqual(5, $this->countRows('news_recipients', 'news_id = ' . $id));
    }

    public function testCompanyWideNewsIsUniversalIncludingUsersCreatedAfterPublication(): void
    {
        $service=$this->serviceFor($this->publisherId);$id=$service->create($this->input(new NewsAudience(true),title:'Company wide'));$service->publish($id);$repository=new NewsRepository(self::$connection);
        foreach([$this->orgMemberId,$this->childMemberId,$this->groupMemberId,$this->unauthorizedId]as$user){self::assertNotNull($repository->findVisible($id,$user));}
        $late=$this->createUser('late-company-user');$this->assignRole($late,'intranet_user');self::assertSame(0,$this->countRows('news_recipients','news_id='.$id.' AND user_id='.$late));self::assertNotNull($repository->findVisible($id,$late));self::assertContains($id,array_map('intval',array_column($repository->feedForUser($late),'id')));
    }

    public function testOpeningAndExplicitAcknowledgementRemainSeparateAndReportsAreCorrect(): void
    {
        $publisher = $this->serviceFor($this->publisherId);
        $id = $publisher->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId]), requiresAck: true));
        $publisher->publish($id);

        $auth = $this->authFor($this->unauthorizedId);
        $reads = new NewsReadRepository(self::$connection);
        $readService = new NewsReadService(new NewsRepository(self::$connection), $reads, $auth);
        self::assertNotNull($readService->open($id));
        self::assertFalse($reads->hasAcknowledged($id, $this->unauthorizedId));
        self::assertTrue($readService->acknowledge($id));
        self::assertTrue($reads->hasAcknowledged($id, $this->unauthorizedId));

        $reports = new NewsReportRepository(self::$connection);
        $summary = $reports->summary($id);
        self::assertSame(1, $summary['targeted']);
        self::assertSame(1, $summary['readers']);
        self::assertSame(1, $summary['acknowledged']);
        self::assertSame(100.0, $summary['read_rate']);
        self::assertSame(100.0, $summary['acknowledgement_rate']);
        self::assertCount(1, $reports->recipients($id));
        self::assertCount(1, $reports->recipients($id, 'read'));
        self::assertCount(0, $reports->recipients($id, 'unread'));
        self::assertCount(1, $reports->recipients($id, 'acknowledged'));
        self::assertCount(0, $reports->recipients($id, 'unacknowledged'));
    }

    public function testAdminListIsRestrictedByOrganizationalScopeInTheDatabaseQuery(): void
    {
        $scopedApproverId = $this->createUser('scoped-approver');
        self::$connection->pdo()->prepare("INSERT INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id) VALUES (?, ?, 'organizational_unit', ?)")
            ->execute([$scopedApproverId, $this->approverRoleId, $this->rootOrgId]);
        $outsideOrgId = $this->createOrg('outside', null, 'division');
        self::$connection->pdo()->prepare('INSERT INTO organizational_unit_closure (ancestor_id, descendant_id, depth) VALUES (?, ?, 0)')->execute([$outsideOrgId, $outsideOrgId]);

        $publisher = $this->serviceFor($this->publisherId);
        $insideId = $publisher->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId]), title: 'Inside scope', ownerOrgId: $this->childOrgId));
        $outsideId = $publisher->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId]), title: 'Outside scope', ownerOrgId: $outsideOrgId));

        $ids = array_map('intval', array_column((new NewsRepository(self::$connection))->adminList([], $scopedApproverId), 'id'));
        self::assertContains($insideId, $ids);
        self::assertNotContains($outsideId, $ids);
    }

    public function testOrganizationallyScopedEditorCannotCreateCompanyWideOrOutsideAudience(): void
    {
        $scopedEditorId = $this->createUser('scoped-editor');
        self::$connection->pdo()->prepare("INSERT INTO user_role_assignments (user_id, role_id, scope_type, scope_organizational_unit_id) VALUES (?, ?, 'organizational_unit', ?)")
            ->execute([$scopedEditorId, $this->roleId('communication_editor'), $this->rootOrgId]);
        $service = $this->serviceFor($scopedEditorId);

        $insideId = $service->create($this->input(new NewsAudience(false, userIds: [$this->childMemberId]), title: 'Scoped audience'));
        self::assertGreaterThan(0, $insideId);

        try {
            $service->create($this->input(new NewsAudience(true), title: 'Forbidden company audience'));
            self::fail('Company-wide targeting should be denied to a scoped editor.');
        } catch (NewsAccessDenied) {
            self::assertTrue(true);
        }

        $this->expectException(NewsAccessDenied::class);
        $service->create($this->input(new NewsAudience(false, userIds: [$this->unauthorizedId]), title: 'Forbidden outside user'));
    }

    private function serviceFor(int $userId): NewsService
    {
        $auth = $this->authFor($userId);
        $repository = new NewsRepository(self::$connection);
        $audiences = new NewsAudienceRepository(self::$connection);
        $authorizer = new Authorizer($auth, new PermissionGrantRepository(self::$connection));
        return new NewsService(
            self::$connection,
            $repository,
            $audiences,
            new NewsPolicy($auth, $authorizer),
            new NewsContentSanitizer(dirname(__DIR__, 2) . '/storage/cache/htmlpurifier-tests'),
            new NewsSlugger(),
            new AuditLogger(self::$connection),
            $auth,
        );
    }

    private function authFor(int $userId): AuthContext
    {
        $query = self::$connection->pdo()->prepare('SELECT username, display_name, email, locale FROM users WHERE id = ?');
        $query->execute([$userId]);
        $user = $query->fetch();
        $auth = new AuthContext();
        $auth->setUser(new UserIdentity($userId, $user['username'], $user['display_name'], $user['email'], $user['locale']));
        return $auth;
    }

    private function input(
        NewsAudience $audience,
        string $title = 'Test news',
        string $body = '<p>Body</p>',
        ?string $publishAt = null,
        bool $requiresAck = false,
        ?int $ownerOrgId = null,
    ): NewsInput {
        return new NewsInput($this->categoryId, $ownerOrgId ?? $this->rootOrgId, $title, 'Summary', $body, 'hu', false, $requiresAck, $publishAt, null, $audience);
    }

    private function createUser(string $prefix): int
    {
        $username = $prefix . '-' . $this->suffix;
        $query = self::$connection->pdo()->prepare('INSERT INTO users (username, email, display_name, locale, status) VALUES (?, ?, ?, ?, ?)');
        $query->execute([$username, $username . '@example.test', ucfirst($prefix), 'hu', 'active']);
        return (int) self::$connection->pdo()->lastInsertId();
    }

    private function createOrg(string $prefix, ?int $parentId, string $type): int
    {
        $query = self::$connection->pdo()->prepare('INSERT INTO organizational_units (parent_id, code, name, type) VALUES (?, ?, ?, ?)');
        $query->execute([$parentId, $prefix . '_' . $this->suffix, ucfirst($prefix), $type]);
        return (int) self::$connection->pdo()->lastInsertId();
    }

    private function assignRole(int $userId, string $roleCode): void
    {
        self::$connection->pdo()->prepare("INSERT INTO user_role_assignments (user_id, role_id, scope_type) VALUES (?, ?, 'global')")
            ->execute([$userId, $this->roleId($roleCode)]);
    }

    private function roleId(string $code): int
    {
        $query = self::$connection->pdo()->prepare('SELECT id FROM roles WHERE code = ?');
        $query->execute([$code]);
        return (int) $query->fetchColumn();
    }

    private function countRows(string $table, string $where): int
    {
        return (int) self::$connection->pdo()->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn();
    }
}
