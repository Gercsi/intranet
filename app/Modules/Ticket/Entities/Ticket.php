<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Entities;

final class Ticket
{
    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'], (string) $row['public_id'], (string) $row['title'], (string) $row['description'],
            (int) $row['creator_user_id'], (int) $row['requester_user_id'], (int) $row['requester_organizational_unit_id'],
            (int) $row['destination_organizational_unit_id'], isset($row['queue_id']) ? (int) $row['queue_id'] : null,
            isset($row['assignee_user_id']) ? (int) $row['assignee_user_id'] : null, (int) $row['category_id'],
            isset($row['subcategory_id']) ? (int) $row['subcategory_id'] : null, (int) $row['priority_id'],
            (int) $row['status_id'], (int) $row['workflow_id'], isset($row['form_template_id']) ? (int) $row['form_template_id'] : null,
            isset($row['waiting_reason_id']) ? (int) $row['waiting_reason_id'] : null, (string) ($row['visibility'] ?? 'normal'),
            (string) $row['created_at'], (string) $row['updated_at'], (int) $row['version'],
            (string) ($row['status_code'] ?? ''), (string) ($row['status_name'] ?? ''), (string) ($row['status_color'] ?? 'secondary'),
            (string) ($row['priority_code'] ?? ''), (string) ($row['priority_name'] ?? ''), (string) ($row['priority_color'] ?? 'secondary'),
            (string) ($row['category_name'] ?? ''), (string) ($row['subcategory_name'] ?? ''),
            (string) ($row['requester_name'] ?? ''), (string) ($row['creator_name'] ?? ''), (string) ($row['assignee_name'] ?? ''),
            (string) ($row['destination_name'] ?? ''), (string) ($row['queue_name'] ?? ''),
            $row['due_at'] === null ? null : (string) $row['due_at'],
            $row['resolved_at'] === null ? null : (string) $row['resolved_at'],
            $row['closed_at'] === null ? null : (string) $row['closed_at'],
            $row['cancelled_at'] === null ? null : (string) $row['cancelled_at'],
        );
    }

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $title,
        public readonly string $description,
        public readonly int $creatorUserId,
        public readonly int $requesterUserId,
        public readonly int $requesterOrganizationalUnitId,
        public readonly int $destinationOrganizationalUnitId,
        public readonly ?int $queueId,
        public readonly ?int $assigneeUserId,
        public readonly int $categoryId,
        public readonly ?int $subcategoryId,
        public readonly int $priorityId,
        public readonly int $statusId,
        public readonly int $workflowId,
        public readonly ?int $formTemplateId,
        public readonly ?int $waitingReasonId,
        public readonly string $visibility,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly int $version,
        public readonly string $statusCode = '',
        public readonly string $statusName = '',
        public readonly string $statusColor = 'secondary',
        public readonly string $priorityCode = '',
        public readonly string $priorityName = '',
        public readonly string $priorityColor = 'secondary',
        public readonly string $categoryName = '',
        public readonly string $subcategoryName = '',
        public readonly string $requesterName = '',
        public readonly string $creatorName = '',
        public readonly string $assigneeName = '',
        public readonly string $destinationName = '',
        public readonly string $queueName = '',
        public readonly ?string $dueAt = null,
        public readonly ?string $resolvedAt = null,
        public readonly ?string $closedAt = null,
        public readonly ?string $cancelledAt = null,
    ) {
    }
}
