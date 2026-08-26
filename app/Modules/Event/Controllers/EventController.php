<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Event\Exceptions\EventAccessDenied;
use Intranet\Modules\Event\Exceptions\EventValidationException;
use Intranet\Modules\Event\Repositories\EventAudienceRepository;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Event\Services\EventRegistrationService;
use Intranet\Modules\News\Services\NewsContentSanitizer;

final class EventController
{
    public function __construct(
        private readonly EventRepository $events,
        private readonly EventAudienceRepository $audience,
        private readonly EventFileRepository $files,
        private readonly EventRegistrationService $registrations,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
        private readonly string $timezone='Europe/Budapest',
    ) {}

    public function index(Request $request):Response
    {
        if(!$this->authorizer->canAny('event.view'))return$this->forbidden();
        $filters=array_intersect_key($request->all(),array_flip(['view','category_id','language','organizer_user_id','from','to','registration_enabled']));
        try{foreach(['from','to']as$key)if(($filters[$key]??'')!=='')$filters[$key]=BusinessDate::date((string)$filters[$key]);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['details'=>'Érvénytelen dátum.','backUrl'=>$this->urls->to('/events')]),422);}
        return Response::html($this->views->render('events/index',['items'=>$this->events->listVisible($this->user(),$filters),'lookups'=>$this->events->lookups(),'filters'=>$filters,'timezone'=>$this->timezone]));
    }

    public function calendar(Request $request):Response
    {
        if(!$this->authorizer->canAny('event.view'))return$this->forbidden();
        $month=preg_match('/^(19\d{2}|20\d{2}|2100)-(0[1-9]|1[0-2])$/',(string)$request->input('month'))?(string)$request->input('month'):date('Y-m');
        $first=new \DateTimeImmutable($month.'-01');$from=$first->format('Y-m-d');$to=$first->modify('last day of this month')->format('Y-m-d');
        return Response::html($this->views->render('events/calendar',['items'=>$this->events->listVisible($this->user(),['from'=>$from,'to'=>$to]),'month'=>$month,'previous'=>$first->modify('-1 month')->format('Y-m'),'next'=>$first->modify('+1 month')->format('Y-m'),'timezone'=>$this->timezone]));
    }

    public function show(Request $request):Response
    {
        if(!$this->authorizer->canAny('event.view'))return$this->forbidden();
        $id=$this->id($request);$user=$this->user();$event=$this->events->visible($id,$user);
        if($event===null)return Response::html($this->views->render('errors/404'),404);
        $occurrences=$this->events->occurrences($id);$now=time();$eligible=$this->audience->eligible($id,$user);foreach($occurrences as&$occurrence){
            $occurrence['my_registration']=$this->events->registration((int)$occurrence['id'],$user);
            $full=$occurrence['capacity']!==null&&(int)$occurrence['registered_count']>=(int)$occurrence['capacity'];
            $occurrence['registration_available']=false;$occurrence['registration_unavailable_reason']=null;$occurrence['registration_cta']='register';
            if($occurrence['status']==='cancelled')$occurrence['registration_unavailable_reason']='Ezt az alkalmat lemondták.';
            elseif(!(bool)$occurrence['registration_enabled'])$occurrence['registration_unavailable_reason']='A jelentkezés erre az alkalomra nem engedélyezett.';
            elseif(!$eligible)$occurrence['registration_unavailable_reason']='Nem tartozol a jogosult célcsoportba.';
            elseif($occurrence['registration_open_at']!==null&&strtotime($occurrence['registration_open_at'].' UTC')>$now)$occurrence['registration_unavailable_reason']='A jelentkezési időszak még nem kezdődött el.';
            elseif($occurrence['registration_deadline']!==null&&strtotime($occurrence['registration_deadline'].' UTC')<$now)$occurrence['registration_unavailable_reason']='A jelentkezési határidő lejárt.';
            elseif($full&&!(bool)$occurrence['waitlist_enabled'])$occurrence['registration_unavailable_reason']='Az esemény betelt.';
            else{$occurrence['registration_available']=true;$occurrence['registration_cta']=$full?'waitlist':'register';}
        }unset($occurrence);
        return Response::html($this->views->render('events/show',['event'=>$event,'occurrences'=>$occurrences,'safeBody'=>$this->sanitizer->sanitize((string)$event['description']),'files'=>$this->files->forEvent($id),'eligible'=>$eligible,'registrationSaved'=>(bool)$request->input('registration_saved'),'timezone'=>$this->timezone]));
    }

    public function register(Request $request):Response{return$this->registrationAction($request,true);}
    public function cancelRegistration(Request $request):Response{return$this->registrationAction($request,false);}

    public function ics(Request $request):Response
    {
        if(!$this->authorizer->canAny('event.view'))return$this->forbidden();
        $occurrence=$this->events->occurrence($this->id($request));
        if($occurrence===null||$this->events->visible((int)$occurrence['event_id'],$this->user())===null)return Response::html('404',404);
        $escape=static fn(string $value):string=>str_replace(["\\",",",";","\r\n","\n"],["\\\\","\\,","\\;","\\n","\\n"],$value);
        $id=(int)$occurrence['id'];$ics="BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Corporate Intranet//Events//HU\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\nUID:event-occurrence-{$id}@intranet.local\r\nDTSTAMP:".gmdate('Ymd\THis\Z')."\r\nDTSTART:".gmdate('Ymd\THis\Z',strtotime($occurrence['starts_at'].' UTC'))."\r\nDTEND:".gmdate('Ymd\THis\Z',strtotime($occurrence['ends_at'].' UTC'))."\r\nSUMMARY:".$escape($occurrence['title'])."\r\nDESCRIPTION:".$escape(strip_tags($occurrence['description']))."\r\nLOCATION:".$escape((string)$occurrence['effective_location'])."\r\nORGANIZER;CN=".$escape($occurrence['organizer_name']).":MAILTO:noreply@intranet.local\r\nSTATUS:".($occurrence['status']==='cancelled'?'CANCELLED':'CONFIRMED')."\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        return new Response($ics,200,['Content-Type'=>'text/calendar; charset=UTF-8','Content-Disposition'=>'attachment; filename="event-'.$id.'.ics"','Cache-Control'=>'private, no-store']);
    }

    private function registrationAction(Request $request,bool $register):Response
    {
        $occurrence=$this->id($request);
        try{if($register)$this->registrations->register($occurrence);else$this->registrations->cancel($occurrence);$row=$this->events->occurrence($occurrence);return Response::redirect($this->urls->to('/events/'.(int)$row['event_id'].'?registration_saved=1'));}
        catch(EventAccessDenied){return$this->forbidden();}
        catch(EventValidationException $exception){$row=$this->events->occurrence($occurrence);$back=$row===null?'/events':'/events/'.(int)$row['event_id'];return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to($back),'details'=>implode(' ',array_merge(...array_values($exception->errors)))]),422);}
    }
    private function user():int{return$this->auth->id()??throw new EventAccessDenied();}
    private function id(Request $request):int{$vars=$request->attribute('route_vars',[]);return(int)($vars['id']??0);}
    private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}
}
