<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Database\Connection;
use Intranet\Modules\Booking\Policies\BookingPolicy;
use Intranet\Modules\Booking\Repositories\BookingRepository;
use PDO;
use RuntimeException;
final class BookingService
{
    public function __construct(private readonly Connection $db, private readonly BookingRepository $repo, private readonly BookingPolicy $policy, private readonly AuthContext $auth, private readonly AuditLogger $audit, private readonly BookingNotificationService $notifications)
    {
    }
    /** @param array<string,mixed> $data */
    public function saveResource(array $data): int
    {
        $id = (int) ($data['id'] ?? 0);
        $owner = (int) ($data['owner_organizational_unit_id'] ?? 0);
        $existing = $id ? $this->repo->resource($id) : null;
        if ($owner < 1 || !$this->policy->can('booking.manage_resources', $owner) || $existing && !$this->policy->can('booking.manage_resources', (int) $existing['owner_organizational_unit_id'])) {
            throw new RuntimeException('403');
        }
        $name = trim((string) ($data['name'] ?? ''));
        $type = (int) ($data['resource_type_id'] ?? 0);
        $slot = max(5, (int) ($data['slot_length_minutes'] ?? 30));
        $minimum = max(5, (int) ($data['minimum_duration_minutes'] ?? $slot));
        $maximum = max($minimum, (int) ($data['maximum_duration_minutes'] ?? 120));
        $capacity = max(1, (int) ($data['capacity'] ?? 1));
        $mode = in_array($data['capacity_mode'] ?? '', ['exclusive', 'capacity', 'quantity'], true) ? $data['capacity_mode'] : 'exclusive';
        if ($name === '' || $type < 1) {
            throw new RuntimeException('A név és az erőforrástípus kötelező.');
        }
        if ($mode === 'exclusive') {
            $capacity = 1;
        }
        $timezone = (string) ($data['timezone'] ?? 'Europe/Budapest');
        try {
            new DateTimeZone($timezone);
        } catch (\Throwable) {
            throw new RuntimeException('Érvénytelen időzóna.');
        }
        $image = $this->safeUrl((string) ($data['image_url'] ?? ''));
        $reminders = $this->positiveIntList((string) ($data['reminder_offsets'] ?? '1440,120'));
        return $this->db->transaction(function (PDO $p) use ($data, $id, $owner, $name, $type, $slot, $minimum, $maximum, $capacity, $mode, $timezone, $image, $reminders, $existing) {
            $values = [$type, $name, trim((string) ($data['description'] ?? '')) ?: null, trim((string) ($data['location'] ?? '')) ?: null, $owner, ($data['contact_user_id'] ?? '') !== '' ? (int) $data['contact_user_id'] : null, $image ?: null, $timezone, $mode, $capacity, $slot, $minimum, $maximum, max(0, (int) ($data['minimum_advance_minutes'] ?? 0)), max(1, (int) ($data['maximum_advance_days'] ?? 90)), max(0, (int) ($data['buffer_before_minutes'] ?? 0)), max(0, (int) ($data['buffer_after_minutes'] ?? 0)), (int) !empty($data['approval_required']), ($data['approver_user_id'] ?? '') !== '' ? (int) $data['approver_user_id'] : null, ($data['approver_role_id'] ?? '') !== '' ? (int) $data['approver_role_id'] : null, (int) !empty($data['waitlist_enabled']), json_encode($reminders, JSON_THROW_ON_ERROR), (int) !empty($data['is_active'])];
            if ($id) {
                $q = $p->prepare('UPDATE booking_resources SET resource_type_id=?,name=?,description=?,location=?,owner_organizational_unit_id=?,contact_user_id=?,image_url=?,timezone=?,capacity_mode=?,capacity=?,slot_length_minutes=?,minimum_duration_minutes=?,maximum_duration_minutes=?,minimum_advance_minutes=?,maximum_advance_days=?,buffer_before_minutes=?,buffer_after_minutes=?,approval_required=?,approver_user_id=?,approver_role_id=?,waitlist_enabled=?,reminder_offsets_json=?,is_active=? WHERE id=?');
                $q->execute([...$values, $id]);
            } else {
                $q = $p->prepare('INSERT INTO booking_resources(resource_type_id,name,description,location,owner_organizational_unit_id,contact_user_id,image_url,timezone,capacity_mode,capacity,slot_length_minutes,minimum_duration_minutes,maximum_duration_minutes,minimum_advance_minutes,maximum_advance_days,buffer_before_minutes,buffer_after_minutes,approval_required,approver_user_id,approver_role_id,waitlist_enabled,reminder_offsets_json,is_active,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $q->execute([...$values, $this->actor()]);
                $id = (int) $p->lastInsertId();
            }
            $p->prepare('DELETE FROM booking_resource_audiences WHERE resource_id=?')->execute([$id]);
            $insert = $p->prepare('INSERT INTO booking_resource_audiences(resource_id,audience_type,target_id,include_descendants) VALUES(?,?,?,?)');
            $audiences = 0;
            if (!empty($data['company_wide'])) {
                $insert->execute([$id, 'company', null, 0]);
                $audiences++;
            }
            foreach (['organization' => 'organizational_unit_ids', 'group' => 'group_ids', 'role' => 'role_ids', 'user' => 'user_ids'] as $typeName => $key) {
                foreach ($this->ids($data[$key] ?? []) as $target) {
                    $insert->execute([$id, $typeName, $target, $typeName === 'organization' && !empty($data['include_descendants']) ? 1 : 0]);
                    $audiences++;
                }
            }
            if ($audiences < 1) {
                $insert->execute([$id, 'company', null, 0]);
            }
            $this->audit->record($existing ? 'booking.resource.updated' : 'booking.resource.created', $this->actor(), 'booking_resource', (string) $id, newValues: ['name' => $name, 'owner' => $owner]);
            return $id;
        });
    }
    /** @param array<string,mixed> $data */
    public function saveType(array $data): int
    {
        if (!$this->policy->canAny('booking.manage_resources')) {
            throw new RuntimeException('403');
        }
        $code = strtolower(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,79}$/', $code) || $name === '') {
            throw new RuntimeException('Érvénytelen típus.');
        }
        $q = $this->db->pdo()->prepare('INSERT INTO booking_resource_types(code,name,icon,is_active,sort_order) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),icon=VALUES(icon),is_active=VALUES(is_active),sort_order=VALUES(sort_order),id=LAST_INSERT_ID(id)');
        $q->execute([$code, $name, trim((string) ($data['icon'] ?? '')) ?: null, (int) !empty($data['is_active']), (int) ($data['sort_order'] ?? 0)]);
        $id = (int) $this->db->pdo()->lastInsertId();
        $this->audit->record('booking.resource_type.saved', $this->actor(), 'booking_resource_type', (string) $id);
        return $id;
    }
    /** @param array<string,mixed> $data */
    public function saveAvailability(int $resource, array $data): int
    {
        $r = $this->managed($resource, 'booking.manage_calendar');
        $weekday = (int) ($data['weekday'] ?? 0);
        $start = (string) ($data['starts_at'] ?? '');
        $end = (string) ($data['ends_at'] ?? '');
        if ($weekday < 1 || $weekday > 7 || !preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $end <= $start) {
            throw new RuntimeException('Érvénytelen időablak.');
        }
        $q = $this->db->pdo()->prepare('INSERT INTO booking_availability_rules(resource_id,weekday,starts_at,ends_at,effective_from,effective_until,is_active) VALUES(?,?,?,?,?,?,1)');
        $q->execute([$r['id'], $weekday, $start, $end, $data['effective_from'] ?? '' ?: null, $data['effective_until'] ?? '' ?: null]);
        $id = (int) $this->db->pdo()->lastInsertId();
        $this->audit->record('booking.availability.changed', $this->actor(), 'booking_resource', (string) $resource);
        return $id;
    }
    /** @param array<string,mixed> $data */
    public function saveOverride(int $resource, array $data): int
    {
        $this->managed($resource, 'booking.manage_calendar');
        $type = in_array($data['override_type'] ?? '', ['closed', 'extra_open', 'blocked', 'maintenance', 'leave', 'holiday'], true) ? $data['override_type'] : '';
        $date = (string) ($data['override_date'] ?? '');
        if (!$type || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new RuntimeException('Érvénytelen kivétel.');
        }
        $start = $data['starts_at'] ?? '' ?: null;
        $end = $data['ends_at'] ?? '' ?: null;
        if (($start === null) !== ($end === null) || $start !== null && $end <= $start) {
            throw new RuntimeException('Érvénytelen kivétel-időtartam.');
        }
        $q = $this->db->pdo()->prepare('INSERT INTO booking_availability_overrides(resource_id,override_date,starts_at,ends_at,override_type,reason,created_by) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$resource, $date, $start, $end, $type, trim((string) ($data['reason'] ?? '')) ?: null, $this->actor()]);
        $id = (int) $this->db->pdo()->lastInsertId();
        $this->audit->record('booking.availability.changed', $this->actor(), 'booking_resource', (string) $resource, newValues: ['override' => $type, 'date' => $date]);
        return $id;
    }
    /** @param array<string,mixed> $data */
    public function saveField(int $resource, array $data): int
    {
        $this->managed($resource, 'booking.manage_resources');
        $key = strtolower(trim((string) ($data['field_key'] ?? '')));
        $label = trim((string) ($data['label'] ?? ''));
        $type = in_array($data['field_type'] ?? '', ['text', 'textarea', 'number', 'select', 'checkbox', 'date'], true) ? $data['field_type'] : '';
        if (!preg_match('/^[a-z][a-z0-9_]{1,99}$/', $key) || $label === '' || !$type) {
            throw new RuntimeException('Érvénytelen egyedi mező.');
        }
        $options = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['options'] ?? '')) ?: [])));
        $q = $this->db->pdo()->prepare('INSERT INTO booking_custom_fields(resource_id,field_key,label,field_type,help_text,options_json,is_required,sort_order) VALUES(?,?,?,?,?,?,?,?)');
        $q->execute([$resource, $key, $label, $type, trim((string) ($data['help_text'] ?? '')) ?: null, json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (int) !empty($data['is_required']), (int) ($data['sort_order'] ?? 0)]);
        return (int) $this->db->pdo()->lastInsertId();
    }
    /** @return list<array{start:string,end:string,value:string,label:string,available:int}> */
    public function slots(int $resourceId, int $user, string $date, ?int $duration = null): array
    {
        $resource = $this->repo->visibleResource($resourceId, $user) ?? throw new RuntimeException('404');
        $tz = new DateTimeZone((string) $resource['timezone']);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        if (!$day || $day->format('Y-m-d') !== $date) {
            throw new RuntimeException('Érvénytelen dátum.');
        }
        $duration = $this->duration($resource, $duration);
        $windows = $this->windows($resource, $day);
        $result = [];
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach ($windows as [$from, $to]) {
            $cursor = new DateTimeImmutable($date . ' ' . $from, $tz);
            $limit = new DateTimeImmutable($date . ' ' . $to, $tz);
            while ($cursor->modify('+' . $duration . ' minutes') <= $limit) {
                $end = $cursor->modify('+' . $duration . ' minutes');
                $utcStart = $cursor->setTimezone(new DateTimeZone('UTC'));
                $utcEnd = $end->setTimezone(new DateTimeZone('UTC'));
                if ($this->advanceAllowed($resource, $utcStart, $now) && !$this->blocked($resourceId, $cursor, $end) && ($available = $this->remainingCapacity($resource, $utcStart, $utcEnd)) > 0) {
                    $result[] = ['start' => $utcStart->format('Y-m-d H:i:s'), 'end' => $utcEnd->format('Y-m-d H:i:s'), 'value' => $cursor->format('Y-m-d\TH:i'), 'label' => $cursor->format('H:i') . '–' . $end->format('H:i'), 'available' => $available];
                }
                $cursor = $cursor->modify('+' . (int) $resource['slot_length_minutes'] . ' minutes');
            }
        }
        return $result;
    }
    /** @param array<string,mixed> $data @return list<int> */
    public function create(int $resourceId, array $data): array
    {
        $user = $this->actor();
        if (!$this->policy->canAny('booking.create')) {
            throw new RuntimeException('403');
        }
        $resource = $this->repo->visibleResource($resourceId, $user) ?? throw new RuntimeException('404');
        $tz = new DateTimeZone((string) $resource['timezone']);
        $startRaw = (string) ($data['starts_at'] ?? '');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $startRaw, $tz) ?: DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startRaw, $tz);
        if (!$start) {
            throw new RuntimeException('Érvénytelen kezdési idő.');
        }
        $duration = $this->duration($resource, (int) ($data['duration_minutes'] ?? 0));
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException('A foglalás megnevezése kötelező.');
        }
        $recurrence = in_array($data['recurrence_type'] ?? '', ['weekly', 'biweekly', 'monthly'], true) ? $data['recurrence_type'] : 'none';
        if ($recurrence !== 'none' && !$this->policy->can('booking.manage_calendar', (int) $resource['owner_organizational_unit_id'])) {
            throw new RuntimeException('403');
        }
        $occurrences = $this->occurrences($start, $recurrence, (string) ($data['recurrence_until'] ?? ''), (int) ($data['occurrence_count'] ?? 0));
        $ids = $this->db->transaction(function (PDO $p) use ($resource, $data, $user, $duration, $quantity, $title, $recurrence, $occurrences, $tz) {
            $lock = $p->prepare('SELECT id FROM booking_resources WHERE id=? FOR UPDATE');
            $lock->execute([$resource['id']]);
            $series = null;
            if ($recurrence !== 'none') {
                $s = $p->prepare('INSERT INTO booking_recurrence_series(resource_id,created_by,recurrence_type,occurrence_count,recurrence_until) VALUES(?,?,?,?,?)');
                $s->execute([$resource['id'], $user, $recurrence, count($occurrences), $data['recurrence_until'] ?? '' ?: null]);
                $series = (int) $p->lastInsertId();
            }
            $fields = $this->repo->fields((int) $resource['id']);
            $values = $this->validatedFields($fields, is_array($data['custom'] ?? null) ? $data['custom'] : []);
            $insert = $p->prepare('INSERT INTO resource_bookings(public_id,resource_id,user_id,recurrence_series_id,starts_at,ends_at,quantity,participant_count,title,notes,status,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $saveValue = $p->prepare('INSERT INTO booking_custom_values(booking_id,field_id,value_json) VALUES(?,?,?)');
            $ids = [];
            foreach ($occurrences as $localStart) {
                $localEnd = $localStart->modify('+' . $duration . ' minutes');
                $utcStart = $localStart->setTimezone(new DateTimeZone('UTC'));
                $utcEnd = $localEnd->setTimezone(new DateTimeZone('UTC'));
                if (!$this->advanceAllowed($resource, $utcStart, new DateTimeImmutable('now', new DateTimeZone('UTC'))) || !$this->withinAvailability($resource, $localStart, $localEnd) || $this->blocked((int) $resource['id'], $localStart, $localEnd)) {
                    throw new RuntimeException('Az egyik időpont nem foglalható.');
                }
                if ($quantity > $this->remainingCapacity($resource, $utcStart, $utcEnd)) {
                    throw new RuntimeException('Az időpont már foglalt vagy nincs elegendő kapacitás.');
                }
                $status = !empty($resource['approval_required']) ? 'pending' : 'confirmed';
                $insert->execute([$this->uuid(), $resource['id'], $user, $series, $utcStart->format('Y-m-d H:i:s'), $utcEnd->format('Y-m-d H:i:s'), $quantity, max(1, (int) ($data['participant_count'] ?? 1)), $title, trim((string) ($data['notes'] ?? '')) ?: null, $status, $user]);
                $booking = (int) $p->lastInsertId();
                foreach ($values as $field => $value) {
                    $saveValue->execute([$booking, $field, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
                }
                $ids[] = $booking;
            }
            return $ids;
        });
        foreach ($ids as $id) {
            $payload = ['resource' => $resource['name'], 'time' => $start->format('Y-m-d H:i')];
            $this->notifications->emit('booking.created', $id, [$user], $payload);
            if (!empty($resource['approval_required'])) {
                $this->notifications->emit('booking.created', $id, $this->approvers($resource), $payload);
            }
            $this->audit->record('booking.created', $user, 'resource_booking', (string) $id, newValues: ['resource_id' => $resourceId, 'recurrence' => $recurrence]);
        }
        return $ids;
    }
    public function decide(int $id, string $decision, string $reason = ''): void
    {
        $booking = $this->repo->booking($id) ?? throw new RuntimeException('404');
        if ($booking['status'] !== 'pending' || !$this->canApprove($booking)) {
            throw new RuntimeException('403');
        }
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Érvénytelen döntés.');
        }
        if ($decision === 'rejected' && trim($reason) === '') {
            throw new RuntimeException('Az elutasítás indoklása kötelező.');
        }
        $status = $decision === 'approved' ? 'confirmed' : 'rejected';
        $column = $decision === 'approved' ? 'approved' : 'rejected';
        $q = $this->db->pdo()->prepare("UPDATE resource_bookings SET status=?,{$column}_by=?,{$column}_at=UTC_TIMESTAMP(6),rejection_reason=? WHERE id=? AND status='pending'");
        $q->execute([$status, $this->actor(), $decision === 'rejected' ? trim($reason) : null, $id]);
        $this->notifications->emit('booking.' . $decision, $id, [(int) $booking['user_id']], ['resource' => $booking['resource_name'], 'time' => $booking['starts_at']]);
        $this->audit->record('booking.' . $decision, $this->actor(), 'resource_booking', (string) $id, newValues: ['reason' => $reason]);
    }
    public function cancel(int $id, string $reason = ''): void
    {
        $booking = $this->repo->booking($id) ?? throw new RuntimeException('404');
        $own = $this->policy->owns($booking) && $this->policy->canAny('booking.cancel_own');
        $manage = $this->policy->can('booking.manage', (int) $booking['owner_organizational_unit_id']);
        if (!$own && !$manage) {
            throw new RuntimeException('403');
        }
        if (!in_array($booking['status'], ['pending', 'confirmed'], true)) {
            throw new RuntimeException('Ez a foglalás már nem mondható le.');
        }
        $this->db->pdo()->prepare("UPDATE resource_bookings SET status='cancelled',cancelled_by=?,cancelled_at=UTC_TIMESTAMP(6),cancellation_reason=? WHERE id=?")->execute([$this->actor(), trim($reason) ?: null, $id]);
        $this->notifications->emit('booking.cancelled', $id, [(int) $booking['user_id']], ['resource' => $booking['resource_name'], 'time' => $booking['starts_at']]);
        $this->notifyWaitlist($booking);
        $this->audit->record('booking.cancelled', $this->actor(), 'resource_booking', (string) $id, newValues: ['reason' => $reason]);
    }
    public function changeStatus(int $id, string $status): void
    {
        $booking = $this->repo->booking($id) ?? throw new RuntimeException('404');
        if (!$this->policy->can('booking.manage', (int) $booking['owner_organizational_unit_id'])) {
            throw new RuntimeException('403');
        }
        if ($booking['status'] !== 'confirmed' || !in_array($status, ['completed', 'no_show'], true)) {
            throw new RuntimeException('A kért státuszváltás nem engedélyezett.');
        }
        $this->db->pdo()->prepare('UPDATE resource_bookings SET status=? WHERE id=? AND status=\'confirmed\'')->execute([$status, $id]);
        $this->notifications->emit('booking.changed', $id, [(int) $booking['user_id']], ['resource' => $booking['resource_name'], 'time' => $booking['starts_at']]);
        $this->audit->record('booking.admin_override', $this->actor(), 'resource_booking', (string) $id, oldValues: ['status' => 'confirmed'], newValues: ['status' => $status]);
    }
    /** @param array<string,mixed> $data */
    public function joinWaitlist(int $resourceId, array $data): int
    {
        $resource = $this->repo->visibleResource($resourceId, $this->actor()) ?? throw new RuntimeException('404');
        if (empty($resource['waitlist_enabled'])) {
            throw new RuntimeException('Ehhez az erőforráshoz nincs várólista.');
        }
        $tz = new DateTimeZone((string) $resource['timezone']);
        $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) ($data['starts_at'] ?? ''), $tz);
        $duration = $this->duration($resource, (int) ($data['duration_minutes'] ?? 0));
        if (!$start) {
            throw new RuntimeException('Érvénytelen időpont.');
        }
        $end = $start->modify('+' . $duration . ' minutes');
        $q = $this->db->pdo()->prepare("INSERT INTO booking_waitlist(resource_id,user_id,requested_starts_at,requested_ends_at,quantity,status) VALUES(?,?,?,?,?,'waiting') ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),status='waiting',notified_at=NULL,expires_at=NULL,id=LAST_INSERT_ID(id)");
        $q->execute([$resourceId, $this->actor(), $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), max(1, (int) ($data['quantity'] ?? 1))]);
        return (int) $this->db->pdo()->lastInsertId();
    }
    /** @param array<string,mixed> $resource */
    private function windows(array $resource, DateTimeImmutable $day): array
    {
        $q = $this->db->pdo()->prepare('SELECT starts_at,ends_at FROM booking_availability_rules WHERE resource_id=? AND weekday=? AND is_active=1 AND (effective_from IS NULL OR effective_from<=?) AND (effective_until IS NULL OR effective_until>=?) ORDER BY starts_at');
        $date = $day->format('Y-m-d');
        $q->execute([$resource['id'], (int) $day->format('N'), $date, $date]);
        $windows = array_map(fn($r) => [substr((string) $r['starts_at'], 0, 5), substr((string) $r['ends_at'], 0, 5)], $q->fetchAll());
        $o = $this->db->pdo()->prepare('SELECT starts_at,ends_at,override_type FROM booking_availability_overrides WHERE resource_id=? AND override_date=?');
        $o->execute([$resource['id'], $date]);
        foreach ($o->fetchAll() as $row) {
            if (in_array($row['override_type'], ['closed', 'holiday', 'maintenance', 'leave'], true) && $row['starts_at'] === null) {
                $windows = [];
            }
            if ($row['override_type'] === 'extra_open' && $row['starts_at'] !== null) {
                $windows[] = [substr((string) $row['starts_at'], 0, 5), substr((string) $row['ends_at'], 0, 5)];
            }
        }
        return $windows;
    }
    /** @param array<string,mixed> $resource */
    private function withinAvailability(array $resource, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        foreach ($this->windows($resource, $start) as [$from, $to]) {
            if ($start >= new DateTimeImmutable($start->format('Y-m-d') . ' ' . $from, $start->getTimezone()) && $end <= new DateTimeImmutable($start->format('Y-m-d') . ' ' . $to, $start->getTimezone())) {
                return true;
            }
        }
        return false;
    }
    private function blocked(int $resource, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        $q = $this->db->pdo()->prepare("SELECT COUNT(*) FROM booking_availability_overrides WHERE resource_id=? AND override_date=? AND override_type IN('closed','blocked','maintenance','leave','holiday') AND (starts_at IS NULL OR (starts_at<? AND ends_at>?))");
        $q->execute([$resource, $start->format('Y-m-d'), $end->format('H:i:s'), $start->format('H:i:s')]);
        return (int) $q->fetchColumn() > 0;
    }
    /** @param array<string,mixed> $resource */
    private function remainingCapacity(array $resource, DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        $before = (int) $resource['buffer_before_minutes'];
        $after = (int) $resource['buffer_after_minutes'];
        $q = $this->db->pdo()->prepare("SELECT COALESCE(SUM(quantity),0) FROM resource_bookings WHERE resource_id=? AND status IN('pending','confirmed') AND DATE_SUB(starts_at,INTERVAL {$before} MINUTE)<? AND DATE_ADD(ends_at,INTERVAL {$after} MINUTE)>?");
        $q->execute([$resource['id'], $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        $used = (int) $q->fetchColumn();
        return max(0, (int) $resource['capacity'] - $used);
    }
    /** @param array<string,mixed> $resource */
    private function advanceAllowed(array $resource, DateTimeImmutable $start, DateTimeImmutable $now): bool
    {
        $minutes = ($start->getTimestamp() - $now->getTimestamp()) / 60;
        return $minutes >= (int) $resource['minimum_advance_minutes'] && $minutes <= (int) $resource['maximum_advance_days'] * 1440;
    }
    /** @param array<string,mixed> $resource */
    private function duration(array $resource, ?int $value): int
    {
        $duration = $value ?: (int) $resource['minimum_duration_minutes'];
        if ($duration < (int) $resource['minimum_duration_minutes'] || $duration > (int) $resource['maximum_duration_minutes'] || $duration % (int) $resource['slot_length_minutes'] !== 0) {
            throw new RuntimeException('Érvénytelen foglalási időtartam.');
        }
        return $duration;
    }
    /** @return list<DateTimeImmutable> */
    private function occurrences(DateTimeImmutable $start, string $type, string $until, int $count): array
    {
        if ($type === 'none') {
            return [$start];
        }
        $count = $count > 0 ? min(52, $count) : 52;
        $end = $until !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $until, $start->getTimezone()) : null;
        $items = [];
        $cursor = $start;
        for ($i = 0; $i < $count; $i++) {
            if ($end && $cursor > $end->setTime(23, 59, 59)) {
                break;
            }
            $items[] = $cursor;
            $cursor = $type === 'weekly' ? $cursor->add(new DateInterval('P7D')) : ($type === 'biweekly' ? $cursor->add(new DateInterval('P14D')) : $cursor->modify('+1 month'));
        }
        if (!$items) {
            throw new RuntimeException('Az ismétlődési tartomány üres.');
        }
        return $items;
    }
    /** @param list<array<string,mixed>> $fields @param array<string,mixed> $submitted @return array<int,mixed> */
    private function validatedFields(array $fields, array $submitted): array
    {
        $result = [];
        foreach ($fields as $field) {
            $value = $submitted[$field['field_key']] ?? null;
            if (!empty($field['is_required']) && ($value === null || $value === '')) {
                throw new RuntimeException($field['label'] . ' mező kötelező.');
            }
            if ($value === null || $value === '') {
                continue;
            }
            if ($field['field_type'] === 'number' && !is_numeric($value)) {
                throw new RuntimeException($field['label'] . ' mezőben szám szükséges.');
            }
            if ($field['field_type'] === 'select') {
                $options = json_decode((string) $field['options_json'], true) ?: [];
                if (!in_array($value, $options, true)) {
                    throw new RuntimeException('Érvénytelen választás: ' . $field['label']);
                }
            }
            $result[(int) $field['id']] = is_string($value) ? mb_substr(trim($value), 0, 4000) : $value;
        }
        return $result;
    }
    /** @param array<string,mixed> $resource @return list<int> */
    private function approvers(array $resource): array
    {
        $ids = [];
        if ($resource['approver_user_id']) {
            $ids[] = (int) $resource['approver_user_id'];
        }
        if ($resource['approver_role_id']) {
            $q = $this->db->pdo()->prepare("SELECT DISTINCT ura.user_id FROM user_role_assignments ura WHERE ura.role_id=? AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6)) AND (ura.scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=ura.scope_organizational_unit_id AND c.descendant_id=?))");
            $q->execute([$resource['approver_role_id'], $resource['owner_organizational_unit_id']]);
            $ids = array_merge($ids, array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)));
        }
        if (!$ids) {
            $q = $this->db->pdo()->prepare("SELECT DISTINCT ura.user_id FROM user_role_assignments ura INNER JOIN role_permissions rp ON rp.role_id=ura.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE p.code='booking.manage' AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6)) AND (ura.scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=ura.scope_organizational_unit_id AND c.descendant_id=?))");
            $q->execute([$resource['owner_organizational_unit_id']]);
            $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        }
        if (!$ids && $resource['contact_user_id']) {
            $ids[] = (int) $resource['contact_user_id'];
        }
        return array_values(array_unique($ids));
    }
    /** @param array<string,mixed> $booking */
    private function canApprove(array $booking): bool
    {
        $r = $this->repo->resource((int) $booking['resource_id']);
        if (!$r || !$this->policy->can('booking.manage', (int) $booking['owner_organizational_unit_id'])) {
            return false;
        }
        if ($r['approver_user_id']) {
            return (int) $r['approver_user_id'] === $this->actor();
        }
        if (!$r['approver_role_id']) {
            return true;
        }
        $q = $this->db->pdo()->prepare("SELECT 1 FROM user_role_assignments WHERE user_id=? AND role_id=? AND (valid_until IS NULL OR valid_until>UTC_TIMESTAMP(6)) AND (scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=scope_organizational_unit_id AND c.descendant_id=?)) LIMIT 1");
        $q->execute([$this->actor(), $r['approver_role_id'], $r['owner_organizational_unit_id']]);
        return (bool) $q->fetchColumn();
    }
    /** @param array<string,mixed> $booking */
    private function notifyWaitlist(array $booking): void
    {
        $q = $this->db->pdo()->prepare("SELECT id,user_id FROM booking_waitlist WHERE resource_id=? AND status='waiting' AND requested_starts_at<? AND requested_ends_at>? ORDER BY created_at LIMIT 1");
        $q->execute([$booking['resource_id'], $booking['ends_at'], $booking['starts_at']]);
        $row = $q->fetch();
        if (!$row) {
            return;
        }
        $this->db->pdo()->prepare("UPDATE booking_waitlist SET status='notified',notified_at=UTC_TIMESTAMP(6),expires_at=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 30 MINUTE) WHERE id=?")->execute([$row['id']]);
        $this->notifications->emit('booking.waitlist_available', (int) $booking['id'], [(int) $row['user_id']], ['resource' => $booking['resource_name'], 'time' => $booking['starts_at']]);
    }
    /** @return array<string,mixed> */
    private function managed(int $id, string $permission): array
    {
        $r = $this->repo->resource($id) ?? throw new RuntimeException('404');
        if (!$this->policy->can($permission, (int) $r['owner_organizational_unit_id'])) {
            throw new RuntimeException('403');
        }
        return $r;
    }
    /** @return list<int> */
    private function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_unique(array_filter(array_map('intval', $value)))) : [];
    }
    /** @return list<int> */
    private function positiveIntList(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('intval', preg_split('/[,;\s]+/', $value) ?: []), fn($v) => $v > 0)));
    }
    private function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            throw new RuntimeException('A kép URL-je csak HTTP(S) lehet.');
        }
        return $url;
    }
    private function uuid(): string
    {
        $h = bin2hex(random_bytes(16));
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-' . dechex(hexdec($h[16]) & 3 | 8) . substr($h, 17, 3) . '-' . substr($h, 20);
    }
    private function actor(): int
    {
        return $this->auth->id() ?? throw new RuntimeException('Authentication required.');
    }
}
