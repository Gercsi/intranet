<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Database\AdminSeeder;
use Intranet\Modules\Identity\Exceptions\IdentityAdminAccessDenied;
use Intranet\Modules\Identity\Exceptions\IdentityAdminValidationException;
use Intranet\Modules\Identity\Repositories\IdentityAdminRepository;
use Intranet\Modules\Identity\Services\IdentityAdminService;
use Tests\Support\DatabaseTestCase;

final class IdentityAdminServiceTest extends DatabaseTestCase
{
    public function testUserLifecyclePasswordResetAndSessionRevoke(): void
    {
        $suffix=bin2hex(random_bytes(5));$actor=$this->admin('identity-'.$suffix);$service=$this->service($actor);$org=$service->execute('organization_save',['code'=>'id_org_'.$suffix,'name'=>'Identity Org','type'=>'department','ticket_prefix'=>'I'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);
        $user=$service->execute('user_create',['username'=>'new.'.$suffix,'email'=>'new.'.$suffix.'@example.test','display_name'=>'New User','temporary_password'=>'Secure-Initial!9'.$suffix,'must_change_password'=>'1','primary_organizational_unit_id'=>$org,'locale'=>'hu','timezone'=>'Europe/Budapest','status'=>'active'],$actor);self::assertIsInt($user);
        $pdo=self::$connection->pdo();self::assertSame('LOCAL',$pdo->query('SELECT source FROM users WHERE id='.$user)->fetchColumn());self::assertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM authentication_identities WHERE user_id='.$user." AND provider='local'")->fetchColumn());self::assertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM user_organizational_units WHERE user_id='.$user.' AND is_primary=1')->fetchColumn());$authRepo=new \Intranet\Core\Auth\UserRepository(self::$connection);self::assertTrue($authRepo->findActiveIdentity($user)?->mustChangePassword);$changed='Changed-Secure!Pass9'.$suffix;$authRepo->completeForcedPasswordChange($user,password_hash($changed,PASSWORD_ARGON2ID));self::assertFalse($authRepo->findActiveIdentity($user)?->mustChangePassword);self::assertTrue(password_verify($changed,(string)$pdo->query('SELECT password_hash FROM local_credentials WHERE user_id='.$user)->fetchColumn()));
        $baseline=$pdo->query("SELECT r.code FROM user_role_assignments a INNER JOIN roles r ON r.id=a.role_id WHERE a.user_id={$user} AND r.code IN ('intranet_user','ticket_requester') ORDER BY r.code")->fetchAll(\PDO::FETCH_COLUMN);self::assertSame(['intranet_user','ticket_requester'],$baseline);
        try{$service->execute('user_create',['username'=>'new.'.$suffix,'email'=>'other.'.$suffix.'@example.test','display_name'=>'Duplicate','temporary_password'=>'Secure-Duplicate!9'.$suffix,'primary_organizational_unit_id'=>$org,'status'=>'active'],$actor);self::fail('Duplicate username accepted.');}catch(IdentityAdminValidationException){self::assertTrue(true);}
        $hash=hash('sha256','session-'.$suffix);$pdo->prepare('INSERT INTO user_sessions(id_hash,user_id,payload,last_activity_at,expires_at) VALUES (?,?,?,UTC_TIMESTAMP(6),DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 1 HOUR))')->execute([$hash,$user,'payload']);$service->execute('user_password',['id'=>$user,'temporary_password'=>'Secure-Reset!Pass9'.$suffix],$actor);self::assertNotNull($pdo->query("SELECT revoked_at FROM user_sessions WHERE id_hash='{$hash}'")->fetchColumn());self::assertSame(1,(int)$pdo->query('SELECT must_change_password FROM local_credentials WHERE user_id='.$user)->fetchColumn());
        $service->execute('user_status',['id'=>$user,'status'=>'deactivated','revoke_sessions'=>'1','reason'=>'Teszt'],$actor);self::assertSame('deactivated',$pdo->query('SELECT status FROM users WHERE id='.$user)->fetchColumn());$repo=new \Intranet\Core\Auth\UserRepository(self::$connection);self::assertNull($repo->findActiveLocalByIdentifier('new.'.$suffix));
        $service->execute('user_status',['id'=>$user,'status'=>'active'],$actor);self::assertSame('active',$pdo->query('SELECT status FROM users WHERE id='.$user)->fetchColumn());$service->execute('user_status',['id'=>$user,'status'=>'suspended'],$actor);$service->execute('user_unlock',['id'=>$user],$actor);self::assertSame('active',$pdo->query('SELECT status FROM users WHERE id='.$user)->fetchColumn());
        $audit=$pdo->query('SELECT GROUP_CONCAT(event_type) FROM audit_logs WHERE actor_user_id='.$actor)->fetchColumn();self::assertStringContainsString('identity.user_created',(string)$audit);self::assertStringNotContainsString('Secure-Reset',(string)$pdo->query('SELECT GROUP_CONCAT(COALESCE(new_values,\'\')) FROM audit_logs WHERE actor_user_id='.$actor)->fetchColumn());
    }

    public function testOrganizationHierarchyCycleDependenciesAndPrimaryMembership(): void
    {
        $suffix=bin2hex(random_bytes(5));$actor=$this->admin('org-'.$suffix);$service=$this->service($actor);$root=$service->execute('organization_save',['code'=>'root_'.$suffix,'name'=>'Root','type'=>'company','ticket_prefix'=>'R'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);$child=$service->execute('organization_save',['parent_id'=>$root,'code'=>'child_'.$suffix,'name'=>'Child','type'=>'team','ticket_prefix'=>'C'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);self::assertSame(1,(int)$this->depth($root,$child));
        try{$service->execute('organization_save',['id'=>$root,'parent_id'=>$child,'code'=>'root_'.$suffix,'name'=>'Root','type'=>'company','ticket_prefix'=>'R'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);self::fail('Cycle accepted.');}catch(IdentityAdminValidationException){self::assertTrue(true);}
        $user=$service->execute('user_create',['username'=>'member.'.$suffix,'email'=>'member.'.$suffix.'@example.test','display_name'=>'Member','temporary_password'=>'Secure-Member!Pass9'.$suffix,'primary_organizational_unit_id'=>$root,'status'=>'active'],$actor);$service->execute('membership_save',['user_id'=>$user,'organizational_unit_id'=>$child,'is_primary'=>'1'],$actor);self::assertSame(1,(int)self::$connection->pdo()->query('SELECT COUNT(*) FROM user_organizational_units WHERE user_id='.$user.' AND is_primary=1')->fetchColumn());
        try{$service->execute('membership_remove',['user_id'=>$user,'organizational_unit_id'=>$child],$actor);self::fail('Primary membership removed.');}catch(IdentityAdminValidationException){self::assertTrue(true);}
        try{$service->execute('organization_save',['id'=>$child,'parent_id'=>$root,'code'=>'child_'.$suffix,'name'=>'Child','type'=>'team','ticket_prefix'=>'C'.strtoupper(substr($suffix,0,5))],$actor);self::fail('Organization with active member deactivated.');}catch(IdentityAdminValidationException $e){self::assertArrayHasKey('is_active',$e->errors);}
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $suffix=bin2hex(random_bytes(5));$actor=$this->admin('email-admin-'.$suffix);$service=$this->service($actor);$org=$service->execute('organization_save',['code'=>'email_org_'.$suffix,'name'=>'E-mail Org','type'=>'department','ticket_prefix'=>'E'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);$data=['email'=>'same.'.$suffix.'@example.test','display_name'=>'First','temporary_password'=>'Secure-Email!Pass9'.$suffix,'primary_organizational_unit_id'=>$org,'status'=>'active'];$service->execute('user_create',$data+['username'=>'first.'.$suffix],$actor);$this->expectException(IdentityAdminValidationException::class);$service->execute('user_create',$data+['username'=>'second.'.$suffix,'display_name'=>'Second'],$actor);
    }

    public function testGroupsScopedRolesRemovalUnauthorizedAndLastAdminProtection(): void
    {
        $suffix=bin2hex(random_bytes(5));$actor=$this->admin('rbac-admin-'.$suffix);$service=$this->service($actor);$org=$service->execute('organization_save',['code'=>'scope_'.$suffix,'name'=>'Scope','type'=>'division','ticket_prefix'=>'S'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$actor);$user=$service->execute('user_create',['username'=>'scoped.'.$suffix,'email'=>'scoped.'.$suffix.'@example.test','display_name'=>'Scoped','temporary_password'=>'Secure-Scoped!Pass9'.$suffix,'primary_organizational_unit_id'=>$org,'status'=>'active'],$actor);
        $group=$service->execute('group_save',['code'=>'pilot_'.$suffix,'name'=>'Pilot Users','description'=>'Teszt','is_active'=>'1'],$actor);$service->execute('group_member_add',['group_id'=>$group,'user_id'=>$user],$actor);self::assertSame(1,(int)self::$connection->pdo()->query('SELECT COUNT(*) FROM user_group_members WHERE group_id='.$group.' AND user_id='.$user)->fetchColumn());$service->execute('group_member_remove',['group_id'=>$group,'user_id'=>$user],$actor);self::assertSame(0,(int)self::$connection->pdo()->query('SELECT COUNT(*) FROM user_group_members WHERE group_id='.$group.' AND user_id='.$user)->fetchColumn());
        $role=$service->execute('role_save',['code'=>'scoped_role_'.$suffix,'name'=>'Scoped Role','is_active'=>'1'],$actor);$permission=(int)self::$connection->pdo()->query("SELECT id FROM permissions WHERE code='organization.view'")->fetchColumn();$service->execute('role_permissions',['role_id'=>$role,'permission_ids'=>[$permission]],$actor);$service->execute('role_assign',['user_id'=>$user,'role_id'=>$role,'scope_type'=>'organizational_unit','scope_organizational_unit_id'=>$org],$actor);$assignment=(int)self::$connection->pdo()->query('SELECT id FROM user_role_assignments WHERE user_id='.$user.' AND role_id='.$role)->fetchColumn();self::assertGreaterThan(0,$assignment);$service->execute('role_remove',['assignment_id'=>$assignment],$actor);self::assertSame(0,(int)self::$connection->pdo()->query('SELECT COUNT(*) FROM user_role_assignments WHERE id='.$assignment)->fetchColumn());
        $outsider=$this->plainUser('unauthorized-'.$suffix);$this->expectException(IdentityAdminAccessDenied::class);$this->service($outsider)->execute('group_save',['code'=>'nope_'.$suffix,'name'=>'Nope','is_active'=>'1'],$outsider);
    }

    public function testLastActiveSystemAdminCannotBeDisabledOrLoseRole(): void
    {
        $suffix=bin2hex(random_bytes(5));$actor=$this->admin('last-admin-'.$suffix);$pdo=self::$connection->pdo();$q=$pdo->query("SELECT DISTINCT u.id,u.status FROM users u INNER JOIN user_role_assignments a ON a.user_id=u.id INNER JOIN roles r ON r.id=a.role_id WHERE r.code='system_admin' AND u.id<>".$actor);$others=$q->fetchAll();try{foreach($others as $other){$pdo->exec("UPDATE users SET status='deactivated' WHERE id=".(int)$other['id']);}$service=$this->service($actor);try{$service->execute('user_status',['id'=>$actor,'status'=>'deactivated'],$actor);self::fail('Last admin disabled.');}catch(IdentityAdminValidationException){self::assertTrue(true);}$assignment=(int)$pdo->query("SELECT a.id FROM user_role_assignments a INNER JOIN roles r ON r.id=a.role_id WHERE a.user_id={$actor} AND r.code='system_admin' LIMIT 1")->fetchColumn();try{$service->execute('role_remove',['assignment_id'=>$assignment],$actor);self::fail('Last admin role removed.');}catch(IdentityAdminValidationException){self::assertTrue(true);}}finally{foreach($others as $other){$stmt=$pdo->prepare('UPDATE users SET status=? WHERE id=?');$stmt->execute([$other['status'],$other['id']]);}}
    }

    private function service(int $actor): IdentityAdminService { $auth=$this->auth($actor);$repo=new IdentityAdminRepository(self::$connection,(string)self::$config->get('app.key'));return new IdentityAdminService(self::$connection,new Authorizer($auth,new PermissionGrantRepository(self::$connection)),new AuditLogger(self::$connection),$repo); }
    private function admin(string $name): int { return(new AdminSeeder(self::$connection))->run($name,$name.'@example.test',$name,'Secure-Admin!Pass9-'.bin2hex(random_bytes(4))); }
    private function plainUser(string $name): int { $q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,status) VALUES (?,?,?,'active')");$q->execute([$name,$name.'@example.test',$name]);return(int)self::$connection->pdo()->lastInsertId(); }
    private function auth(int $id): AuthContext { $q=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();$a=new AuthContext();$a->setUser(new UserIdentity($id,$u['username'],$u['display_name'],$u['email'],$u['locale']));return$a; }
    private function depth(int $ancestor,int $descendant): int { $q=self::$connection->pdo()->prepare('SELECT depth FROM organizational_unit_closure WHERE ancestor_id=? AND descendant_id=?');$q->execute([$ancestor,$descendant]);return(int)$q->fetchColumn(); }
}
