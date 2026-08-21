<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Ticket\DTO\TicketInput;
use Intranet\Modules\Ticket\Entities\Ticket;
use Intranet\Modules\Ticket\Exceptions\TicketAccessDenied;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Policies\TicketPolicy;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Repositories\TicketFileRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;
use Intranet\Modules\Ticket\Services\TicketFileStorage;
use Intranet\Modules\Ticket\Services\TicketService;

final class TicketController
{
    public function __construct(
        private readonly TicketRepository $tickets,private readonly TicketConfigRepository $config,private readonly TicketFileRepository $files,
        private readonly TicketService $service,private readonly TicketFileStorage $storage,private readonly TicketPolicy $policy,
        private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly ViewRenderer $views,private readonly UrlGenerator $urls,
    ) {
    }

    public function index(Request $request): Response
    {
        $user=$this->userId();$view=(string)$request->input('view','requester');$allowed=['requester','created','watched','assigned','queue','unassigned','waiting','breached','critical','recent'];if(!in_array($view,$allowed,true)){$view='requester';}$filters=array_intersect_key($request->all(),array_flip(['public_id','query','status_id','priority_id','category_id','subcategory_id','requester_user_id','destination_organizational_unit_id','assignee_user_id','created_from','created_to','sla']));try{foreach(['created_from','created_to']as$key)if(($filters[$key]??'')!=='')$filters[$key]=BusinessDate::date((string)$filters[$key]);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['details'=>'Érvénytelen dátum.','backUrl'=>$this->urls->to('/tickets')]),422);}
        return Response::html($this->views->render('tickets/index',['items'=>$this->tickets->listForUser($user,$view,$filters),'view'=>$view,'filters'=>$filters,'options'=>$this->options()]));
    }

    public function create(Request $request): Response
    {
        if(!$this->authorizer->canAny('ticket.create')){return$this->forbidden();}$categoryId=(int)$request->input('category_id',0);$subcategoryId=(int)$request->input('subcategory_id',0);$template=$categoryId>0?$this->config->activeTemplate($categoryId,$subcategoryId?:null):null;if($template===null&&$categoryId>0&&$subcategoryId>0){$template=$this->config->activeTemplate($categoryId,null);}$fields=$template===null?[]:$this->config->templateFields((int)$template['id']);
        return$this->form([],[],['category_id'=>$categoryId?:'','subcategory_id'=>$subcategoryId?:''], $fields);
    }

    public function store(Request $request): Response
    {
        try{$actor=$this->userId();$fields=$request->input('fields',[]);$input=new TicketInput(trim((string)$request->input('title','')),trim((string)$request->input('description','')),$actor,(int)$request->input('requester_organizational_unit_id',0),(int)$request->input('requested_destination_organizational_unit_id',0),(int)$request->input('category_id',0),$this->nullableInt($request->input('subcategory_id')),$this->nullableInt($request->input('priority_id')),(string)$request->input('visibility','normal'),is_array($fields)?$fields:[]);$id=$this->service->create($input,$this->auditContext($request));$uploadError=false;try{$this->storeUploads($request,$id);}catch(\Throwable){$uploadError=true;}return Response::redirect($this->urls->to('/tickets/'.$id.'?created=1'.($uploadError?'&upload_error=1':'')));}
        catch(TicketValidationException $e){$category=(int)$request->input('category_id',0);$subcategory=$this->nullableInt($request->input('subcategory_id'));$template=$category>0?$this->config->activeTemplate($category,$subcategory):null;$dynamic=$template===null?[]:$this->config->templateFields((int)$template['id']);return$this->form($e->errors,$request->all(),$request->all(),$dynamic,422);}
        catch(TicketAccessDenied){return$this->forbidden();}catch(\Throwable){return$this->form(['form'=>['A ticket mentése nem sikerült.']],$request->all(),$request->all(),[],422);}
    }

    public function show(Request $request): Response
    {
        $ticket=$this->ticket($request);if($ticket===null||!$this->policy->canView($ticket)){return$this->notFound();}$includeInternal=$this->policy->canInternalNote($ticket);$transitions=array_values(array_filter($this->config->transitions($ticket->workflowId),fn(array $tr):bool=>(int)$tr['from_status_id']===$ticket->statusId&&($this->policy->isRequester($ticket)?(bool)$tr['requester_allowed']:$this->policy->canActAsAgent($ticket,(string)$tr['permission_code']))));$values=array_values(array_filter($this->tickets->fieldValues($ticket->id),fn(array $v):bool=>$v['view_permission_code']===null||$this->authorizer->canAny((string)$v['view_permission_code'])));
        return Response::html($this->views->render('tickets/show',['ticket'=>$ticket,'timeline'=>$this->tickets->timeline($ticket->id,$includeInternal),'assignmentHistory'=>$this->tickets->assignmentHistory($ticket->id),'files'=>$this->files->forTicket($ticket->id),'watchers'=>$this->tickets->watchers($ticket->id),'watcherCandidates'=>$this->tickets->watcherCandidates($ticket->id),'relations'=>$this->tickets->relations($ticket->id),'fieldValues'=>$values,'sla'=>$this->tickets->sla($ticket->id),'transitions'=>$transitions,'waitingReasons'=>$this->config->waitingReasons(true),'priorities'=>$this->config->priorities(true),'queueAgents'=>$ticket->queueId===null?[]:$this->config->queueAgents($ticket->queueId),'canInternal'=>$includeInternal,'canAssign'=>$this->policy->canAssign($ticket,$ticket->assigneeUserId!==null),'canPriority'=>$this->policy->canChangePriority($ticket),'canWatch'=>$this->policy->canManageWatchers($ticket),'canRelation'=>$this->policy->canManageRelations($ticket),'canCancel'=>$this->policy->canCancel($ticket),'created'=>(bool)$request->input('created'),'uploadError'=>(bool)$request->input('upload_error')]));
    }

    public function comment(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->comment($t->id,(string)$request->input('body',''),(string)$request->input('visibility','public')==='internal',$this->auditContext($request))); }
    public function assign(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->assign($t->id,(int)$request->input('assignee_user_id',0),$this->auditContext($request))); }
    public function priority(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->changePriority($t->id,(int)$request->input('priority_id',0),$this->auditContext($request))); }
    public function transition(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->transition($t->id,(int)$request->input('to_status_id',0),$this->nullableInt($request->input('waiting_reason_id')),(string)$request->input('comment',''),$this->auditContext($request))); }
    public function cancel(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->cancel($t->id,(string)$request->input('reason',''),$this->auditContext($request))); }
    public function watch(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->addWatcher($t->id,(int)$request->input('user_id',$this->userId()),(bool)$request->input('outside_scope_confirmed',false),$this->auditContext($request))); }
    public function unwatch(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->removeWatcher($t->id,(int)$request->input('user_id',$this->userId()))); }
    public function relation(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->addRelation($t->id,(int)$request->input('target_ticket_id',0),(string)$request->input('relation_type','related_to'))); }
    public function deleteRelation(Request $request): Response { return$this->action($request,fn(Ticket $t)=>$this->service->removeRelation($t->id,(int)$request->input('relation_id',0))); }
    public function attachment(Request $request): Response { return$this->action($request,function(Ticket $t)use($request):void{if(!$this->policy->canComment($t)&&!$this->policy->canInternalNote($t)){throw new TicketAccessDenied('attachment denied');}$this->storeUploads($request,$t->id);}); }

    private function action(Request $request,callable $action): Response
    {
        $ticket=$this->ticket($request);if($ticket===null){return$this->notFound();}try{$action($ticket);return Response::redirect($this->urls->to('/tickets/'.$ticket->id.'?saved=1'));}catch(TicketAccessDenied){return$this->notFound();}catch(TicketValidationException $e){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to('/tickets/'.$ticket->id),'details'=>implode(' ',array_merge(...array_values($e->errors)))]),422);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to('/tickets/'.$ticket->id)]),409);}
    }

    /** @param array<string,list<string>> $errors @param array<string,mixed> $values @param array<string,mixed> $selection @param list<array<string,mixed>> $fields */
    private function form(array $errors,array $values,array $selection,array $fields,int $status=200): Response { return Response::html($this->views->render('tickets/create',['errors'=>$errors,'values'=>$values,'selection'=>$selection,'fields'=>$fields,'options'=>$this->options(),'organizations'=>$this->config->userOrganizations($this->userId())]),$status); }
    /** @return array<string,mixed> */
    private function options(): array { return['categories'=>$this->config->categories(true),'subcategories'=>$this->config->subcategories(null,true),'priorities'=>$this->config->priorities(true),'statuses'=>$this->config->statuses(true),'organizations'=>$this->config->organizationalUnits(true),'users'=>$this->config->users()]; }
    private function storeUploads(Request $request,int $ticketId): void { foreach($request->uploadedFiles('attachments') as $file){if($file->error!==UPLOAD_ERR_NO_FILE){$this->storage->storeAndAttach($file,$ticketId,$this->userId());}} }
    private function ticket(Request $request): ?Ticket { $v=$request->attribute('route_vars',[]);return$this->tickets->find((int)($v['id']??0)); }
    private function userId(): int { return$this->auth->id()??throw new TicketAccessDenied('Authentication required.'); }
    private function nullableInt(mixed $value): ?int { $id=(int)$value;return$id>0?$id:null; }
    /** @return array<string,mixed> */
    private function auditContext(Request $r): array { return['request_id'=>$r->attribute('request_id'),'ip'=>$r->ipAddress()]; }
    private function forbidden(): Response { return Response::html($this->views->render('errors/403'),403); }
    private function notFound(): Response { return Response::html($this->views->render('errors/404'),404); }
}
