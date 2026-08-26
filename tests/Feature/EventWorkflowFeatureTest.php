<?php

declare(strict_types=1);

namespace Tests\Feature;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionGrantRepository;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;
use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Security\Escaper;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Event\Controllers\EventController;
use Intranet\Modules\Event\Controllers\EventFileController;
use Intranet\Modules\Event\Exceptions\EventAccessDenied;
use Intranet\Modules\Event\Exceptions\EventValidationException;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use Intranet\Modules\Event\Repositories\EventNotificationRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Event\Services\EventFileStorage;
use Intranet\Modules\Event\Services\EventMaintenanceService;
use Intranet\Modules\Event\Services\EventRegistrationService;
use Intranet\Modules\Event\Services\EventService;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Tests\Support\ArraySessionStore;
use Tests\Support\DatabaseTestCase;

final class EventWorkflowFeatureTest extends DatabaseTestCase
{
    private string $suffix;
    private int $hrManager;
    private int $hrEditor;
    private int $approver;
    private int $systemAdmin;
    private int $eligibleOne;
    private int $eligibleTwo;
    private int $viewerOnly;
    private int $outsider;
    private int $company;
    private int $hr;
    private int $it;
    private int $category;

    protected function setUp():void
    {
        parent::setUp();$this->suffix=bin2hex(random_bytes(5));
        $this->hrManager=$this->user('hr-manager');$this->hrEditor=$this->user('hr-editor');$this->approver=$this->user('approver');$this->systemAdmin=$this->user('system-admin');$this->eligibleOne=$this->user('eligible-one');$this->eligibleTwo=$this->user('eligible-two');$this->viewerOnly=$this->user('viewer-only');$this->outsider=$this->user('outsider');
        $this->company=$this->org('company',null,'company');$this->hr=$this->org('hr',$this->company,'department');$this->it=$this->org('it',$this->company,'department');
        $pdo=self::$connection->pdo();$closure=$pdo->prepare('INSERT INTO organizational_unit_closure(ancestor_id,descendant_id,depth) VALUES (?,?,?)');foreach([[$this->company,$this->company,0],[$this->hr,$this->hr,0],[$this->it,$this->it,0],[$this->company,$this->hr,1],[$this->company,$this->it,1]]as$row)$closure->execute($row);
        $member=$pdo->prepare('INSERT INTO user_organizational_units(user_id,organizational_unit_id,is_primary) VALUES (?,?,1)');foreach([[$this->hrManager,$this->hr],[$this->hrEditor,$this->hr],[$this->eligibleOne,$this->hr],[$this->eligibleTwo,$this->hr],[$this->viewerOnly,$this->hr],[$this->outsider,$this->it]]as$row)$member->execute($row);
        $this->assign($this->hrManager,'event_manager',$this->hr);$this->assign($this->hrEditor,'event_editor',$this->hr);$this->assign($this->approver,'event_administrator');$this->assign($this->systemAdmin,'system_admin');foreach([$this->eligibleOne,$this->eligibleTwo,$this->viewerOnly,$this->outsider]as$user)$this->assign($user,'intranet_user');
        $pdo->prepare("INSERT INTO event_categories(code,name_hu,name_en,sort_order,is_active) VALUES (?,'HR képzés','HR training',10,1)")->execute(['hr_'.$this->suffix]);$this->category=(int)$pdo->lastInsertId();
    }

    public function testScopedHrManagerCreatesOnlyInOwnScopeAndSystemAdminHasNoContentBypass():void
    {
        $id=$this->eventService($this->hrManager)->save($this->data());self::assertGreaterThan(0,$id);self::assertSame($this->hr,(int)(new EventRepository(self::$connection))->find($id)['owner_organizational_unit_id']);
        try{$this->eventService($this->hrManager)->save($this->data(['owner_organizational_unit_id'=>$this->it]));self::fail('Cross-scope creation succeeded.');}catch(EventAccessDenied){self::assertTrue(true);}
        try{$this->eventService($this->hrManager)->save($this->data(['visibility_user_ids'=>[$this->outsider],'eligibility_user_ids'=>[$this->eligibleOne]]));self::fail('Cross-scope targeting succeeded.');}catch(EventAccessDenied){self::assertTrue(true);}
        $this->expectException(EventAccessDenied::class);$this->eventService($this->systemAdmin)->save($this->data());
    }

