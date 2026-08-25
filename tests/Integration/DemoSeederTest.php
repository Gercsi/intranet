<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Database\DemoSeeder;
use RuntimeException;
use Tests\Support\DatabaseTestCase;

final class DemoSeederTest extends DatabaseTestCase
{
    private const DEMO_PASSWORD = 'ValamiErosJelszo2026!';

    public static function tearDownAfterClass(): void
    {
        self::purgeDemoFixtures();
        parent::tearDownAfterClass();
    }

    public function testProductionEnvironmentRefusesDemoSeedWithoutWritingData(): void
    {
        $before = $this->rowCount("users WHERE username LIKE 'demo.user%'");
        try {
            (new DemoSeeder(self::$connection, 'production'))->run();
            self::fail('Production accepted demo seed.');
        } catch (RuntimeException $exception) {
            self::assertSame('Demo seed production környezetben nem futtatható.', $exception->getMessage());
        }
        self::assertSame($before, $this->rowCount("users WHERE username LIKE 'demo.user%'"));
    }

    public function testDemoSeedCreatesCoherentLoginReadyUatDatasetAndIsIdempotent(): void
    {
        $seeder = new DemoSeeder(self::$connection, 'testing');
        $report = $seeder->run(true);

        self::assertSame(15, $report['organizations']);
        self::assertSame(35, $report['users']);
        self::assertSame(7, $report['groups']);
        self::assertSame(20, $report['news']);
        self::assertSame(80, $report['tickets']);
        self::assertSame(20, $report['events']);
        self::assertSame(35, $this->rowCount("users WHERE username LIKE 'demo.user%'"));
        self::assertSame(15, $this->rowCount("organizational_units WHERE code LIKE 'demo\\_%'"));
        self::assertSame(80, $this->rowCount("tickets WHERE public_id LIKE 'DEMO-2026-%'"));
        self::assertSame(20, $this->rowCount("events WHERE public_id LIKE 'DEMO-EVT-%'"));

        $credentials = self::$connection->pdo()->query("SELECT lc.password_hash,lc.must_change_password FROM local_credentials lc INNER JOIN users u ON u.id=lc.user_id WHERE u.username LIKE 'demo.user%'")->fetchAll();
        self::assertCount(35, $credentials);
        foreach ($credentials as $credential) {
            self::assertTrue(password_verify(self::DEMO_PASSWORD, (string)$credential['password_hash']));
            self::assertSame(PASSWORD_ARGON2ID, password_get_info((string)$credential['password_hash'])['algo']);
            self::assertSame(0, (int)$credential['must_change_password']);
        }

        self::assertSame(35, $this->rowCount("user_organizational_units uou INNER JOIN users u ON u.id=uou.user_id WHERE u.username LIKE 'demo.user%' AND uou.is_primary=1"));
        self::assertGreaterThan(35, $this->rowCount("user_role_assignments ura INNER JOIN users u ON u.id=ura.user_id WHERE u.username LIKE 'demo.user%'"));
        self::assertGreaterThan(0, $this->rowCount("user_role_assignments ura INNER JOIN users u ON u.id=ura.user_id WHERE u.username LIKE 'demo.user%' AND ura.scope_type='organizational_unit'"));
        self::assertSame(1, $this->rowCount("user_role_assignments ura INNER JOIN users u ON u.id=ura.user_id INNER JOIN roles r ON r.id=ura.role_id WHERE u.username='demo.user25' AND r.code='ticket_analytics_global' AND ura.scope_type='global'"));
        self::assertGreaterThan(0, $this->rowCount("news_reads nr INNER JOIN news n ON n.id=nr.news_id WHERE n.slug LIKE 'demo-hir-%'"));
        self::assertGreaterThan(0, $this->rowCount("news_acknowledgements na INNER JOIN news n ON n.id=na.news_id WHERE n.slug LIKE 'demo-hir-%'"));
        self::assertGreaterThan(0, $this->rowCount("news WHERE slug LIKE 'demo-hir-%' AND is_company_wide=1"));
        self::assertGreaterThan(0, $this->rowCount("news_target_groups ntg INNER JOIN news n ON n.id=ntg.news_id WHERE n.slug LIKE 'demo-hir-%'"));
        self::assertGreaterThan(0, $this->rowCount("news_target_users ntu INNER JOIN news n ON n.id=ntu.news_id WHERE n.slug LIKE 'demo-hir-%'"));
        self::assertGreaterThan(0, $this->rowCount("user_group_members ugm INNER JOIN users u ON u.id=ugm.user_id WHERE u.username LIKE 'demo.user%' GROUP BY ugm.user_id HAVING COUNT(*)>1"));
        self::assertSame(4, $this->rowCount("ticket_form_templates t INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\\_%'"));
        self::assertSame(0, $this->rowCount("ticket_form_fields f INNER JOIN ticket_form_templates t ON t.id=f.template_id INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\\_%' AND f.field_type IN ('single_select','multi_select') AND NOT EXISTS (SELECT 1 FROM ticket_field_options o WHERE o.field_id=f.id AND o.is_active=1)"));
        self::assertSame(4, $this->rowCount("ticket_routing_rules WHERE name LIKE 'Demo routing %'"));
        self::assertSame(0, $this->rowCount('ticket_routing_rules r INNER JOIN ticket_subcategories s ON s.id=r.subcategory_id WHERE r.category_id<>s.category_id'));
        self::assertGreaterThan(0, $this->rowCount("tickets WHERE public_id LIKE 'DEMO-2026-%' AND visibility='restricted'"));
        self::assertGreaterThan(0, $this->rowCount("ticket_sla_instances tsi INNER JOIN tickets t ON t.id=tsi.ticket_id WHERE t.public_id LIKE 'DEMO-2026-%' AND (tsi.response_breached_at IS NOT NULL OR tsi.resolution_breached_at IS NOT NULL)"));
        self::assertGreaterThanOrEqual(120, (int)self::$connection->pdo()->query("SELECT DATEDIFF(MAX(created_at),MIN(created_at)) FROM tickets WHERE public_id LIKE 'DEMO-2026-%'")->fetchColumn());
        self::assertGreaterThan(0, $this->rowCount("event_registrations er INNER JOIN events e ON e.id=er.event_id WHERE e.public_id LIKE 'DEMO-EVT-%'"));
        self::assertGreaterThan(0, $this->rowCount("event_registrations er INNER JOIN events e ON e.id=er.event_id WHERE e.public_id LIKE 'DEMO-EVT-%' AND er.status='waitlisted'"));
        self::assertSame(0, $this->rowCount("events e WHERE e.public_id LIKE 'DEMO-EVT-%' AND e.max_attendees IS NOT NULL AND (SELECT COUNT(*) FROM event_registrations er WHERE er.event_id=e.id AND er.status='registered')>e.max_attendees"));

        $secondReport = $seeder->run(false);
        self::assertSame($report, $secondReport);
        self::assertSame(35, $this->rowCount("users WHERE username LIKE 'demo.user%'"));
        self::assertSame(80, $this->rowCount("tickets WHERE public_id LIKE 'DEMO-2026-%'"));
        self::assertSame(20, $this->rowCount("events WHERE public_id LIKE 'DEMO-EVT-%'"));
    }

