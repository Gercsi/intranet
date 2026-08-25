<?php

declare(strict_types=1);

namespace Tests\Integration;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Services\TicketAdminService;
use Tests\Support\DatabaseTestCase;

final class TicketAdminServiceTest extends DatabaseTestCase
{
    public function testConfigurationManagerCanCreateAndEditQueueAndCategory(): void
    {
        $suffix=bin2hex(random_bytes(5));$user=$this->user('config-'.$suffix);$this->assign($user,'ticket_configuration_manager');$service=$this->service($user);$pdo=self::$connection->pdo();$pdo->prepare('INSERT INTO organizational_units(code,name,type,ticket_prefix) VALUES (?,?,\'department\',?)')->execute(['admin_org_'.$suffix,'Admin Org '.$suffix,'A'.strtoupper(substr($suffix,0,5))]);$org=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,0)')->execute([$org,$org]);
        $queue=$service->save('queue',['organizational_unit_id'=>$org,'code'=>'queue_'.$suffix,'name_hu'=>'Teszt queue','name_en'=>'Test queue','is_active'=>'1'],$user);self::assertGreaterThan(0,$queue);
        $category=$service->save('category',['owner_organizational_unit_id'=>$org,'code'=>'category_'.$suffix,'name_hu'=>'Teszt kategória','name_en'=>'Test category','sort_order'=>'10','is_active'=>'1'],$user);self::assertGreaterThan(0,$category);
        $service->save('queue',['id'=>$queue,'organizational_unit_id'=>$org,'code'=>'queue_'.$suffix,'name_hu'=>'Módosított queue','name_en'=>'Updated queue','is_restricted_capable'=>'1','is_active'=>'1'],$user);$row=$pdo->query('SELECT name_hu,is_restricted_capable FROM ticket_queues WHERE id='.$queue)->fetch();self::assertSame('Módosított queue',$row['name_hu']);self::assertSame(1,(int)$row['is_restricted_capable']);self::assertSame(3,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE actor_user_id={$user} AND event_type LIKE 'ticket.config_%_saved'")->fetchColumn());
        $agent=$this->user('queue-agent-'.$suffix);$service->save('queue_agent',['queue_id'=>$queue,'user_id'=>$agent,'is_manager'=>'1','can_view_restricted'=>'1'],$user);$assignment=$pdo->query("SELECT ura.scope_organizational_unit_id FROM user_role_assignments ura INNER JOIN roles r ON r.id=ura.role_id WHERE ura.user_id={$agent} AND r.code='ticket_manager'")->fetchColumn();self::assertSame($org,(int)$assignment);$service->remove('queue_agent',['queue_id'=>$queue,'user_id'=>$agent],$user);self::assertSame(0,(int)$pdo->query("SELECT COUNT(*) FROM ticket_queue_agents WHERE queue_id={$queue} AND user_id={$agent}")->fetchColumn());
    }

