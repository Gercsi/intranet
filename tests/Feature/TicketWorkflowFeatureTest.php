<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Http\Request;
use Intranet\Modules\Ticket\Controllers\TicketFileController;
use Intranet\Modules\Ticket\DTO\TicketInput;
use Intranet\Modules\Ticket\Exceptions\TicketAccessDenied;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Policies\TicketPolicy;
use Intranet\Modules\Ticket\Repositories\TicketAccessRepository;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Repositories\TicketEventRepository;
use Intranet\Modules\Ticket\Repositories\TicketFileRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;
use Intranet\Modules\Ticket\Services\BusinessCalendarService;
use Intranet\Modules\Ticket\Services\DynamicFieldService;
use Intranet\Modules\Ticket\Services\TicketService;
use Intranet\Modules\Ticket\Services\TicketFileStorage;
use Intranet\Modules\Ticket\Services\TicketSlaService;
use Tests\Support\DatabaseTestCase;

final class TicketWorkflowFeatureTest extends DatabaseTestCase
{
    private string $suffix;
    private int $requester;
    private int $agent;
    private int $manager;
    private int $outsider;
    private int $systemAdmin;
    private int $company;
    private int $itOrg;
    private int $queue;
    private int $category;
    private int $subcategory;
    private int $normalPriority;
    private int $slaPolicy;

