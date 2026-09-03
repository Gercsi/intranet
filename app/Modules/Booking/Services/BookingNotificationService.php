<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Services;

use Intranet\Core\Database\Connection;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Mail\MailQueueRepository;
final class BookingNotificationService
{
    public function __construct(private readonly Connection $db, private readonly MailQueueRepository $mail, private readonly UrlGenerator $urls, private readonly int $maxAttempts = 5)
    {
    }
    /** @param list<int> $users @param array<string,mixed> $payload */
    public function emit(string $type, int $booking, array $users, array $payload = []): void
    {
        $users = array_values(array_unique(array_filter(array_map('intval', $users))));
        if (!$users) {
            return;
        }
        $p = $this->db->pdo();
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $n = $p->prepare("INSERT INTO notifications(type,source_type,source_id,translation_key,translation_parameters,priority,created_at) VALUES(?,'resource_booking',?,?,?,'normal',UTC_TIMESTAMP(6))");
        $n->execute([$type, (string) $booking, $type, $json]);
        $notification = (int) $p->lastInsertId();
        $recipient = $p->prepare('INSERT IGNORE INTO notification_recipients(notification_id,user_id,created_at) VALUES(?,?,UTC_TIMESTAMP(6))');
        $lookup = $p->prepare("SELECT email,display_name,locale FROM users WHERE id=? AND status='active'");
        foreach ($users as $user) {
            $recipient->execute([$notification, $user]);
            $lookup->execute([$user]);
            $row = $lookup->fetch();
            if (!$row) {
                continue;
            }
            $resource = (string) ($payload['resource'] ?? 'Foglalás');
            $time = (string) ($payload['time'] ?? '');
            $subject = match ($type) {
                'booking.approved' => 'Foglalás jóváhagyva',
                'booking.rejected' => 'Foglalás elutasítva',
                'booking.cancelled' => 'Foglalás lemondva',
                'booking.reminder' => 'Közelgő foglalás',
                'booking.changed' => 'Foglalás módosult',
                'booking.waitlist_available' => 'Felszabadult időpont',
                default => 'Új foglalás',
            };
            $link = $this->urls->to('/booking');
            $suffix = (string) ($payload['idempotency_suffix'] ?? '');
            $this->mail->enqueue(['idempotency_key' => hash('sha256', $type . ':' . $booking . ':' . $user . ':' . $suffix), 'flow_name' => $type, 'recipient_user_id' => $user, 'recipient_email' => $row['email'], 'recipient_name' => $row['display_name'], 'locale' => $row['locale'], 'subject' => $subject . ' – ' . $resource, 'body_html' => '<p>' . htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ': <strong>' . htmlspecialchars($resource, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong></p><p>' . htmlspecialchars($time, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p><p><a href="' . htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Foglalások megnyitása</a></p>', 'body_text' => $subject . ': ' . $resource . "\n" . $time . "\n" . $link, 'business_type' => 'resource_booking', 'business_id' => (string) $booking, 'max_attempts' => $this->maxAttempts]);
        }
    }
}