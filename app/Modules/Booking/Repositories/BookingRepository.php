<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Repositories;

use Intranet\Core\Database\Connection;
use PDO;
final class BookingRepository
{
    public function __construct(private readonly Connection $db)
    {
    }
    public function pdo(): PDO
    {
        return $this->db->pdo();
    }
    /** @return list<array<string,mixed>> */
    public function visibleResources(int $user, string $search = ''): array
    {
        $sql = 'SELECT r.*,t.name type_name,t.code type_code,ou.name owner_name,u.display_name contact_name FROM booking_resources r INNER JOIN booking_resource_types t ON t.id=r.resource_type_id INNER JOIN organizational_units ou ON ou.id=r.owner_organizational_unit_id LEFT JOIN users u ON u.id=r.contact_user_id WHERE r.is_active=1 AND t.is_active=1 AND ' . $this->visibilitySql();
        $params = $this->visibilityParams($user);
        $search = trim($search);
        if ($search !== '') {
            $sql .= ' AND (r.name LIKE :search1 OR r.description LIKE :search2 OR r.location LIKE :search3 OR t.name LIKE :search4)';
            $like = '%' . $search . '%';
            $params += ['search1' => $like, 'search2' => $like, 'search3' => $like, 'search4' => $like];
        }
        $q = $this->pdo()->prepare($sql . ' ORDER BY t.sort_order,r.name');
        $q->execute($params);
        return $q->fetchAll();
    }
    /** @return array<string,mixed>|null */
    public function visibleResource(int $id, int $user): ?array
    {
        $q = $this->pdo()->prepare('SELECT r.*,t.name type_name,t.code type_code,ou.name owner_name,u.display_name contact_name FROM booking_resources r INNER JOIN booking_resource_types t ON t.id=r.resource_type_id INNER JOIN organizational_units ou ON ou.id=r.owner_organizational_unit_id LEFT JOIN users u ON u.id=r.contact_user_id WHERE r.id=:id AND r.is_active=1 AND ' . $this->visibilitySql());
        $q->execute(['id' => $id] + $this->visibilityParams($user));
        $r = $q->fetch();
        return is_array($r) ? $r : null;
    }
    /** @return array<string,mixed>|null */
    public function resource(int $id): ?array
    {
        $q = $this->pdo()->prepare('SELECT r.*,t.name type_name,t.code type_code,ou.name owner_name,u.display_name contact_name FROM booking_resources r INNER JOIN booking_resource_types t ON t.id=r.resource_type_id INNER JOIN organizational_units ou ON ou.id=r.owner_organizational_unit_id LEFT JOIN users u ON u.id=r.contact_user_id WHERE r.id=?');
        $q->execute([$id]);
        $r = $q->fetch();
        return is_array($r) ? $r : null;
    }
    /** @return list<array<string,mixed>> */
    public function scopedResources(int $user): array
    {
        $q = $this->pdo()->prepare("SELECT r.*,t.name type_name,ou.name owner_name,(SELECT COUNT(*) FROM resource_bookings b WHERE b.resource_id=r.id AND b.status IN('pending','confirmed') AND b.starts_at>=UTC_TIMESTAMP(6)) upcoming_count FROM booking_resources r INNER JOIN booking_resource_types t ON t.id=r.resource_type_id INNER JOIN organizational_units ou ON ou.id=r.owner_organizational_unit_id WHERE EXISTS(SELECT 1 FROM user_role_assignments ura INNER JOIN role_permissions rp ON rp.role_id=ura.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE ura.user_id=? AND p.code='booking.manage_resources' AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6)) AND (ura.scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=ura.scope_organizational_unit_id AND c.descendant_id=r.owner_organizational_unit_id))) ORDER BY r.name");
        $q->execute([$user]);
        return $q->fetchAll();
    }
    /** @return array<string,mixed>|null */
    public function booking(int $id): ?array
    {
        $q = $this->pdo()->prepare('SELECT b.*,r.name resource_name,r.owner_organizational_unit_id,r.timezone,r.waitlist_enabled,u.display_name user_name FROM resource_bookings b INNER JOIN booking_resources r ON r.id=b.resource_id INNER JOIN users u ON u.id=b.user_id WHERE b.id=?');
        $q->execute([$id]);
        $r = $q->fetch();
        return is_array($r) ? $r : null;
    }
    /** @return list<array<string,mixed>> */
    public function ownBookings(int $user): array
    {
        $q = $this->pdo()->prepare('SELECT b.*,r.name resource_name,r.location,r.timezone,t.name type_name FROM resource_bookings b INNER JOIN booking_resources r ON r.id=b.resource_id INNER JOIN booking_resource_types t ON t.id=r.resource_type_id WHERE b.user_id=? ORDER BY b.starts_at DESC LIMIT 300');
        $q->execute([$user]);
        return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function calendarBookings(int $user, string $from, string $to, ?int $resource = null, bool $all = false): array
    {
        $sql = 'SELECT b.*,r.name resource_name,r.timezone,u.display_name user_name FROM resource_bookings b INNER JOIN booking_resources r ON r.id=b.resource_id INNER JOIN users u ON u.id=b.user_id WHERE b.starts_at<:to AND b.ends_at>:from AND b.status IN(\'pending\',\'confirmed\',\'completed\')';
        $params = ['from' => $from, 'to' => $to];
        if ($all) {
            $sql .= " AND EXISTS(SELECT 1 FROM user_role_assignments ura INNER JOIN role_permissions rp ON rp.role_id=ura.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE ura.user_id=:viewer AND p.code='booking.view_all' AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6)) AND (ura.scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=ura.scope_organizational_unit_id AND c.descendant_id=r.owner_organizational_unit_id)))";
            $params['viewer'] = $user;
        } else {
            $sql .= ' AND b.user_id=:viewer';
            $params['viewer'] = $user;
        }
        if ($resource) {
            $sql .= ' AND r.id=:resource';
            $params['resource'] = $resource;
        }
        $q = $this->pdo()->prepare($sql . ' ORDER BY b.starts_at');
        $q->execute($params);
        return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function rules(int $resource): array
    {
        $q = $this->pdo()->prepare('SELECT * FROM booking_availability_rules WHERE resource_id=? ORDER BY weekday,starts_at');
        $q->execute([$resource]);
        return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function overrides(int $resource): array
    {
        $q = $this->pdo()->prepare('SELECT * FROM booking_availability_overrides WHERE resource_id=? ORDER BY override_date DESC,starts_at');
        $q->execute([$resource]);
        return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function fields(int $resource): array
    {
        $q = $this->pdo()->prepare('SELECT * FROM booking_custom_fields WHERE resource_id=? AND is_active=1 ORDER BY sort_order,id');
        $q->execute([$resource]);
        return $q->fetchAll();
    }
    /** @return list<array<string,mixed>> */
    public function audiences(int $resource): array
    {
        $q = $this->pdo()->prepare('SELECT * FROM booking_resource_audiences WHERE resource_id=? ORDER BY audience_type,target_id');
        $q->execute([$resource]);
        return $q->fetchAll();
    }
    /** @return array<string,list<array<string,mixed>>> */
    public function lookups(): array
    {
        $p = $this->pdo();
        return ['types' => $p->query('SELECT * FROM booking_resource_types ORDER BY sort_order,name')->fetchAll(), 'organizations' => $p->query('SELECT id,name,code FROM organizational_units WHERE is_active=1 AND deleted_at IS NULL ORDER BY name')->fetchAll(), 'groups' => $p->query('SELECT id,name FROM user_groups WHERE is_active=1 ORDER BY name')->fetchAll(), 'roles' => $p->query('SELECT id,name FROM roles WHERE is_active=1 ORDER BY name')->fetchAll(), 'users' => $p->query("SELECT id,display_name,username FROM users WHERE status='active' ORDER BY display_name")->fetchAll()];
    }
    /** @return list<array<string,mixed>> */
    public function scopedBookings(int $user): array
    {
        $q = $this->pdo()->prepare("SELECT b.*,r.name resource_name,u.display_name user_name,ou.name owner_name FROM resource_bookings b INNER JOIN booking_resources r ON r.id=b.resource_id INNER JOIN users u ON u.id=b.user_id INNER JOIN organizational_units ou ON ou.id=r.owner_organizational_unit_id WHERE EXISTS(SELECT 1 FROM user_role_assignments ura INNER JOIN role_permissions rp ON rp.role_id=ura.role_id INNER JOIN permissions p ON p.id=rp.permission_id WHERE ura.user_id=? AND p.code='booking.view_all' AND (ura.valid_until IS NULL OR ura.valid_until>UTC_TIMESTAMP(6)) AND (ura.scope_type='global' OR EXISTS(SELECT 1 FROM organizational_unit_closure c WHERE c.ancestor_id=ura.scope_organizational_unit_id AND c.descendant_id=r.owner_organizational_unit_id))) ORDER BY b.starts_at DESC LIMIT 500");
        $q->execute([$user]);
        return $q->fetchAll();
    }
    /** @return array<string,mixed> */
    public function report(int $user): array
    {
        $rows = $this->scopedBookings($user);
        $total = count($rows);
        $cancelled = count(array_filter($rows, fn($r) => $r['status'] === 'cancelled'));
        $noShow = count(array_filter($rows, fn($r) => $r['status'] === 'no_show'));
        $confirmed = count(array_filter($rows, fn($r) => in_array($r['status'], ['confirmed', 'completed'], true)));
        $resources = [];
        $organizations = [];
        foreach ($rows as $row) {
            $resource = (string) $row['resource_name'];
            $organization = (string) $row['owner_name'];
            $hours = max(0, (strtotime((string) $row['ends_at']) - strtotime((string) $row['starts_at'])) / 3600);
            $resources[$resource] ??= ['name' => $resource, 'bookings' => 0, 'booked_hours' => 0.0, 'occupied_unit_hours' => 0.0];
            $resources[$resource]['bookings']++;
            if (!in_array($row['status'], ['cancelled', 'rejected'], true)) {
                $resources[$resource]['booked_hours'] += $hours;
                $resources[$resource]['occupied_unit_hours'] += $hours * (int) $row['quantity'];
            }
            $organizations[$organization] = ($organizations[$organization] ?? 0) + 1;
        }
        usort($resources, fn(array $a, array $b): int => $b['bookings'] <=> $a['bookings']);
        arsort($organizations);
        return [
            'total' => $total,
            'confirmed' => $confirmed,
            'pending' => count(array_filter($rows, fn($r) => $r['status'] === 'pending')),
            'cancelled' => $cancelled,
            'no_show' => $noShow,
            'cancellation_rate' => $total ? round($cancelled / $total * 100, 1) : 0,
            'no_show_rate' => $total ? round($noShow / $total * 100, 1) : 0,
            'resources' => array_values($resources),
            'organizations' => $organizations,
        ];
    }
    private function visibilitySql(): string
    {
        return "EXISTS(SELECT 1 FROM booking_resource_audiences a WHERE a.resource_id=r.id AND (a.audience_type='company' OR (a.audience_type='user' AND a.target_id=:visibility_user1) OR (a.audience_type='group' AND EXISTS(SELECT 1 FROM user_group_members gm WHERE gm.group_id=a.target_id AND gm.user_id=:visibility_user2)) OR (a.audience_type='role' AND EXISTS(SELECT 1 FROM user_role_assignments ra WHERE ra.role_id=a.target_id AND ra.user_id=:visibility_user3 AND (ra.valid_until IS NULL OR ra.valid_until>UTC_TIMESTAMP(6)))) OR (a.audience_type='organization' AND EXISTS(SELECT 1 FROM user_organizational_units uou WHERE uou.user_id=:visibility_user4 AND (uou.valid_until IS NULL OR uou.valid_until>UTC_TIMESTAMP(6)) AND (uou.organizational_unit_id=a.target_id OR (a.include_descendants=1 AND EXISTS(SELECT 1 FROM organizational_unit_closure oc WHERE oc.ancestor_id=a.target_id AND oc.descendant_id=uou.organizational_unit_id)))))))";
    }
    /** @return array<string,int> */
    private function visibilityParams(int $user): array
    {
        return ['visibility_user1' => $user, 'visibility_user2' => $user, 'visibility_user3' => $user, 'visibility_user4' => $user];
    }
}
