<?php

declare(strict_types=1);

namespace Tests\Feature;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Mail\MailQueueRepository;
use Intranet\Modules\Booking\Policies\BookingPolicy;
use Intranet\Modules\Booking\Repositories\BookingRepository;
use Intranet\Modules\Booking\Services\BookingNotificationService;
use Intranet\Modules\Booking\Services\BookingService;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

final class BookingWorkflowFeatureTest extends DatabaseTestCase
{
    private string $suffix;
    private int $organization;
    private int $administrator;
    private int $firstUser;
    private int $secondUser;
    private int $systemAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = bin2hex(random_bytes(5));
        $pdo = self::$connection->pdo();
        $pdo->prepare("INSERT INTO organizational_units(code,name,type) VALUES (?,?,'department')")->execute(['booking_' . $this->suffix, 'Booking ' . $this->suffix]);
        $this->organization = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,0)')->execute([$this->organization, $this->organization]);
        $this->administrator = $this->user('booking-admin');
        $this->firstUser = $this->user('booking-user-a');
        $this->secondUser = $this->user('booking-user-b');
        $this->systemAdmin = $this->user('booking-system');
        foreach ([$this->administrator, $this->firstUser, $this->secondUser, $this->systemAdmin] as $user) {
            $pdo->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)')->execute([$user, $this->organization]);
        }
        $this->assign($this->administrator, 'booking_administrator', $this->organization);
        $this->assign($this->firstUser, 'intranet_user');
        $this->assign($this->secondUser, 'intranet_user');
        $this->assign($this->systemAdmin, 'system_admin');
    }

    public function testExclusiveDoubleBookingIsRejectedAndOwnCancellationIsProtected(): void
    {
        [$resource, $start] = $this->resource(['capacity_mode' => 'exclusive']);
        $booking = $this->service($this->firstUser)->create($resource, $this->request($start, 'Első foglalás'))[0];

        try {
            $this->service($this->secondUser)->create($resource, $this->request($start, 'Ütköző foglalás'));
            self::fail('Az exkluzív erőforrást ugyanarra az időpontra kétszer le lehetett foglalni.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('foglalt', $exception->getMessage());
        }

        try {
            $this->service($this->secondUser)->cancel($booking);
            self::fail('Más felhasználó foglalását le lehetett mondani.');
        } catch (RuntimeException $exception) {
            self::assertSame('403', $exception->getMessage());
        }

        $this->service($this->firstUser)->cancel($booking, 'Már nincs rá szükség');
        self::assertSame('cancelled', (new BookingRepository(self::$connection))->booking($booking)['status']);
    }

    public function testAudienceVisibilityAndSystemAdminBusinessBoundary(): void
    {
        [$resource] = $this->resource(['company_wide' => 0, 'user_ids' => [$this->firstUser]]);
        $repository = new BookingRepository(self::$connection);
        self::assertNotNull($repository->visibleResource($resource, $this->firstUser));
        self::assertNull($repository->visibleResource($resource, $this->secondUser));
        self::assertNull($repository->visibleResource($resource, $this->systemAdmin));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('403');
        $this->service($this->systemAdmin)->saveResource($this->resourceData('Tiltott erőforrás'));
    }

    public function testApprovalAndRequiredCustomFieldFlow(): void
    {
        [$resource, $start] = $this->resource(['approval_required' => 1, 'approver_user_id' => $this->administrator]);
        $this->service($this->administrator)->saveField($resource, ['field_key' => 'purpose', 'label' => 'Foglalás célja', 'field_type' => 'select', 'options' => "Meeting\nOktatás", 'is_required' => 1]);

        try {
            $this->service($this->firstUser)->create($resource, $this->request($start, 'Hiányos kérés'));
            self::fail('A kötelező egyedi mező nélkül létrejött a foglalás.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('kötelező', $exception->getMessage());
        }

        $payload = $this->request($start, 'Jóváhagyandó kérés');
        $payload['custom'] = ['purpose' => 'Meeting'];
        $booking = $this->service($this->firstUser)->create($resource, $payload)[0];
        $repository = new BookingRepository(self::$connection);
        self::assertSame('pending', $repository->booking($booking)['status']);
        $this->assign($this->secondUser, 'booking_administrator', $this->organization);
        try {
            $this->service($this->secondUser)->decide($booking, 'approved');
            self::fail('Az explicit jóváhagyótól eltérő manager jóváhagyhatta a foglalást.');
        } catch (RuntimeException $exception) {
            self::assertSame('403', $exception->getMessage());
        }
        $this->service($this->administrator)->decide($booking, 'approved');
        self::assertSame('confirmed', $repository->booking($booking)['status']);
        self::assertSame(1, (int) self::$connection->pdo()->query('SELECT COUNT(*) FROM booking_custom_values WHERE booking_id=' . $booking)->fetchColumn());
        $this->service($this->administrator)->changeStatus($booking, 'no_show');
        self::assertSame('no_show', $repository->booking($booking)['status']);
    }

    public function testQuantityCapacityAndRecurringSeriesRollbackOnConflict(): void
    {
        [$capacityResource, $start] = $this->resource(['capacity_mode' => 'quantity', 'capacity' => 2]);
        $this->service($this->firstUser)->create($capacityResource, $this->request($start, 'Kapacitás 1'));
        $this->service($this->secondUser)->create($capacityResource, $this->request($start, 'Kapacitás 2'));
        try {
            $this->service($this->firstUser)->create($capacityResource, $this->request($start, 'Kapacitás felett'));
            self::fail('A kapacitáskorlát felett létrejött a foglalás.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('kapacitás', $exception->getMessage());
        }

        [$recurringResource, $seriesStart] = $this->resource(['name' => 'Ismétlődő ' . $this->suffix], 24);
        $conflict = $seriesStart->modify('+7 days');
        $this->service($this->administrator)->create($recurringResource, $this->request($conflict, 'Előre rögzített'));
        $before = (int) self::$connection->pdo()->query('SELECT COUNT(*) FROM resource_bookings WHERE resource_id=' . $recurringResource)->fetchColumn();
        $request = $this->request($seriesStart, 'Ütköző sorozat');
        $request += ['recurrence_type' => 'weekly', 'occurrence_count' => 3];
        try {
            $this->service($this->administrator)->create($recurringResource, $request);
            self::fail('Ütközés mellett részleges ismétlődő sorozat jött létre.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('foglalt', $exception->getMessage());
        }
        self::assertSame($before, (int) self::$connection->pdo()->query('SELECT COUNT(*) FROM resource_bookings WHERE resource_id=' . $recurringResource)->fetchColumn());
        self::assertSame(0, (int) self::$connection->pdo()->query("SELECT COUNT(*) FROM booking_recurrence_series WHERE resource_id={$recurringResource}")->fetchColumn());
    }

    /** @param array<string,mixed> $overrides @return array{int,DateTimeImmutable} */
    private function resource(array $overrides = [], int $daysAhead = 14): array
    {
        $start = (new DateTimeImmutable('today 10:00', new DateTimeZone('Europe/Budapest')))->modify('+' . $daysAhead . ' days');
        $resource = $this->service($this->administrator)->saveResource(array_replace($this->resourceData('Erőforrás ' . $this->suffix . '-' . bin2hex(random_bytes(2))), $overrides));
        $this->service($this->administrator)->saveAvailability($resource, ['weekday' => (int) $start->format('N'), 'starts_at' => '08:00', 'ends_at' => '18:00']);
        return [$resource, $start];
    }

    /** @return array<string,mixed> */
    private function resourceData(string $name): array
    {
        $type = (int) self::$connection->pdo()->query("SELECT id FROM booking_resource_types WHERE code='room'")->fetchColumn();
        return ['name' => $name, 'resource_type_id' => $type, 'owner_organizational_unit_id' => $this->organization, 'timezone' => 'Europe/Budapest', 'capacity_mode' => 'exclusive', 'capacity' => 1, 'slot_length_minutes' => 30, 'minimum_duration_minutes' => 30, 'maximum_duration_minutes' => 120, 'maximum_advance_days' => 365, 'company_wide' => 1, 'is_active' => 1];
    }

    /** @return array<string,mixed> */
    private function request(DateTimeImmutable $start, string $title): array
    {
        return ['starts_at' => $start->format('Y-m-d\TH:i'), 'duration_minutes' => 60, 'quantity' => 1, 'participant_count' => 1, 'title' => $title];
    }

    private function service(int $user): BookingService
    {
        $auth = $this->auth($user);
        $authorizer = new Authorizer($auth, new PermissionGrantRepository(self::$connection));
        $repository = new BookingRepository(self::$connection);
        $notifications = new BookingNotificationService(self::$connection, new MailQueueRepository(self::$connection), new UrlGenerator(''), 5);
        return new BookingService(self::$connection, $repository, new BookingPolicy($authorizer, $auth), $auth, new AuditLogger(self::$connection), $notifications);
    }

    private function auth(int $id): AuthContext
    {
        $query = self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');
        $query->execute([$id]);
        $user = $query->fetch();
        $auth = new AuthContext();
        $auth->setUser(new UserIdentity($id, $user['username'], $user['display_name'], $user['email'], $user['locale']));
        return $auth;
    }

    private function user(string $prefix): int
    {
        $name = $prefix . '-' . $this->suffix;
        $query = self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES (?,?,?,'hu','active')");
        $query->execute([$name, $name . '@example.test', ucfirst($prefix)]);
        return (int) self::$connection->pdo()->lastInsertId();
    }

    private function assign(int $user, string $role, ?int $organization = null): void
    {
        self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type,scope_organizational_unit_id) SELECT ?,id,?,? FROM roles WHERE code=?")->execute([$user, $organization === null ? 'global' : 'organizational_unit', $organization, $role]);
    }
}
