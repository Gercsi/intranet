<?php

declare(strict_types=1);

namespace Intranet\Modules\News\DTO;

final class NewsAudience
{
    /** @param list<int> $organizationalUnitIds @param list<int> $groupIds @param list<int> $roleIds @param list<int> $userIds */
    public function __construct(
        public readonly bool $companyWide,
        public readonly array $organizationalUnitIds = [],
        public readonly bool $includeOrganizationalDescendants = true,
        public readonly array $groupIds = [],
        public readonly array $roleIds = [],
        public readonly array $userIds = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return !$this->companyWide && $this->organizationalUnitIds === [] && $this->groupIds === [] && $this->roleIds === [] && $this->userIds === [];
    }
}