    public function testSanitizationVisibilityAndEligibilityAreServerSideSeparated():void
    {
        $service=$this->eventService($this->hrManager);$id=$service->save($this->data(['description'=>'<h2 onclick="bad()">Képzés</h2><script>alert(1)</script><p><strong>Biztonságos</strong></p>']));$service->publish($id);$repository=new EventRepository(self::$connection);$stored=$repository->find($id);
        self::assertStringNotContainsString('<script',(string)$stored['description']);self::assertStringNotContainsString('onclick',(string)$stored['description']);self::assertNotNull($repository->visible($id,$this->eligibleOne));self::assertNotNull($repository->visible($id,$this->viewerOnly));self::assertNull($repository->visible($id,$this->outsider));
        $controller=$this->eventController($this->eligibleOne);self::assertSame(200,$controller->index(new Request('GET','/events'))->status());$showRequest=(new Request('GET','/events/'.$id))->withAttribute('route_vars',['id'=>(string)$id]);$show=$controller->show($showRequest);self::assertSame(200,$show->status());self::assertStringContainsString('HR workshop',$show->body());
        $occurrence=(int)$repository->occurrences($id)[0]['id'];self::assertSame('registered',$this->registrationService($this->eligibleOne)->register($occurrence));
        try{$this->registrationService($this->viewerOnly)->register($occurrence);self::fail('Ineligible viewer registered.');}catch(EventValidationException $exception){self::assertStringContainsString('Nem tartozol a jogosult célcsoportba.',implode(' ',array_merge(...array_values($exception->errors))));}
    }

    public function testApprovalRejectionDirectAndScheduledPublication():void
    {
        $editor=$this->eventService($this->hrEditor);$approver=$this->eventService($this->approver);$repository=new EventRepository(self::$connection);
        $approved=$editor->save($this->data());$editor->submit($approved);self::assertSame('pending_approval',$repository->find($approved)['status']);$approver->approve($approved);self::assertSame('published',$repository->find($approved)['status']);
        $rejected=$editor->save($this->data(['title'=>'Elutasítandó']));$editor->submit($rejected);$approver->reject($rejected,'Pontosítás szükséges');$row=$repository->find($rejected);self::assertSame('rejected',$row['status']);self::assertSame('Pontosítás szükséges',$row['rejection_reason']);
        $scheduled=$this->eventService($this->hrManager)->save($this->data(['publish_at'=>date('Y-m-d\TH:i',time()+3600)]));$this->eventService($this->hrManager)->publish($scheduled);self::assertSame('scheduled',$repository->find($scheduled)['status']);self::$connection->pdo()->exec("UPDATE events SET publish_at=UTC_TIMESTAMP(6)-INTERVAL 1 MINUTE WHERE id={$scheduled}");$result=$this->maintenance()->run();self::assertGreaterThanOrEqual(1,$result['published']);self::assertSame('published',$repository->find($scheduled)['status']);
    }

    public function testCapacityInvariantDuplicateProtectionWaitlistAndFifoPromotion():void
    {
        $manager=$this->eventService($this->hrManager);$id=$manager->save($this->data(['max_attendees'=>1,'waitlist_enabled'=>1]));$manager->publish($id);$occurrence=(int)(new EventRepository(self::$connection))->occurrences($id)[0]['id'];
        self::assertSame('registered',$this->registrationService($this->eligibleOne)->register($occurrence));self::assertSame('waitlisted',$this->registrationService($this->eligibleTwo)->register($occurrence));
        try{$this->registrationService($this->eligibleOne)->register($occurrence);self::fail('Duplicate active registration succeeded.');}catch(EventValidationException){self::assertTrue(true);}
        self::assertSame(1,$this->countRows("event_registrations","occurrence_id={$occurrence} AND status='registered'"));self::assertSame(1,$this->countRows("event_registrations","occurrence_id={$occurrence} AND status='waitlisted'"));
        $this->registrationService($this->eligibleOne)->cancel($occurrence);$promoted=(new EventRepository(self::$connection))->registration($occurrence,$this->eligibleTwo);self::assertSame('registered',$promoted['status']);self::assertNotNull($promoted['promoted_at']);self::assertSame(1,$this->countRows('outbox_events',"event_type='event.waitlist_promoted' AND aggregate_id='{$id}'"));
    }

