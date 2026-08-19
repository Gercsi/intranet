<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Ticket\Exceptions\TicketAccessDenied;
use Intranet\Modules\Ticket\Exceptions\TicketValidationException;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;
use Intranet\Modules\Ticket\Services\TicketAdminService;

final class TicketAdminController
{
    public function __construct(private readonly TicketConfigRepository $config,private readonly TicketAdminService $service,private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly ViewRenderer $views,private readonly UrlGenerator $urls)
    {
    }
    public function index(Request $request): Response
    {
        if(!$this->mayAdmin()){return Response::html($this->views->render('errors/403'),403);}$tab=(string)$request->input('tab','catalog');if(!in_array($tab,['catalog','forms','workflow','routing','sla','queues','organization'],true)){$tab='catalog';}
        $data=['tab'=>$tab,'saved'=>(bool)$request->input('saved'),'categories'=>$this->config->categories(),'subcategories'=>$this->config->subcategories(),'priorities'=>$this->config->priorities(),'statuses'=>$this->config->statuses(),'waitingReasons'=>$this->config->waitingReasons(),'workflows'=>$this->config->workflows(),'transitions'=>$this->config->transitions(),'queues'=>$this->config->queues(),'queueAgents'=>$this->config->queueAgents(),'organizations'=>$this->config->organizationalUnits(),'users'=>$this->config->users(false),'templates'=>$this->config->templates(),'fields'=>$this->config->allFields(),'options'=>$this->config->allOptions(),'routingRules'=>$this->config->routingRules(),'calendars'=>$this->config->calendars(),'holidays'=>$this->config->holidays(),'slaPolicies'=>$this->config->slaPolicies(),'slaTargets'=>$this->config->slaTargets(),'permissions'=>$this->config->permissions(),'memberships'=>$this->config->memberships(),'groups'=>$this->config->groups(),'groupMembers'=>$this->config->groupMembers()];
        return Response::html($this->views->render('admin/tickets/index',$data));
    }
    public function save(Request $request): Response
    {
        $v=$request->attribute('route_vars',[]);$kind=(string)($v['kind']??'');$tab=(string)$request->input('tab','catalog');try{$this->service->save($kind,$request->all(),$this->auth->id()??throw new TicketAccessDenied());return Response::redirect($this->urls->to('/admin/tickets?tab='.rawurlencode($tab).'&saved=1'));}catch(TicketAccessDenied){return Response::html($this->views->render('errors/403'),403);}catch(TicketValidationException $e){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to('/admin/tickets?tab='.rawurlencode($tab)),'details'=>implode(' ',array_merge(...array_values($e->errors)))]),422);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to('/admin/tickets?tab='.rawurlencode($tab))]),409);}
    }
    public function remove(Request $request): Response
    {
        $v=$request->attribute('route_vars',[]);$kind=(string)($v['kind']??'');$tab=(string)$request->input('tab','catalog');try{$this->service->remove($kind,$request->all(),$this->auth->id()??throw new TicketAccessDenied());return Response::redirect($this->urls->to('/admin/tickets?tab='.rawurlencode($tab).'&saved=1'));}catch(TicketAccessDenied){return Response::html($this->views->render('errors/403'),403);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['backUrl'=>$this->urls->to('/admin/tickets?tab='.rawurlencode($tab))]),409);}
    }
    private function mayAdmin(): bool { foreach(['ticket.manage_categories','ticket.manage_workflow','ticket.manage_routing','ticket.manage_sla','ticket.manage_queues','org.manage'] as $p){if($this->authorizer->canAny($p)){return true;}}return false; }
}
