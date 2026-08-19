<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\DTO;

final class TicketInput
{
    /** @param array<string, mixed> $fieldValues */
    public function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly int $requesterUserId,
        public readonly int $requesterOrganizationalUnitId,
        public readonly int $requestedDestinationOrganizationalUnitId,
        public readonly int $categoryId,
        public readonly ?int $subcategoryId,
        public readonly ?int $priorityId,
        public readonly string $visibility,
        public readonly array $fieldValues = [],
    ) {
    }
}