    public function testAdminRegistrationAttendanceCancellationNotificationAndReport():void
    {
        $manager=$this->eventService($this->hrManager);$id=$manager->save($this->data(['max_attendees'=>1]));$manager->publish($id);$repository=new EventRepository(self::$connection);$occurrence=(int)$repository->occurrences($id)[0]['id'];
        self::assertSame('registered',$this->registrationService($this->hrManager)->register($occurrence,$this->eligibleOne,true));
        self::assertSame('waitlisted',$this->registrationService($this->hrManager)->register($occurrence,$this->eligibleTwo,true));
        self::$connection->pdo()->exec("UPDATE event_occurrences SET starts_at=UTC_TIMESTAMP(6)-INTERVAL 2 HOUR,ends_at=UTC_TIMESTAMP(6)-INTERVAL 1 HOUR WHERE id={$occurrence}");$registration=(int)$repository->registration($occurrence,$this->eligibleOne)['id'];$this->registrationService($this->hrManager)->attendance($id,[$registration],'attended');self::assertSame('attended',$repository->registration($occurrence,$this->eligibleOne)['attendance_status']);self::assertSame(1,$repository->report($id)['attended']);
        $manager->cancel($id,'Szervezési ok');self::assertSame('cancelled',$repository->find($id)['status']);self::assertSame(1,$this->countRows('outbox_events',"event_type='event.cancelled' AND aggregate_id='{$id}'"));self::assertGreaterThanOrEqual(1,$this->countRows('notification_recipients','user_id='.$this->eligibleOne));self::assertGreaterThanOrEqual(1,$this->countRows('notification_recipients','user_id='.$this->eligibleTwo));$payload=(string)self::$connection->pdo()->query("SELECT translation_parameters FROM notifications WHERE source_type='event' AND source_id='{$id}' AND type='event.cancelled' ORDER BY id DESC LIMIT 1")->fetchColumn();self::assertStringContainsString('HR workshop',$payload);self::assertStringContainsString('Szervezési ok',$payload);self::assertStringContainsString('original_starts_at',$payload);
    }

    public function testRecurringOccurrencesCanBeIndividuallyChangedAndCancelled():void
    {
        $service=$this->eventService($this->hrManager);$until=date('Y-m-d',strtotime('+20 days'));$id=$service->save($this->data(['recurrence_type'=>'weekly','recurrence_until'=>$until]));$occurrences=(new EventRepository(self::$connection))->occurrences($id);self::assertGreaterThanOrEqual(3,count($occurrences));
        $second=(int)$occurrences[1]['id'];$service->occurrenceUpdate($second,['starts_at'=>date('Y-m-d\TH:i',strtotime('+8 days 10:00')),'ends_at'=>date('Y-m-d\TH:i',strtotime('+8 days 12:00')),'location'=>'Másik terem']);self::assertSame('Másik terem',(new EventRepository(self::$connection))->occurrence($second)['location_override']);
        $third=(int)$occurrences[2]['id'];$service->occurrenceCancel($third,'Oktató nem ér rá');self::assertSame('cancelled',(new EventRepository(self::$connection))->occurrence($third)['status']);
    }

    public function testRecurringRegistrationIsOccurrenceScopedAndInheritsCapacity():void
    {
        $service=$this->eventService($this->hrManager);$until=date('Y-m-d',strtotime('+20 days'));
        $id=$service->save($this->data(['recurrence_type'=>'weekly','recurrence_until'=>$until,'max_attendees'=>1,'waitlist_enabled'=>1]));$service->publish($id);
        $repository=new EventRepository(self::$connection);$occurrences=$repository->occurrences($id);self::assertGreaterThanOrEqual(2,count($occurrences));
        $first=(int)$occurrences[0]['id'];$second=(int)$occurrences[1]['id'];
        self::assertSame('registered',$this->registrationService($this->eligibleOne)->register($first));
        self::assertSame('registered',$this->registrationService($this->eligibleOne)->register($second));
        self::assertSame('waitlisted',$this->registrationService($this->eligibleTwo)->register($first));
        try{$this->registrationService($this->eligibleOne)->register($first);self::fail('Duplicate occurrence registration succeeded.');}catch(EventValidationException $exception){self::assertStringContainsString('már jelentkeztél',implode(' ',array_merge(...array_values($exception->errors))));}
        self::assertSame(2,$this->countRows('event_registrations','user_id='.$this->eligibleOne.' AND event_id='.$id." AND status='registered'"));
    }