    public function testOrganizationClosureIsMaintainedAndCyclesAreRejected(): void
    {
        $suffix=bin2hex(random_bytes(5));$user=$this->user('org-admin-'.$suffix);$this->ensureOrgAdmin($user);$service=$this->service($user);$root=$service->save('organization',['code'=>'root_'.$suffix,'name'=>'Root '.$suffix,'type'=>'company','ticket_prefix'=>'R'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$user);$child=$service->save('organization',['parent_id'=>$root,'code'=>'child_'.$suffix,'name'=>'Child '.$suffix,'type'=>'department','ticket_prefix'=>'C'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$user);$q=self::$connection->pdo()->prepare('SELECT depth FROM organizational_unit_closure WHERE ancestor_id=? AND descendant_id=?');$q->execute([$root,$child]);self::assertSame(1,(int)$q->fetchColumn());
        $this->expectException(TicketValidationException::class);$service->save('organization',['id'=>$root,'parent_id'=>$child,'code'=>'root_'.$suffix,'name'=>'Root '.$suffix,'type'=>'company','ticket_prefix'=>'R'.strtoupper(substr($suffix,0,5)),'is_active'=>'1'],$user);
    }

    public function testTemplatePrerequisitesAndDuplicateVersionReturnValidationErrors():void
    {
        $suffix=bin2hex(random_bytes(5));$user=$this->user('template-'.$suffix);$this->assign($user,'ticket_configuration_manager');$service=$this->service($user);$pdo=self::$connection->pdo();$org=$pdo->query('SELECT id FROM organizational_units WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();$workflow=$pdo->query("SELECT id FROM ticket_workflows WHERE code='default'")->fetchColumn();$pdo->prepare('INSERT INTO ticket_categories(owner_organizational_unit_id,code,name_hu,name_en,default_workflow_id,is_active) VALUES (?,?,?,?,?,1)')->execute([$org,'tpl_'.$suffix,'Sablon kategória','Template category',$workflow]);$category=(int)$pdo->lastInsertId();$id=$service->save('template',['category_id'=>$category,'name'=>'Alap sablon','version'=>1,'is_active'=>'1'],$user);self::assertGreaterThan(0,$id);try{$service->save('template',['category_id'=>$category,'name'=>'Duplikált','version'=>1],$user);self::fail('Duplicate template version accepted.');}catch(TicketValidationException $e){self::assertArrayHasKey('version',$e->errors);}try{$service->save('template',['category_id'=>999999999,'name'=>'Hibás','version'=>1],$user);self::fail('Missing category accepted.');}catch(TicketValidationException $e){self::assertArrayHasKey('category_id',$e->errors);}

        $pdo->prepare('INSERT INTO ticket_categories(owner_organizational_unit_id,code,name_hu,name_en,default_workflow_id,is_active) VALUES (?,?,?,?,?,1)')->execute([$org,'other_'.$suffix,'Másik kategória','Other category',$workflow]);$otherCategory=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ticket_subcategories(category_id,code,name_hu,name_en,is_active) VALUES (?,?,?,?,1)')->execute([$otherCategory,'wrong_'.$suffix,'Idegen alkategória','Foreign subcategory']);$foreignSubcategory=(int)$pdo->lastInsertId();
        try{$service->save('template',['category_id'=>$category,'subcategory_id'=>$foreignSubcategory,'name'=>'Manipulált sablon','version'=>2],$user);self::fail('Foreign subcategory accepted for template.');}catch(TicketValidationException $e){self::assertSame('A kiválasztott alkategória nem tartozik a megadott kategóriához.',$e->errors['subcategory_id'][0]??null);}
        try{$service->save('routing',['name'=>'Manipulált routing','priority_order'=>999,'category_id'=>$category,'subcategory_id'=>$foreignSubcategory,'destination_organizational_unit_id'=>$org,'is_active'=>'1'],$user);self::fail('Foreign subcategory accepted for routing.');}catch(TicketValidationException $e){self::assertSame('A kiválasztott alkategória nem tartozik a megadott kategóriához.',$e->errors['subcategory_id'][0]??null);}
    }

    public function testSelectFieldInlineOptionsAreNormalizedRenderedAndSynchronised():void
    {
        $suffix=bin2hex(random_bytes(5));$user=$this->user('select-options-'.$suffix);$this->assign($user,'ticket_configuration_manager');$service=$this->service($user);$pdo=self::$connection->pdo();$org=(int)$pdo->query('SELECT id FROM organizational_units WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();$workflow=(int)$pdo->query("SELECT id FROM ticket_workflows WHERE code='default'")->fetchColumn();
        $category=$service->save('category',['owner_organizational_unit_id'=>$org,'code'=>'select_'.$suffix,'name_hu'=>'Select teszt','name_en'=>'Select test','default_workflow_id'=>$workflow,'is_active'=>'1'],$user);$template=$service->save('template',['category_id'=>$category,'name'=>'Select sablon','version'=>1,'is_active'=>'1'],$user);
        $field=$service->save('field',['template_id'=>$template,'field_key'=>'building','field_type'=>'single_select','label_hu'=>'Épület','label_en'=>'Building','sort_order'=>10,'is_required'=>'1','validation_rules'=>'{"required":true}','options_json'=>'{"A":{"hu":"Főépület","en":"Main building"},"B":"72A"}'],$user);
        $rows=$pdo->query('SELECT option_key,label_hu,label_en,is_active FROM ticket_field_options WHERE field_id='.$field.' ORDER BY sort_order')->fetchAll();self::assertCount(2,$rows);self::assertSame('a',$rows[0]['option_key']);self::assertSame('Main building',$rows[0]['label_en']);
        $rendered=(new TicketConfigRepository(self::$connection))->templateFields($template);self::assertCount(2,$rendered[0]['options']);self::assertSame('Főépület',$rendered[0]['options'][0]['label_hu']);
        $service->save('field',['id'=>$field,'template_id'=>$template,'field_key'=>'building','field_type'=>'single_select','label_hu'=>'Épület','label_en'=>'Building','sort_order'=>10,'is_required'=>'1','validation_rules'=>'{"required":true}','options_json'=>'{"B":{"hu":"72A épület","en":"Building 72A"}}'],$user);
        self::assertSame(1,(int)$pdo->query('SELECT COUNT(*) FROM ticket_field_options WHERE field_id='.$field.' AND is_active=1')->fetchColumn());self::assertSame('Building 72A',(string)$pdo->query("SELECT label_en FROM ticket_field_options WHERE field_id={$field} AND option_key='b'")->fetchColumn());
        $pdo->prepare("INSERT INTO ticket_form_fields(template_id,field_key,field_type,label_hu,label_en,is_required,sort_order,validation_rules) VALUES (?,'legacy_select','single_select','Régi select','Legacy select',1,20,?)")->execute([$template,'{"A":"Első","B":"Második"}']);$legacyId=(int)$pdo->lastInsertId();$legacyFields=(new TicketConfigRepository(self::$connection))->templateFields($template);$legacy=array_values(array_filter($legacyFields,static fn(array$row):bool=>(int)$row['id']===$legacyId))[0];self::assertCount(2,$legacy['options']);self::assertSame('a',$legacy['options'][0]['option_key']);
    }

    private function service(int $user): TicketAdminService { $auth=$this->auth($user);return new TicketAdminService(self::$connection,new Authorizer($auth,new PermissionGrantRepository(self::$connection)),new AuditLogger(self::$connection)); }
    private function auth(int $id): AuthContext { $q=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();$a=new AuthContext();$a->setUser(new UserIdentity($id,$u['username'],$u['display_name'],$u['email'],$u['locale']));return$a; }
    private function user(string $name): int { $q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES (?,?,?,'hu','active')");$q->execute([$name,$name.'@example.test',$name]);return(int)self::$connection->pdo()->lastInsertId(); }
    private function assign(int $user,string $role): void { self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type) SELECT ?,id,'global' FROM roles WHERE code=?")->execute([$user,$role]); }
    private function ensureOrgAdmin(int $user): void { $p=self::$connection->pdo();$p->exec("INSERT INTO permissions(code,module,description) VALUES ('org.manage','identity','Szervezet kezelése') ON DUPLICATE KEY UPDATE description=VALUES(description)");$p->exec("INSERT INTO roles(code,name,is_system) VALUES ('test_org_admin','Test Org Admin',1) ON DUPLICATE KEY UPDATE name=VALUES(name)");$p->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r,permissions p WHERE r.code='test_org_admin' AND p.code='org.manage'");$this->assign($user,'test_org_admin'); }
}
