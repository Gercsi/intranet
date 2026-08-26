<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Database\Connection;
use Intranet\Modules\Event\Exceptions\EventAccessDenied;
use Intranet\Modules\Event\Exceptions\EventValidationException;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventNotificationRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use PDO;

final class EventRegistrationService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EventRepository $events,
        private readonly EventAudienceRepository $audience,
        private readonly EventNotificationRepository $notifications,
        private readonly EventPolicy $policy,
        private readonly AuditLogger $audit,
        private readonly AuthContext $auth,
    ) {}

    public function register(int $occurrence, ?int $targetUser = null, bool $admin = false, bool $forceWaitlist = false): string
    {
        $actor = $this->actor();
        $user = $targetUser ?? $actor;
        $occurrenceRow = $this->events->occurrence($occurrence);
        if ($occurrenceRow === null) {
            $this->fail('occurrence', 'Alkalom nem található.');
        }
        if ($admin) {
            if (!$this->policy->canManageRegistrations($occurrenceRow)) {
                throw new EventAccessDenied();
            }
        } else {
            if ($user !== $actor || !$this->audience->visible((int) $occurrenceRow['event_id'], $user)) {
                throw new EventAccessDenied();
            }
            if (!$this->audience->eligible((int) $occurrenceRow['event_id'], $user)) {
                $this->fail('eligibility', 'Nem tartozol a jogosult célcsoportba.');
            }
        }

        return $this->connection->transaction(function (PDO $pdo) use ($occurrence, $user, $actor, $admin, $forceWaitlist): string {
            $query = $pdo->prepare(
                "SELECT o.*,e.status event_status,"
                . "COALESCE(o.registration_enabled_override,e.registration_enabled) registration_enabled,"
                . "COALESCE(o.registration_open_at_override,e.registration_open_at) registration_open_at,"
                . "COALESCE(o.registration_deadline_override,e.registration_deadline) registration_deadline,"
                . "COALESCE(o.capacity_override,e.max_attendees) capacity,"
                . "COALESCE(o.waitlist_enabled_override,e.waitlist_enabled) waitlist_enabled "
                . "FROM event_occurrences o INNER JOIN events e ON e.id=o.event_id WHERE o.id=:id FOR UPDATE",
            );
            $query->execute(['id' => $occurrence]);
            $row = $query->fetch();
            if (!is_array($row)) {
                $this->fail('occurrence', 'Alkalom nem található.');
            }
            if ($row['status'] === 'cancelled') {
                $this->fail('registration', 'Ezt az alkalmat lemondták.');
            }
            if ($row['status'] !== 'scheduled' || !in_array($row['event_status'], ['published', 'scheduled'], true) || !(int) $row['registration_enabled']) {
                $this->fail('registration', 'A jelentkezés erre az alkalomra nem engedélyezett.');
            }
            $now = time();
            if (!$admin && $row['registration_open_at'] && strtotime($row['registration_open_at'] . ' UTC') > $now) {
                $this->fail('registration', 'A jelentkezési időszak még nem kezdődött el.');
            }
            if (!$admin && $row['registration_deadline'] && strtotime($row['registration_deadline'] . ' UTC') < $now) {
                $this->fail('registration', 'A jelentkezési határidő lejárt.');
            }

            $existing = $pdo->prepare('SELECT * FROM event_registrations WHERE occurrence_id=:occurrence AND user_id=:user FOR UPDATE');
            $existing->execute(compact('occurrence', 'user'));
            $registration = $existing->fetch();
            if (is_array($registration) && in_array($registration['status'], ['registered', 'waitlisted'], true)) {
                $this->fail('registration', 'Erre az alkalomra már jelentkeztél.');
            }

            $count = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE occurrence_id=:occurrence AND status='registered'");
            $count->execute(compact('occurrence'));
            $registered = (int) $count->fetchColumn();
            $full = $row['capacity'] !== null && $registered >= (int) $row['capacity'];
            $status = (!$forceWaitlist && !$full) ? 'registered' : 'waitlisted';
            if ($status === 'waitlisted' && !(int) $row['waitlist_enabled'] && !$forceWaitlist) {
                $this->fail('capacity', 'Az esemény betelt.');
            }
            $position = null;
            if ($status === 'waitlisted') {
                $position = (int) $pdo->query('SELECT COALESCE(MAX(queue_position),0)+1 FROM event_registrations WHERE occurrence_id=' . (int) $occurrence)->fetchColumn();
            }
            $sql = "INSERT INTO event_registrations(event_id,occurrence_id,user_id,status,queue_position,registered_at,waitlisted_at,cancelled_at,managed_by,updated_at) VALUES (:event,:occurrence,:user,:status,:position,UTC_TIMESTAMP(6),IF(:status2='waitlisted',UTC_TIMESTAMP(6),NULL),NULL,:manager,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE status=VALUES(status),queue_position=VALUES(queue_position),registered_at=UTC_TIMESTAMP(6),waitlisted_at=VALUES(waitlisted_at),cancelled_at=NULL,promoted_at=NULL,attendance_status='unknown',managed_by=VALUES(managed_by)";
            $pdo->prepare($sql)->execute(['event' => $row['event_id'], 'occurrence' => $occurrence, 'user' => $user, 'status' => $status, 'position' => $position, 'status2' => $status, 'manager' => $admin ? $actor : null]);
            $type = $status === 'registered' ? 'event.registration_created' : 'event.waitlisted';
            $this->notifications->emit($type, (int) $row['event_id'], ['occurrence_id' => $occurrence], [$user]);
            $this->audit->record($admin ? 'event.registration_admin_created' : $type, $actor, 'event_registration', $occurrence . ':' . $user, newValues: ['status' => $status, 'queue_position' => $position, 'admin_override' => $admin]);
            return $status;
        });
    }

    public function cancel(int $occurrence, ?int $targetUser = null, bool $admin = false): void
    {
        $actor = $this->actor();
        $user = $targetUser ?? $actor;
        $row = $this->events->occurrence($occurrence);
        if ($row === null) {
            $this->fail('occurrence', 'Alkalom nem található.');
        }
        if ($admin && !$this->policy->canManageRegistrations($row)) {
            throw new EventAccessDenied();
        }
        if (!$admin && $user !== $actor) {
            throw new EventAccessDenied();
        }
        $this->connection->transaction(function (PDO $pdo) use ($occurrence, $user, $actor, $admin, $row): void {
            $pdo->prepare('SELECT id FROM event_occurrences WHERE id=:id FOR UPDATE')->execute(['id' => $occurrence]);
            $query = $pdo->prepare("SELECT * FROM event_registrations WHERE occurrence_id=:occurrence AND user_id=:user AND status IN ('registered','waitlisted') FOR UPDATE");
            $query->execute(compact('occurrence', 'user'));
            $registration = $query->fetch();
            if (!is_array($registration)) {
                $this->fail('registration', 'Nincs lemondható jelentkezés.');
            }
            $pdo->prepare("UPDATE event_registrations SET status='cancelled',cancelled_at=UTC_TIMESTAMP(6),queue_position=NULL,managed_by=:manager,updated_at=UTC_TIMESTAMP(6) WHERE id=:id")->execute(['manager' => $admin ? $actor : null, 'id' => $registration['id']]);
            $this->notifications->emit('event.registration_cancelled', (int) $row['event_id'], ['occurrence_id' => $occurrence], [$user]);
            $this->audit->record($admin ? 'event.registration_admin_cancelled' : 'event.registration_cancelled', $actor, 'event_registration', (string) $registration['id'], oldValues: ['status' => $registration['status']], newValues: ['status' => 'cancelled']);
            if ($registration['status'] === 'registered') {
                $this->promoteFirst($pdo, $occurrence, (int) $row['event_id'], $actor);
            }
        });
    }

    public function promote(int $occurrence, int $user): void
    {
        $row = $this->events->occurrence($occurrence);
        if ($row === null || !$this->policy->canManageRegistrations($row) || !$this->policy->canManageWaitlist($row)) {
            throw new EventAccessDenied();
        }
        $this->connection->transaction(function (PDO $pdo) use ($occurrence, $user, $row): void {
            $pdo->prepare('SELECT id FROM event_occurrences WHERE id=:id FOR UPDATE')->execute(['id' => $occurrence]);
            $query = $pdo->prepare("SELECT id FROM event_registrations WHERE occurrence_id=:occurrence AND user_id=:user AND status='waitlisted' FOR UPDATE");
            $query->execute(compact('occurrence', 'user'));
            $id = $query->fetchColumn();
            if ($id === false) {
                $this->fail('registration', 'A user nincs várólistán.');
            }
            $this->ensureCapacity($pdo, $occurrence, $row);
            $this->doPromote($pdo, (int) $id, $user, (int) $row['event_id'], $occurrence, $this->actor());
        });
    }

    /** @param list<int> $registrationIds */
    public function attendance(int $event, array $registrationIds, string $status): void
    {
        $eventRow = $this->events->find($event);
        if ($eventRow === null || !$this->policy->canAttendance($eventRow)) {
            throw new EventAccessDenied();
        }
        $ended = $this->connection->pdo()->prepare('SELECT COUNT(*) FROM event_occurrences WHERE event_id=:event AND ends_at<=UTC_TIMESTAMP(6)');
        $ended->execute(compact('event'));
        if ((int) $ended->fetchColumn() === 0) {
            $this->fail('attendance', 'Részvétel csak lezajlott alkalomhoz rögzíthető.');
        }
        if (!in_array($status, ['unknown', 'attended', 'no_show'], true)) {
            $this->fail('attendance', 'Érvénytelen attendance státusz.');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $registrationIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            $this->fail('registration_ids', 'Válasszon résztvevőt.');
        }
        $actor = $this->actor();
        $this->connection->transaction(function (PDO $pdo) use ($event, $ids, $status, $actor): void {
            $query = $pdo->prepare('UPDATE event_registrations r INNER JOIN event_occurrences o ON o.id=r.occurrence_id SET r.attendance_status=:status,r.attendance_recorded_at=UTC_TIMESTAMP(6),r.attendance_recorded_by=:actor WHERE r.id=:id AND r.event_id=:event AND o.ends_at<=UTC_TIMESTAMP(6)');
            foreach ($ids as $id) {
                $query->execute(compact('status', 'actor', 'id', 'event'));
            }
            $this->audit->record('event.attendance_updated', $actor, 'event', (string) $event, newValues: ['registration_ids' => $ids, 'attendance_status' => $status]);
        });
    }

    private function promoteFirst(PDO $pdo, int $occurrence, int $event, int $actor): void
    {
        $query = $pdo->prepare("SELECT id,user_id FROM event_registrations WHERE occurrence_id=:occurrence AND status='waitlisted' ORDER BY queue_position,waitlisted_at,id FOR UPDATE");
        $query->execute(compact('occurrence'));
        foreach ($query->fetchAll() as $registration) {
            $user = (int) $registration['user_id'];
            if (!$this->audience->eligible($event, $user)) {
                continue;
            }
            $this->doPromote($pdo, (int) $registration['id'], $user, $event, $occurrence, $actor);
            break;
        }
    }

    private function doPromote(PDO $pdo, int $id, int $user, int $event, int $occurrence, int $actor): void
    {
        $pdo->prepare("UPDATE event_registrations SET status='registered',queue_position=NULL,promoted_at=UTC_TIMESTAMP(6),updated_at=UTC_TIMESTAMP(6) WHERE id=:id")->execute(compact('id'));
        $this->notifications->emit('event.waitlist_promoted', $event, ['occurrence_id' => $occurrence], [$user]);
        $this->audit->record('event.waitlist_promoted', $actor, 'event_registration', (string) $id, newValues: ['status' => 'registered']);
    }

    /** @param array<string,mixed> $row */
    private function ensureCapacity(PDO $pdo, int $occurrence, array $row): void
    {
        $capacity = $row['capacity'] ?? $row['max_attendees'] ?? null;
        if ($capacity === null) {
            return;
        }
        $query = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE occurrence_id=:occurrence AND status='registered'");
        $query->execute(compact('occurrence'));
        if ((int) $query->fetchColumn() >= (int) $capacity) {
            $this->fail('capacity', 'Nincs szabad férőhely.');
        }
    }

    private function actor(): int
    {
        return $this->auth->id() ?? throw new EventAccessDenied();
    }

    private function fail(string $key, string $message): never
    {
        throw new EventValidationException([$key => [$message]]);
    }
}
