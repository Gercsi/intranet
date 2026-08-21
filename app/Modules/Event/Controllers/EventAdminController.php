<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Event\Exceptions\EventAccessDenied;
use Intranet\Modules\Event\Exceptions\EventValidationException;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Event\Services\EventFileStorage;
use Intranet\Modules\Event\Services\EventRegistrationService;
use Intranet\Modules\Event\Services\EventService;
use Intranet\Modules\News\Services\NewsContentSanitizer;

final class EventAdminController
{
    public function __construct(
        private readonly EventRepository $events,
        private readonly EventAudienceRepository $audience,
        private readonly EventFileRepository $files,
        private readonly EventFileStorage $fileStorage,
        private readonly EventService $service,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly EventRegistrationService $registrations,
        private readonly EventPolicy $policy,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
        private readonly string $timezone='Europe/Budapest',
    ) {}

    public function index(Request $request):Response
    {
        if(!$this->mayAdmin())return$this->forbidden();$filters=array_intersect_key($request->all(),array_flip(['query','status','category_id','owner_organizational_unit_id','organizer_user_id','manager_user_id','from','to','language','registration_enabled','full']));try{foreach(['from','to']as$key)if(($filters[$key]??'')!=='')$filters[$key]=BusinessDate::date((string)$filters[$key]);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['details'=>'Érvénytelen dátum.','backUrl'=>$this->urls->to('/admin/events')]),422);}
        $items=array_values(array_filter($this->events->adminList($filters),fn(array $event):bool=>$this->policy->canEdit($event)||$this->policy->canApprove($event)||$this->policy->canPublish($event)||$this->policy->canReport($event)));
        return Response::html($this->views->render('admin/events/index',['items'=>$items,'filters'=>$filters,'lookups'=>$this->events->lookups(),'saved'=>(bool)$request->input('saved')]));
    }
    public function create(Request $request):Response{if(!$this->authorizer->canAny('event.create'))return$this->forbidden();return$this->form(null);}
    public function edit(Request $request):Response{$event=$this->events->find($this->id($request));if($event===null||!$this->policy->canEdit($event))return$this->forbidden();return$this->form($event,(bool)$request->input('saved'));}
    public function preview(Request $request):Response{$event=$this->events->find($this->id($request));if($event===null||(!$this->policy->canEdit($event)&&!$this->policy->canApprove($event)&&!$this->policy->canPublish($event)))return$this->forbidden();return Response::html($this->views->render('admin/events/preview',['event'=>$event,'safeBody'=>$this->sanitizer->sanitize((string)$event['description']),'files'=>$this->files->forEvent((int)$event['id'])]));}
    public function save(Request $request):Response{try{$id=$this->service->save($request->all());$this->storeUploads($request,$id);return Response::redirect($this->urls->to('/admin/events/'.$id.'/edit?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events/create');}}
    public function update(Request $request):Response{try{$id=$this->id($request);$this->service->save($request->all(),$id);$this->storeUploads($request,$id);return Response::redirect($this->urls->to('/admin/events/'.$id.'/edit?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events');}}

    public function action(Request $request):Response
    {
        $vars=$request->attribute('route_vars',[]);$id=(int)($vars['id']??0);$action=(string)($vars['action']??'');
        try{match($action){'submit'=>$this->service->submit($id),'approve'=>$this->service->approve($id),'reject'=>$this->service->reject($id,(string)$request->input('reason')),'publish'=>$this->service->publish($id),'cancel'=>$this->service->cancel($id,(string)$request->input('reason')),'archive'=>$this->service->archive($id),'duplicate'=>$this->service->duplicate($id),default=>throw new EventValidationException(['action'=>['Ismeretlen művelet.']])};return Response::redirect($this->urls->to('/admin/events?saved=1'));}
        catch(\Throwable $exception){return$this->error($exception,'/admin/events');}
    }
    public function occurrence(Request $request):Response{$occurrence=(int)$request->input('occurrence_id');try{if((string)$request->input('occurrence_action')==='cancel')$this->service->occurrenceCancel($occurrence,(string)$request->input('reason'));else$this->service->occurrenceUpdate($occurrence,$request->all());return Response::redirect($this->urls->to('/admin/events/'.$this->id($request).'/edit?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events/'.$this->id($request).'/edit');}}

    public function participants(Request $request):Response{$event=$this->events->find($this->id($request));if($event===null||(!$this->policy->canManageRegistrations($event)&&!$this->policy->canAttendance($event)))return$this->forbidden();return Response::html($this->views->render('admin/events/participants',['event'=>$event,'occurrences'=>$this->events->occurrences((int)$event['id']),'participants'=>$this->events->participants((int)$event['id']),'users'=>$this->events->lookups()['users'],'saved'=>(bool)$request->input('saved')]));}
    public function registration(Request $request):Response{$event=$this->id($request);try{$occurrence=(int)$request->input('occurrence_id');$user=(int)$request->input('user_id');$action=(string)$request->input('registration_action','register');match($action){'register'=>$this->registrations->register($occurrence,$user,true),'waitlist'=>$this->registrations->register($occurrence,$user,true,true),'cancel'=>$this->registrations->cancel($occurrence,$user,true),'promote'=>$this->registrations->promote($occurrence,$user),default=>throw new EventValidationException(['action'=>['Ismeretlen művelet.']])};return Response::redirect($this->urls->to('/admin/events/'.$event.'/participants?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events/'.$event.'/participants');}}
    public function attendance(Request $request):Response{$event=$this->id($request);try{$ids=$request->input('registration_ids',[]);$this->registrations->attendance($event,is_array($ids)?$ids:[],(string)$request->input('attendance_status'));return Response::redirect($this->urls->to('/admin/events/'.$event.'/participants?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events/'.$event.'/participants');}}

    public function categories(Request $request):Response{if(!$this->authorizer->canAny('event.manage_categories'))return$this->forbidden();return Response::html($this->views->render('admin/events/categories',['categories'=>$this->events->lookups()['categories'],'saved'=>(bool)$request->input('saved')]));}
    public function categorySave(Request $request):Response{try{$this->service->category($request->all());return Response::redirect($this->urls->to('/admin/events/categories?saved=1'));}catch(\Throwable $exception){return$this->error($exception,'/admin/events/categories');}}
    public function report(Request $request):Response{$event=$this->events->find($this->id($request));if($event===null||!$this->policy->canReport($event))return$this->forbidden();return Response::html($this->views->render('admin/events/report',['event'=>$event,'summary'=>$this->events->report((int)$event['id']),'organizations'=>$this->events->organizationReport((int)$event['id']),'participants'=>$this->events->participants((int)$event['id'])]));}
    public function csv(Request $request):Response{$event=$this->events->find($this->id($request));if($event===null||!$this->policy->canReport($event))return$this->forbidden();$stream=fopen('php://temp','r+');fputcsv($stream,['Név','E-mail','Szervezeti egység','Alkalom UTC','Regisztráció','Attendance']);foreach($this->events->participants((int)$event['id'])as$row)fputcsv($stream,[$row['display_name'],$row['email'],$row['organization_name'],$row['starts_at'],$row['status'],$row['attendance_status']]);rewind($stream);$csv=stream_get_contents($stream);fclose($stream);return new Response("\xEF\xBB\xBF".$csv,200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="event-report-'.$event['public_id'].'.csv"']);}

    /** @param array<string,mixed>|null $event */
    private function form(?array $event,bool $saved=false):Response
    {
        $lookups=$this->events->lookups();$lookups['organizations']=array_values(array_filter($lookups['organizations'],fn(array $organization):bool=>$this->policy->canCreateFor((int)$organization['id'])||($event&&(int)$event['owner_organizational_unit_id']===(int)$organization['id'])));$visibility=$event?$this->audience->get((int)$event['id'],'visibility'):['organizations'=>[],'groups'=>[],'roles'=>[],'users'=>[]];$eligibility=$event?$this->audience->get((int)$event['id'],'eligibility'):['organizations'=>[],'groups'=>[],'roles'=>[],'users'=>[]];
        return Response::html($this->views->render('admin/events/form',['event'=>$event,'lookups'=>$lookups,'visibility'=>$visibility,'eligibility'=>$eligibility,'managerIds'=>$event?$this->events->managerIds((int)$event['id']):[],'files'=>$event?$this->files->forEvent((int)$event['id']):[],'occurrences'=>$event?$this->events->occurrences((int)$event['id']):[],'canSubmit'=>$event&&$this->policy->canSubmit($event),'canApprove'=>$event&&$this->policy->canApprove($event),'canPublish'=>$event&&$this->policy->canPublish($event),'canCancel'=>$event&&$this->policy->canCancel($event),'canArchive'=>$event&&$this->policy->canArchive($event),'timezone'=>$this->timezone,'saved'=>$saved]));
    }
    private function storeUploads(Request $request,int $event):void{foreach($request->uploadedFiles('featured_image')as$file)if($file->error!==UPLOAD_ERR_NO_FILE)$this->fileStorage->storeAndAttach($file,$event,$this->user(),'featured');foreach($request->uploadedFiles('attachments')as$file)if($file->error!==UPLOAD_ERR_NO_FILE)$this->fileStorage->storeAndAttach($file,$event,$this->user(),'attachment');}
    private function mayAdmin():bool{foreach(['event.create','event.edit','event.edit_own','event.approve','event.publish','event.manage_categories','event.view_reports']as$permission)if($this->authorizer->canAny($permission))return true;return false;}
    private function user():int{return$this->auth->id()??throw new EventAccessDenied();}private function id(Request $request):int{$vars=$request->attribute('route_vars',[]);return(int)($vars['id']??0);}private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}private function error(\Throwable $exception,string $back):Response{if($exception instanceof EventAccessDenied)return$this->forbidden();$details=$exception instanceof EventValidationException?implode(' ',array_merge(...array_values($exception->errors))):$exception->getMessage();return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to($back),'details'=>$details]),422);}
}
