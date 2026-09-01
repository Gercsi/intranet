<?php

declare(strict_types=1);

namespace Intranet\Modules\News\DTO;

final class NewsInput
{
    public function __construct(
        public readonly int $categoryId,
        public readonly ?int $ownerOrganizationalUnitId,
        public readonly string $title,
        public readonly string $summary,
        public readonly string $body,
        public readonly string $locale,
        public readonly bool $featured,
        public readonly bool $requiresAcknowledgement,
        public readonly ?string $publishAt,
        public readonly ?string $expiresAt,
        public readonly NewsAudience $audience,
        public readonly ?string $translationGroupId = null,
        public readonly bool $public = false,
        public readonly bool $showAuthorPublic = true,
        public readonly bool $commentsEnabled = false,
        public readonly bool $reactionsEnabled = false,
    ) {
    }
}
