<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Entities;

final class News
{
    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'], (int) $row['category_id'], isset($row['owner_organizational_unit_id']) ? (int) $row['owner_organizational_unit_id'] : null,
            isset($row['publication_scope_organizational_unit_id']) ? (int) $row['publication_scope_organizational_unit_id'] : null,
            (int) $row['author_user_id'], (string) $row['slug'], (string) $row['locale'], (string) $row['title'],
            (string) $row['summary'], (string) $row['body'], (string) $row['status'], (string) $row['approval_status'],
            (bool) $row['is_featured'], (bool) $row['is_company_wide'], (bool) $row['requires_acknowledgement'],
            $row['publish_at'] === null ? null : (string) $row['publish_at'],
            $row['published_at'] === null ? null : (string) $row['published_at'],
            $row['expires_at'] === null ? null : (string) $row['expires_at'],
            (string) $row['created_at'], (string) $row['updated_at'], (int) $row['version'],
            isset($row['category_name']) ? (string) $row['category_name'] : '',
            isset($row['category_name_en']) ? (string) $row['category_name_en'] : '',
            isset($row['author_name']) ? (string) $row['author_name'] : '',
            $row['rejection_reason'] === null ? null : (string) $row['rejection_reason'],
            (bool) ($row['is_public'] ?? false),
            (bool) ($row['show_author_public'] ?? true),
            (bool) ($row['comments_enabled'] ?? false),
            (bool) ($row['reactions_enabled'] ?? false),
        );
    }

    public function __construct(
        public readonly int $id,
        public readonly int $categoryId,
        public readonly ?int $ownerOrganizationalUnitId,
        public readonly ?int $publicationScopeOrganizationalUnitId,
        public readonly int $authorUserId,
        public readonly string $slug,
        public readonly string $locale,
        public readonly string $title,
        public readonly string $summary,
        public readonly string $body,
        public readonly string $status,
        public readonly string $approvalStatus,
        public readonly bool $featured,
        public readonly bool $companyWide,
        public readonly bool $requiresAcknowledgement,
        public readonly ?string $publishAt,
        public readonly ?string $publishedAt,
        public readonly ?string $expiresAt,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly int $version,
        public readonly string $categoryName = '',
        public readonly string $categoryNameEn = '',
        public readonly string $authorName = '',
        public readonly ?string $rejectionReason = null,
        public readonly bool $public = false,
        public readonly bool $showAuthorPublic = true,
        public readonly bool $commentsEnabled = false,
        public readonly bool $reactionsEnabled = false,
    ) {
    }

    public function effectiveState(): string
    {
        if ($this->status === 'archived') { return 'archived'; }
        if ($this->status === 'published') { return 'published'; }
        if ($this->status === 'scheduled') { return 'scheduled'; }
        return match ($this->approvalStatus) {
            'pending_approval' => 'pending_approval',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'draft',
        };
    }
}
