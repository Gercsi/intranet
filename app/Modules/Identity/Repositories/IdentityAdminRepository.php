<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Repositories;

use Intranet\Core\Database\Connection;
use PDO;

final class IdentityAdminRepository
{
    public function __construct(private readonly Connection $connection, private readonly string $appKey, private readonly int $lockWindowSeconds = 900)
    {
    }

    /** @return array<string,int> */
    public function dashboard(): array
    {
        $p=$this->connection->pdo();$scalar=static fn(PDO $p,string $sql):int=>(int)$p->query($sql)->fetchColumn();
        return ['activeUsers'=>$scalar($p,"SELECT COUNT(*) FROM users WHERE status='active'"),'disabledUsers'=>$scalar($p,"SELECT COUNT(*) FROM users WHERE status='deactivated'"),'lockedUsers'=>$scalar($p,"SELECT COUNT(*) FROM users WHERE status='suspended'"),'organizations'=>$scalar($p,"SELECT COUNT(*) FROM organizational_units WHERE is_active=1 AND deleted_at IS NULL"),'groups'=>$scalar($p,"SELECT COUNT(*) FROM user_groups WHERE is_active=1"),'sessions'=>$scalar($p,"SELECT COUNT(*) FROM user_sessions WHERE revoked_at IS NULL AND expires_at>UTC_TIMESTAMP(6)")];
    }

    /** @param array<string,mixed> $filters @return list<array<string,mixed>> */
    public function users(array $filters=[]): array
    {
        $where=[];$params=[];$search=trim((string)($filters['search']??''));if($search!==''){$where[]='(u.display_name LIKE :search OR u.username LIKE :search OR u.email LIKE :search)';$params['search']='%'.$search.'%';}
        $status=trim((string)($filters['status']??''));if(in_array($status,['active','suspended','deactivated','invited'],true)){$where[]='u.status=:status';$params['status']=$status;}
        foreach(['organization_id'=>'uo.organizational_unit_id','group_id'=>'ugm.group_id','role_id'=>'ura.role_id'] as $key=>$column){$value=(int)($filters[$key]??0);if($value>0){$where[]=$column.'=:'.$key;$params[$key]=$value;}}
        $sql="SELECT u.*,po.name primary_organization,(SELECT GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ', ') FROM user_role_assignments a INNER JOIN roles r ON r.id=a.role_id WHERE a.user_id=u.id AND (a.valid_until IS NULL OR a.valid_until>UTC_TIMESTAMP(6))) role_names,(SELECT GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ', ') FROM user_group_members gm INNER JOIN user_groups g ON g.id=gm.group_id WHERE gm.user_id=u.id AND g.is_active=1) group_names,lc.locked_until,lc.failed_attempts,(SELECT GROUP_CONCAT(ai.provider ORDER BY ai.provider SEPARATOR ', ') FROM authentication_identities ai WHERE ai.user_id=u.id) providers FROM users u LEFT JOIN user_organizational_units uo ON uo.user_id=u.id AND uo.is_primary=1 LEFT JOIN organizational_units po ON po.id=uo.organizational_unit_id LEFT JOIN user_group_members ugm ON ugm.user_id=u.id LEFT JOIN user_role_assignments ura ON ura.user_id=u.id LEFT JOIN local_credentials lc ON lc.user_id=u.id".($where?' WHERE '.implode(' AND ',$where):'').' GROUP BY u.id ORDER BY u.display_name';
        $q=$this->connection->pdo()->prepare($sql);$q->execute($params);$rows=$q->fetchAll();foreach($rows as &$row){$row['recent_failed_attempts']=$this->lockoutCount((string)$row['username'],(string)$row['email']);}unset($row);return$rows;
    }

