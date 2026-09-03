<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Database\Connection;
final class BookingMaintenanceService
{
    public function __construct(private readonly Connection $db, private readonly BookingNotificationService $notifications, private readonly AuditLogger $audit)
    {
    }
    /** @return array{completed:int,reminders:int,waitlist_expired:int} */
    public function run(): array
    {
        $p = $this->db->pdo();
        $completed = (int) $p->exec("UPDATE resource_bookings SET status='completed' WHERE status='confirmed' AND ends_at<=UTC_TIMESTAMP(6)");
        $waitlist = (int) $p->exec("UPDATE booking_waitlist SET status='expired' WHERE status='notified' AND expires_at<=UTC_TIMESTAMP(6)");
        $rows = $p->query("SELECT b.id,b.user_id,b.starts_at,r.name,r.reminder_offsets_json FROM resource_bookings b INNER JOIN booking_resources r ON r.id=b.resource_id WHERE b.status='confirmed' AND b.starts_at>UTC_TIMESTAMP(6) AND b.starts_at<=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 7 DAY)")->fetchAll();
        $log = $p->prepare("INSERT IGNORE INTO booking_notification_deliveries(booking_id,recipient_user_id,notification_type,offset_minutes) VALUES(?,?,'booking.reminder',?)");
        $reminders = 0;
        foreach ($rows as $row) {
            foreach (json_decode((string) $row['reminder_offsets_json'], true) ?: [] as $offset) {
                $offset = (int) $offset;
                $minutes = (strtotime((string) $row['starts_at']) - time()) / 60;
                if ($minutes > $offset) {
                    continue;
                }
                $log->execute([$row['id'], $row['user_id'], $offset]);
                if (!$log->rowCount()) {
                    continue;
                }
                $this->notifications->emit('booking.reminder', (int) $row['id'], [(int) $row['user_id']], ['resource' => $row['name'], 'time' => $row['starts_at'], 'idempotency_suffix' => (string) $offset]);
                $reminders++;
            }
        }
        if ($completed || $reminders || $waitlist) {
            $this->audit->record('booking.maintenance.completed', null, 'booking', null, newValues: ['completed' => $completed, 'reminders' => $reminders, 'waitlist_expired' => $waitlist]);
        }
        return ['completed' => $completed, 'reminders' => $reminders, 'waitlist_expired' => $waitlist];
    }
}