    protected function setUp(): void
    {
        parent::setUp();$this->suffix=bin2hex(random_bytes(5));
        $this->requester=$this->user('requester');$this->agent=$this->user('agent');$this->manager=$this->user('manager');$this->outsider=$this->user('outsider');$this->systemAdmin=$this->user('sysadmin');
        $this->assign($this->requester,'ticket_requester');$this->assign($this->agent,'ticket_agent');$this->assign($this->manager,'ticket_manager');$this->assign($this->outsider,'ticket_requester');
        $this->ensureSystemAdminRole();$this->assign($this->systemAdmin,'system_admin');
        $this->company=$this->org('company',null,'company','CMP');$this->itOrg=$this->org('it',$this->company,'department','IT');
        $pdo=self::$connection->pdo();$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,?)')->execute([$this->company,$this->company,0]);$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,?)')->execute([$this->itOrg,$this->itOrg,0]);$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,?)')->execute([$this->company,$this->itOrg,1]);
        $pdo->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)')->execute([$this->requester,$this->company]);$pdo->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)')->execute([$this->outsider,$this->company]);
        $workflow=(int)$pdo->query("SELECT id FROM ticket_workflows WHERE code='default'")->fetchColumn();
        $q=$pdo->prepare('INSERT INTO ticket_categories(owner_organizational_unit_id,code,name_hu,name_en,sort_order,default_workflow_id,is_active) VALUES (?,?,?,?,10,?,1)');$q->execute([$this->itOrg,'it_'.$this->suffix,'IT segítség','IT support',$workflow]);$this->category=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO ticket_subcategories(category_id,code,name_hu,name_en,is_active) VALUES (?,?,?,?,1)');$q->execute([$this->category,'hardware_'.$this->suffix,'Hardver','Hardware']);$this->subcategory=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO ticket_queues(organizational_unit_id,code,name_hu,name_en,is_restricted_capable,is_active) VALUES (?,?,?,?,1,1)');$q->execute([$this->itOrg,'it_queue_'.$this->suffix,'IT Support','IT Support']);$this->queue=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ticket_queue_agents(queue_id,user_id,can_view_restricted,is_manager) VALUES (?,?,0,0)')->execute([$this->queue,$this->agent]);$pdo->prepare('INSERT INTO ticket_queue_agents(queue_id,user_id,can_view_restricted,is_manager) VALUES (?,?,1,1)')->execute([$this->queue,$this->manager]);
        $this->normalPriority=(int)$pdo->query("SELECT id FROM ticket_priorities WHERE code='normal'")->fetchColumn();
        $calendar=(int)$pdo->query('SELECT id FROM business_calendars WHERE is_default=1 ORDER BY id LIMIT 1')->fetchColumn();$order=random_int(10000,999999);
        $q=$pdo->prepare('INSERT INTO ticket_sla_policies(name,destination_organizational_unit_id,category_id,business_calendar_id,priority_order,warning_percent,is_active) VALUES (?,?,?,?,?,80,1)');$q->execute(['SLA '.$this->suffix,$this->itOrg,$this->category,$calendar,$order]);$this->slaPolicy=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO ticket_sla_targets(policy_id,priority_id,response_minutes,resolution_minutes) VALUES (?,?,60,480)')->execute([$this->slaPolicy,$this->normalPriority]);
        $q=$pdo->prepare('INSERT INTO ticket_routing_rules(name,priority_order,source_organizational_unit_id,category_id,subcategory_id,destination_organizational_unit_id,queue_id,default_priority_id,sla_policy_id,is_active) VALUES (?,?,?,?,?,?,?,?,?,1)');$q->execute(['Route '.$this->suffix,$order,$this->company,$this->category,$this->subcategory,$this->itOrg,$this->queue,$this->normalPriority,$this->slaPolicy]);
        $q=$pdo->prepare('INSERT INTO ticket_form_templates(category_id,subcategory_id,version,name,is_active,published_at,created_by) VALUES (?,?,1,?,1,UTC_TIMESTAMP(6),?)');$q->execute([$this->category,$this->subcategory,'Hardware form',$this->manager]);$template=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO ticket_form_fields(template_id,field_key,field_type,label_hu,label_en,is_required,sort_order,validation_rules) VALUES (?,'asset_tag','text','Eszközazonosító','Asset tag',1,10,'{\"min\":3,\"max\":30}')")->execute([$template]);
    }

    public function testCreationUsesRoutingPublicIdDynamicFieldsAndSlaSnapshot(): void
    {
        $id=$this->service($this->requester)->create($this->input());$ticket=(new TicketRepository(self::$connection))->find($id);self::assertNotNull($ticket);self::assertMatchesRegularExpression('/^IT-[A-Z0-9]+-'.gmdate('Y').'-\\d{6}$/',$ticket->publicId);self::assertSame($this->queue,$ticket->queueId);self::assertSame($this->itOrg,$ticket->destinationOrganizationalUnitId);self::assertSame('open',$ticket->statusCode);self::assertSame(1,$this->countRows('ticket_field_values','ticket_id='.$id));
        $sla=(new TicketRepository(self::$connection))->sla($id);self::assertSame(60,(int)$sla['response_target_minutes']);self::assertSame(480,(int)$sla['resolution_target_minutes']);
        self::$connection->pdo()->exec('UPDATE ticket_sla_targets SET response_minutes=15,resolution_minutes=30 WHERE policy_id='.$this->slaPolicy.' AND priority_id='.$this->normalPriority);$snapshot=(new TicketRepository(self::$connection))->sla($id);self::assertSame(60,(int)$snapshot['response_target_minutes']);self::assertSame(480,(int)$snapshot['resolution_target_minutes']);
        self::assertSame(1,$this->countRows('audit_logs',"event_type='ticket.created' AND entity_id='{$id}'"));self::assertSame(1,$this->countRows('outbox_events',"event_type='ticket.created' AND aggregate_id='{$id}'"));
    }

    public function testDynamicRequiredFieldAndUnauthorizedCreationAreRejected(): void
    {
        try{$this->service($this->requester)->create($this->input(fields:[]));self::fail('Required dynamic field was accepted.');}catch(TicketValidationException $e){self::assertArrayHasKey('fields.asset_tag',$e->errors);}
        $this->expectException(TicketAccessDenied::class);$this->service($this->agent)->create($this->input());
    }

    public function testManipulatedCategorySubcategoryPairIsRejectedServerSide(): void
    {
        $pdo=self::$connection->pdo();$workflow=(int)$pdo->query("SELECT id FROM ticket_workflows WHERE code='default'")->fetchColumn();
        $pdo->prepare('INSERT INTO ticket_categories(owner_organizational_unit_id,code,name_hu,name_en,default_workflow_id,is_active) VALUES (?,?,?,?,?,1)')->execute([$this->itOrg,'foreign_'.$this->suffix,'Másik kategória','Other category',$workflow]);$foreignCategory=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ticket_subcategories(category_id,code,name_hu,name_en,is_active) VALUES (?,?,?,?,1)')->execute([$foreignCategory,'foreign_sub_'.$this->suffix,'Idegen alkategória','Foreign subcategory']);$foreignSubcategory=(int)$pdo->lastInsertId();
        $input=new TicketInput('Manipulált kérés','A kategória és alkategória párosítása szándékosan hibás.',$this->requester,$this->company,$this->itOrg,$this->category,$foreignSubcategory,null,'normal',[]);

        try{$this->service($this->requester)->create($input);self::fail('Manipulated category/subcategory pair was accepted.');}catch(TicketValidationException $e){self::assertSame('A kiválasztott alkategória nem tartozik a megadott kategóriához.',$e->errors['subcategory_id'][0]??null);}
    }

    public function testNormalRestrictedAndSystemAdminVisibilityBoundaries(): void
    {
        $normal=$this->service($this->requester)->create($this->input());$restricted=$this->service($this->requester)->create($this->input(visibility:'restricted'));
        self::assertTrue($this->policy($this->requester)->canView((new TicketRepository(self::$connection))->find($restricted)));
        self::assertTrue($this->policy($this->agent)->canView((new TicketRepository(self::$connection))->find($normal)));
        self::assertFalse($this->policy($this->agent)->canView((new TicketRepository(self::$connection))->find($restricted)));
        self::assertTrue($this->policy($this->manager)->canView((new TicketRepository(self::$connection))->find($restricted)));
        self::assertFalse($this->policy($this->outsider)->canView((new TicketRepository(self::$connection))->find($normal)));
        self::assertFalse($this->policy($this->systemAdmin)->canView((new TicketRepository(self::$connection))->find($normal)));
        $repository=new TicketRepository(self::$connection);self::assertCount(0,$repository->listForUser($this->systemAdmin,'recent',[]));self::assertSame(2,$repository->reportSummary($this->manager)['total']);self::assertSame(0,$repository->reportSummary($this->systemAdmin)['total']);
    }

    public function testAssignmentCommentsInternalNotesAndIdorControls(): void
    {
        $id=$this->service($this->requester)->create($this->input());$this->service($this->agent)->assign($id,$this->agent);$ticket=(new TicketRepository(self::$connection))->find($id);self::assertSame($this->agent,$ticket->assigneeUserId);self::assertSame('assigned',$ticket->statusCode);
        $this->service($this->requester)->comment($id,'Kérem mielőbb javítani.',false);$this->service($this->agent)->comment($id,'Belső diagnosztika.',true);
        $repository=new TicketRepository(self::$connection);self::assertCount(4,$repository->timeline($id,true));self::assertCount(3,$repository->timeline($id,false));
        try{$this->service($this->requester)->comment($id,'Titkosnak jelölt.',true);self::fail('Requester added internal note.');}catch(TicketAccessDenied){self::assertTrue(true);}
        try{$this->service($this->outsider)->assign($id,$this->agent);self::fail('Outsider assigned ticket.');}catch(TicketAccessDenied){self::assertTrue(true);}
    }

    public function testWorkflowWaitingPauseResolveReopenCancelRelationsAndWatchers(): void
    {
        $repo=new TicketRepository(self::$connection);$id=$this->service($this->requester)->create($this->input());$this->service($this->agent)->assign($id,$this->agent);
        $inProgress=$this->statusId('in_progress');$waiting=$this->statusId('waiting');$resolved=$this->statusId('resolved');$reason=(int)self::$connection->pdo()->query("SELECT id FROM ticket_waiting_reasons WHERE code='requester_response'")->fetchColumn();
        $this->service($this->agent)->transition($id,$inProgress,null,null);
        $statusHistory=self::$connection->pdo()->query("SELECT actor_user_id,old_value,new_value,occurred_at FROM ticket_history WHERE ticket_id={$id} AND event_type='status_changed' ORDER BY id DESC LIMIT 1")->fetch();
        $oldStatus=json_decode((string)$statusHistory['old_value'],true);$newStatus=json_decode((string)$statusHistory['new_value'],true);
        self::assertSame($this->agent,(int)$statusHistory['actor_user_id']);self::assertSame('assigned',$oldStatus['code']);self::assertNotEmpty($oldStatus['name']);self::assertSame('in_progress',$newStatus['code']);self::assertNotEmpty($newStatus['name']);self::assertNotEmpty($statusHistory['occurred_at']);
        $this->service($this->agent)->transition($id,$waiting,$reason,'Válaszra várunk.');$sla=$repo->sla($id);self::assertNotNull($sla['response_paused_at']);self::assertNotNull($sla['resolution_paused_at']);
        $this->service($this->agent)->transition($id,$inProgress,null,null);$sla=$repo->sla($id);self::assertNull($sla['response_paused_at']);self::assertNull($sla['resolution_paused_at']);
        $this->service($this->agent)->transition($id,$resolved,null,'Megoldva.');self::assertSame('resolved',$repo->find($id)->statusCode);$this->service($this->requester)->transition($id,$inProgress,null,'Még nem jó.');self::assertSame('in_progress',$repo->find($id)->statusCode);
        $target=$this->service($this->requester)->create($this->input(title:'Második teszt ticket'));$this->service($this->agent)->addRelation($id,$target,'blocks');$this->service($this->agent)->addWatcher($id,$this->manager,true);$this->service($this->requester)->addWatcher($id,$this->outsider);self::assertCount(1,$repo->relations($id));self::assertCount(2,$repo->watchers($id));
        self::assertTrue($this->policy($this->outsider)->canView($repo->find($id)));try{$this->service($this->outsider)->comment($id,'Watcher nem szerkeszthet.',false);self::fail('Watcher received comment permission.');}catch(TicketAccessDenied){self::assertTrue(true);}try{$this->service($this->agent)->addWatcher($id,$this->manager,true);self::fail('Duplicate watcher accepted.');}catch(TicketValidationException){self::assertTrue(true);}self::assertNotEmpty($repo->assignmentHistory($id));self::assertSame(1,$this->countRows('audit_logs',"event_type='ticket.watcher_added_outside_scope' AND entity_id='{$id}'"));
        $restricted=$this->service($this->requester)->create($this->input(title:'Érzékeny watcher ticket',visibility:'restricted'));try{$this->service($this->manager)->addWatcher($restricted,$this->systemAdmin,true);self::fail('Restricted ticket was shared outside scope.');}catch(TicketAccessDenied){self::assertTrue(true);}
        $cancel=$this->service($this->requester)->create($this->input(title:'Visszavonható ticket'));$this->service($this->requester)->cancel($cancel,'Már nincs rá szükség.');self::assertSame('cancelled',$repo->find($cancel)->statusCode);self::assertSame(1,$this->countRows('outbox_events',"event_type='ticket.cancelled' AND aggregate_id='{$cancel}'"));
    }

    public function testBusinessCalendarSkipsWeekendAndHoliday(): void
    {
        $calendar=(int)self::$connection->pdo()->query('SELECT id FROM business_calendars WHERE is_default=1 ORDER BY id LIMIT 1')->fetchColumn();self::$connection->pdo()->prepare("INSERT INTO business_calendar_holidays(calendar_id,holiday_date,name,is_working_day) VALUES (?,'2026-01-05','Teszt ünnep',0) ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$calendar]);
        $due=(new BusinessCalendarService(self::$connection))->addMinutes($calendar,'2026-01-02 14:00:00',120);self::assertSame('2026-01-06 08:00:00',$due);
    }

    public function testSlaMonitorEmitsWarningAndBreachOutboxEventsOnce(): void
    {
        $id=$this->service($this->requester)->create($this->input());self::$connection->pdo()->exec("UPDATE ticket_sla_instances SET response_due_at=UTC_TIMESTAMP(6)-INTERVAL 1 MINUTE,resolution_due_at=UTC_TIMESTAMP(6)-INTERVAL 1 MINUTE WHERE ticket_id={$id}");$events=new TicketEventRepository(self::$connection);$monitor=new TicketSlaService(self::$connection,new BusinessCalendarService(self::$connection),$events);self::assertSame(2,$monitor->monitor());self::assertSame(0,$monitor->monitor());self::assertSame(1,$this->countRows('outbox_events',"aggregate_id='{$id}' AND event_type='ticket.sla_response_breached'"));self::assertSame(1,$this->countRows('outbox_events',"aggregate_id='{$id}' AND event_type='ticket.sla_resolution_breached'"));
    }

    public function testAttachmentDownloadUsesTicketPolicyAndHidesIdorAsNotFound(): void
    {
        $ticketId=$this->service($this->requester)->create($this->input());$pdo=self::$connection->pdo();$pdo->prepare("INSERT INTO stored_files(storage_path,random_name,original_name,mime_type,extension,size_bytes,sha256,uploaded_by,scan_status) VALUES (:path,:random,'secret.txt','text/plain','txt',5,REPEAT('a',64),:user,'not_configured')")->execute(['path'=>'tickets/test/'.$this->suffix,'random'=>'missing-'.$this->suffix.'.txt','user'=>$this->requester]);$fileId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO ticket_files(ticket_id,file_id) VALUES (?,?)')->execute([$ticketId,$fileId]);$auth=$this->auth($this->outsider);$policy=new TicketPolicy($auth,new Authorizer($auth,new PermissionGrantRepository(self::$connection)),new TicketAccessRepository(self::$connection));$files=new TicketFileRepository(self::$connection);$controller=new TicketFileController($files,new TicketRepository(self::$connection),$policy,new TicketFileStorage(dirname(__DIR__,2).'/storage/private/uploads',1024,'testing',$files));$request=(new Request('GET','/ticket-files/'.$fileId))->withAttribute('route_vars',['id'=>(string)$fileId]);self::assertSame(404,$controller->download($request)->status());
    }

    private function service(int $user): TicketService
    {
        $auth=$this->auth($user);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$config=new TicketConfigRepository(self::$connection);$events=new TicketEventRepository(self::$connection);$sla=new TicketSlaService(self::$connection,new BusinessCalendarService(self::$connection),$events);return new TicketService(self::$connection,new TicketRepository(self::$connection),$config,new DynamicFieldService(self::$connection,$config,$authorizer),$sla,new TicketPolicy($auth,$authorizer,new TicketAccessRepository(self::$connection)),$events,new AuditLogger(self::$connection),$auth);
    }
    private function policy(int $user): TicketPolicy { $auth=$this->auth($user);return new TicketPolicy($auth,new Authorizer($auth,new PermissionGrantRepository(self::$connection)),new TicketAccessRepository(self::$connection)); }
    /** @param array<string,mixed> $fields */
    private function input(string $title='Laptop hiba javítása',string $visibility='normal',array $fields=['asset_tag'=>'LAP-123']): TicketInput { return new TicketInput($title,'A vállalati laptop nem kapcsol be, segítséget kérek.',$this->requester,$this->company,$this->itOrg,$this->category,$this->subcategory,null,$visibility,$fields); }
    private function auth(int $id): AuthContext { $q=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);$u=$q->fetch();$a=new AuthContext();$a->setUser(new UserIdentity($id,$u['username'],$u['display_name'],$u['email'],$u['locale']));return$a; }
    private function user(string $prefix): int { $name=$prefix.'-'.$this->suffix;$q=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES (?,?,?,'hu','active')");$q->execute([$name,$name.'@example.test',ucfirst($prefix)]);return(int)self::$connection->pdo()->lastInsertId(); }
    private function org(string $prefix,?int $parent,string $type,string $ticketPrefix): int { $q=self::$connection->pdo()->prepare('INSERT INTO organizational_units(parent_id,code,name,type,ticket_prefix) VALUES (?,?,?,?,?)');$q->execute([$parent,$prefix.'_'.$this->suffix,ucfirst($prefix),$type,$ticketPrefix.'-'.strtoupper(substr($this->suffix,0,7))]);return(int)self::$connection->pdo()->lastInsertId(); }
    private function assign(int $user,string $role): void { $q=self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type) SELECT ?,id,'global' FROM roles WHERE code=?");$q->execute([$user,$role]); }
    private function ensureSystemAdminRole(): void { $p=self::$connection->pdo();$p->exec("INSERT INTO roles(code,name,is_system) VALUES ('system_admin','System Admin',1) ON DUPLICATE KEY UPDATE name=VALUES(name)");$p->exec("INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r INNER JOIN permissions p WHERE r.code='system_admin' AND p.code IN ('ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues')"); }
    private function statusId(string $code): int { $q=self::$connection->pdo()->prepare('SELECT id FROM ticket_statuses WHERE code=?');$q->execute([$code]);return(int)$q->fetchColumn(); }
    private function countRows(string $table,string $where): int { return(int)self::$connection->pdo()->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn(); }
}