    /** @return array<string,mixed>|null */
    public function user(int $id): ?array { $q=$this->connection->pdo()->prepare('SELECT u.*,lc.must_change_password,lc.failed_attempts,lc.locked_until,GROUP_CONCAT(DISTINCT ai.provider ORDER BY ai.provider SEPARATOR ", ") providers FROM users u LEFT JOIN local_credentials lc ON lc.user_id=u.id LEFT JOIN authentication_identities ai ON ai.user_id=u.id WHERE u.id=:id GROUP BY u.id');$q->execute(['id'=>$id]);$r=$q->fetch();if(!is_array($r)){return null;}$r['recent_failed_attempts']=$this->lockoutCount((string)$r['username'],(string)$r['email']);return$r; }
    /** @return list<array<string,mixed>> */
    public function memberships(?int $user=null): array { $sql='SELECT uo.*,u.display_name,ou.name organizational_unit_name FROM user_organizational_units uo INNER JOIN users u ON u.id=uo.user_id INNER JOIN organizational_units ou ON ou.id=uo.organizational_unit_id'.($user!==null?' WHERE uo.user_id=:user':'').' ORDER BY u.display_name,uo.is_primary DESC,ou.name';$q=$this->connection->pdo()->prepare($sql);$q->execute($user!==null?['user'=>$user]:[]);return$q->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function organizations(): array { return$this->connection->pdo()->query("WITH RECURSIVE tree AS (SELECT id,CAST(LPAD(id,20,'0') AS CHAR(1000)) tree_path,CAST(name AS CHAR(2000)) display_path,0 depth FROM organizational_units WHERE parent_id IS NULL AND deleted_at IS NULL UNION ALL SELECT child.id,CONCAT(tree.tree_path,'/',LPAD(child.id,20,'0')),CONCAT(tree.display_path,' / ',child.name),tree.depth+1 FROM organizational_units child INNER JOIN tree ON tree.id=child.parent_id WHERE child.deleted_at IS NULL) SELECT ou.*,m.display_name manager_name,tree.depth,tree.display_path,(SELECT COUNT(*) FROM user_organizational_units uo INNER JOIN users u ON u.id=uo.user_id WHERE uo.organizational_unit_id=ou.id AND u.status='active') active_user_count,(SELECT COUNT(*) FROM organizational_unit_closure c WHERE c.ancestor_id=ou.id AND c.depth>0) descendant_count FROM tree INNER JOIN organizational_units ou ON ou.id=tree.id LEFT JOIN users m ON m.id=ou.manager_user_id ORDER BY tree.tree_path")->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function groups(): array { return$this->connection->pdo()->query('SELECT g.*,(SELECT COUNT(*) FROM user_group_members gm WHERE gm.group_id=g.id) member_count FROM user_groups g ORDER BY g.name')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function groupMembers(): array { return$this->connection->pdo()->query('SELECT gm.group_id,gm.user_id,g.name group_name,u.display_name FROM user_group_members gm INNER JOIN user_groups g ON g.id=gm.group_id INNER JOIN users u ON u.id=gm.user_id ORDER BY g.name,u.display_name')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function roles(): array { return$this->connection->pdo()->query('SELECT r.*,(SELECT GROUP_CONCAT(p.code ORDER BY p.code SEPARATOR ", ") FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=r.id) permission_codes,(SELECT COUNT(*) FROM user_role_assignments a WHERE a.role_id=r.id AND (a.valid_until IS NULL OR a.valid_until>UTC_TIMESTAMP(6))) assignment_count FROM roles r ORDER BY r.is_system DESC,r.name')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function permissions(): array { return$this->connection->pdo()->query('SELECT * FROM permissions ORDER BY module,code')->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function roleAssignments(?int $user=null): array { $sql='SELECT a.*,u.display_name,r.name role_name,r.code role_code,ou.name scope_name,creator.display_name created_by_name FROM user_role_assignments a INNER JOIN users u ON u.id=a.user_id INNER JOIN roles r ON r.id=a.role_id LEFT JOIN organizational_units ou ON ou.id=a.scope_organizational_unit_id LEFT JOIN users creator ON creator.id=a.created_by'.($user!==null?' WHERE a.user_id=:user':'').' ORDER BY u.display_name,r.name,a.created_at DESC';$q=$this->connection->pdo()->prepare($sql);$q->execute($user!==null?['user'=>$user]:[]);return$q->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function sessions(?int $user=null): array { $sql="SELECT s.id_hash,CONCAT('…',RIGHT(s.id_hash,8)) session_reference,s.user_id,u.display_name,s.created_at,s.last_activity_at,s.expires_at,s.revoked_at,IF(s.ip_hash IS NULL,'—',CONCAT('hash:',LEFT(s.ip_hash,10))) ip_reference,IF(s.user_agent_hash IS NULL,'—',CONCAT('hash:',LEFT(s.user_agent_hash,10))) user_agent_reference FROM user_sessions s LEFT JOIN users u ON u.id=s.user_id".($user!==null?' WHERE s.user_id=:user':'').' ORDER BY s.last_activity_at DESC LIMIT 300';$q=$this->connection->pdo()->prepare($sql);$q->execute($user!==null?['user'=>$user]:[]);return$q->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function audits(int $limit=100): array { $q=$this->connection->pdo()->prepare('SELECT a.*,u.display_name actor_name FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.event_type LIKE \'identity.%\' OR a.event_type LIKE \'organization.%\' OR a.event_type LIKE \'group.%\' OR a.event_type LIKE \'rbac.%\' ORDER BY a.occurred_at DESC LIMIT :limit');$q->bindValue('limit',max(1,min(500,$limit)),PDO::PARAM_INT);$q->execute();return$q->fetchAll(); }
    /** @return list<array<string,mixed>> */
    public function activeUsers(): array { return$this->connection->pdo()->query("SELECT id,display_name,username FROM users WHERE status='active' ORDER BY display_name")->fetchAll(); }

    public function identifierHash(string $identifier): string { return hash_hmac('sha256',mb_strtolower(trim($identifier)),$this->appKey); }
    public function lockWindowSeconds(): int { return$this->lockWindowSeconds; }
    private function lockoutCount(string $username,string $email): int { $q=$this->connection->pdo()->prepare('SELECT COUNT(*) FROM login_attempts WHERE succeeded=0 AND attempted_at>=:cutoff AND identifier_hash IN (:username,:email)');$q->execute(['cutoff'=>gmdate('Y-m-d H:i:s',time()-$this->lockWindowSeconds),'username'=>$this->identifierHash($username),'email'=>$this->identifierHash($email)]);return(int)$q->fetchColumn(); }
}