    public function testNonRecurringEventIgnoresHiddenRecurrenceEndDate():void
    {
        $id=$this->eventService($this->hrManager)->save($this->data(['recurrence_type'=>'none','recurrence_until'=>'2200-01-01']));
        self::assertNull((new EventRepository(self::$connection))->find($id)['recurrence_until']);
    }

    public function testReminderWorkerIsIdempotentAndIcsExportWorks():void
    {
        $service=$this->eventService($this->hrManager);$id=$service->save($this->data(['reminder_1h'=>1]));$service->publish($id);$repository=new EventRepository(self::$connection);$occurrence=(int)$repository->occurrences($id)[0]['id'];$this->registrationService($this->eligibleOne)->register($occurrence);
        self::$connection->pdo()->exec("UPDATE event_occurrences SET starts_at=UTC_TIMESTAMP(6)+INTERVAL 60 MINUTE,ends_at=UTC_TIMESTAMP(6)+INTERVAL 120 MINUTE WHERE id={$occurrence}");$first=$this->maintenance()->run();$second=$this->maintenance()->run();self::assertSame(1,$first['reminders']);self::assertSame(0,$second['reminders']);
        $controller=$this->eventController($this->eligibleOne);$request=(new Request('GET','/events/occurrences/'.$occurrence.'/ics'))->withAttribute('route_vars',['id'=>(string)$occurrence]);$response=$controller->ics($request);self::assertSame(200,$response->status());self::assertStringContainsString('BEGIN:VCALENDAR',$response->body());self::assertStringContainsString('UID:event-occurrence-'.$occurrence,$response->body());self::assertStringContainsString('DTSTART:',$response->body());
    }

    public function testPrivateAttachmentIdorIsHiddenAndDashboardQueryReturnsOnlyTargets():void
    {
        $service=$this->eventService($this->hrManager);$id=$service->save($this->data());$service->publish($id);$pdo=self::$connection->pdo();$pdo->prepare("INSERT INTO stored_files(storage_path,random_name,original_name,mime_type,extension,size_bytes,sha256,uploaded_by,scan_status) VALUES (?,?,'private.txt','text/plain','txt',1,REPEAT('a',64),?,'not_configured')")->execute(['events/test/'.$this->suffix,'missing-'.$this->suffix.'.txt',$this->hrManager]);$file=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO event_files(event_id,file_id,purpose) VALUES (?,?,'attachment')")->execute([$id,$file]);
        $auth=$this->auth($this->outsider);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$files=new EventFileRepository(self::$connection);$controller=new EventFileController($files,new EventRepository(self::$connection),new EventPolicy(self::$connection,$auth,$authorizer),new EventFileStorage(dirname(__DIR__,2).'/storage/private/uploads',1024,'testing',$files),$auth);$request=(new Request('GET','/event-files/'.$file))->withAttribute('route_vars',['id'=>(string)$file]);self::assertSame(404,$controller->download($request)->status());
        $repository=new EventRepository(self::$connection);self::assertNotEmpty($repository->listVisible($this->eligibleOne));self::assertSame([],array_values(array_filter($repository->listVisible($this->outsider),fn(array $row):bool=>(int)$row['event_id']===$id)));
    }