    private function rowCount(string $from): int
    {
        return (int)self::$connection->pdo()->query('SELECT COUNT(*) FROM ' . $from)->fetchColumn();
    }

    private static function purgeDemoFixtures(): void
    {
        $pdo = self::$connection->pdo();
        $pdo->exec("DELETE FROM audit_logs WHERE JSON_EXTRACT(metadata,'$.demo_seed')=true");
        $pdo->exec("DELETE FROM events WHERE public_id LIKE 'DEMO-EVT-%'");
        $pdo->exec("DELETE FROM news WHERE slug LIKE 'demo-hir-%'");
        $pdo->exec("DELETE FROM tickets WHERE public_id LIKE 'DEMO-2026-%'");
        $pdo->exec("DELETE FROM ticket_routing_rules WHERE name LIKE 'Demo routing %'");
        $pdo->exec("DELETE f FROM ticket_form_fields f INNER JOIN ticket_form_templates t ON t.id=f.template_id INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\\_%'");
        $pdo->exec("DELETE t FROM ticket_form_templates t INNER JOIN ticket_categories c ON c.id=t.category_id WHERE c.code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM ticket_sla_policies WHERE name LIKE 'Demo % SLA'");
        $pdo->exec("DELETE FROM business_calendars WHERE code='demo_business'");
        $pdo->exec("DELETE FROM ticket_queues WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM ticket_subcategories WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM ticket_categories WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM event_categories WHERE code LIKE 'demo_event_%'");
        $pdo->exec("DELETE FROM news_categories WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM user_groups WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM users WHERE username LIKE 'demo.user%'");
        $pdo->exec("UPDATE organizational_units SET parent_id=NULL WHERE code LIKE 'demo\\_%'");
        $pdo->exec("DELETE FROM organizational_units WHERE code LIKE 'demo\\_%'");
    }
}