    /** @param array<string,mixed> $override @return array<string,mixed> */
    private function data(array $override=[]):array{return $override+['owner_organizational_unit_id'=>$this->hr,'category_id'=>$this->category,'title'=>'HR workshop '.$this->suffix,'summary'=>'Gyakorlati belső workshop.','description'=>'<p>Biztonságos eseményleírás.</p>','language'=>'hu','location'=>'HR tárgyaló','starts_at'=>date('Y-m-d\TH:i',strtotime('+2 days 10:00')),'ends_at'=>date('Y-m-d\TH:i',strtotime('+2 days 12:00')),'registration_enabled'=>1,'registration_open_at'=>date('Y-m-d\TH:i',strtotime('-1 day')),'registration_deadline'=>date('Y-m-d\TH:i',strtotime('+1 day')),'max_attendees'=>10,'waitlist_enabled'=>1,'visibility_user_ids'=>[$this->eligibleOne,$this->eligibleTwo,$this->viewerOnly],'eligibility_user_ids'=>[$this->eligibleOne,$this->eligibleTwo],'recurrence_type'=>'none'];}
    private function eventService(int $user):EventService{$auth=$this->auth($user);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$repository=new EventRepository(self::$connection);$audience=new EventAudienceRepository(self::$connection);return new EventService(self::$connection,$repository,$audience,new EventNotificationRepository(self::$connection),new EventPolicy(self::$connection,$auth,$authorizer),new NewsContentSanitizer(dirname(__DIR__,2).'/storage/cache/htmlpurifier-event-tests'),new AuditLogger(self::$connection),$auth,$authorizer);}
    private function registrationService(int $user):EventRegistrationService{$auth=$this->auth($user);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));return new EventRegistrationService(self::$connection,new EventRepository(self::$connection),new EventAudienceRepository(self::$connection),new EventNotificationRepository(self::$connection),new EventPolicy(self::$connection,$auth,$authorizer),new AuditLogger(self::$connection),$auth);}
    private function maintenance():EventMaintenanceService{return new EventMaintenanceService(self::$connection,new EventAudienceRepository(self::$connection),new EventNotificationRepository(self::$connection),new AuditLogger(self::$connection));}
    private function eventController(int $user):EventController{$auth=$this->auth($user);$authorizer=new Authorizer($auth,new PermissionGrantRepository(self::$connection));$session=new ArraySessionStore();$views=new ViewRenderer(dirname(__DIR__,2).'/resources/views',new Escaper(),new Translator(dirname(__DIR__,2).'/resources/lang',$session),new UrlGenerator(''),new CsrfTokenManager($session),$auth,$authorizer);return new EventController(new EventRepository(self::$connection),new EventAudienceRepository(self::$connection),new EventFileRepository(self::$connection),$this->registrationService($user),new NewsContentSanitizer(dirname(__DIR__,2).'/storage/cache/htmlpurifier-event-tests'),$authorizer,$auth,$views,new UrlGenerator(''));}
    private function auth(int $id):AuthContext{$query=self::$connection->pdo()->prepare('SELECT * FROM users WHERE id=?');$query->execute([$id]);$user=$query->fetch();$auth=new AuthContext();$auth->setUser(new UserIdentity($id,$user['username'],$user['display_name'],$user['email'],$user['locale']));return$auth;}
    private function user(string $prefix):int{$name=$prefix.'-'.$this->suffix;$query=self::$connection->pdo()->prepare("INSERT INTO users(username,email,display_name,locale,status) VALUES (?,?,?,'hu','active')");$query->execute([$name,$name.'@example.test',ucfirst($prefix)]);return(int)self::$connection->pdo()->lastInsertId();}
    private function org(string $prefix,?int $parent,string $type):int{$query=self::$connection->pdo()->prepare('INSERT INTO organizational_units(parent_id,code,name,type) VALUES (?,?,?,?)');$query->execute([$parent,$prefix.'_'.$this->suffix,ucfirst($prefix),$type]);return(int)self::$connection->pdo()->lastInsertId();}
    private function assign(int $user,string $role,?int $org=null):void{$query=self::$connection->pdo()->prepare("INSERT INTO user_role_assignments(user_id,role_id,scope_type,scope_organizational_unit_id) SELECT ?,id,?,? FROM roles WHERE code=?");$query->execute([$user,$org===null?'global':'organizational_unit',$org,$role]);}
    private function countRows(string $table,string $where):int{return(int)self::$connection->pdo()->query("SELECT COUNT(*) FROM {$table} WHERE {$where}")->fetchColumn();}
}
