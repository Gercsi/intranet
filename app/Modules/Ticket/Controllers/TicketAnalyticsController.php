<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Ticket\Repositories\TicketAnalyticsRepository;
use Intranet\Modules\Ticket\Repositories\TicketConfigRepository;

final class TicketAnalyticsController
{
    public function __construct(private readonly TicketAnalyticsRepository $analytics,private readonly TicketConfigRepository $config,private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly ViewRenderer $views){}

    public function index(Request $request):Response
    {
        $user=$this->auth->id();$permissions=['ticket.analytics.view_own_scope','ticket.analytics.view_org','ticket.analytics.view_descendants','ticket.analytics.view_global'];
        if($user===null||!array_filter($permissions,fn(string $p):bool=>$this->authorizer->canAny($p))){return Response::html($this->views->render('errors/403'),403);}
        $global=$this->authorizer->canAny('ticket.analytics.view_global');$descendants=$global||$this->authorizer->canAny('ticket.analytics.view_descendants');$organizations=$this->analytics->accessibleOrganizations($user,$global,$descendants);$allowed=array_column($organizations,'id');
        $from=(string)$request->input('from',date('Y-m-d',strtotime('-29 days')));$to=(string)$request->input('to',date('Y-m-d'));try{$from=BusinessDate::date($from);$to=BusinessDate::date($to);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['details'=>'Érvénytelen dátum.','backUrl'=>'']),422);}if($from>$to){[$from,$to]=[$to,$from];}
        $filters=array_intersect_key($request->all(),array_flip(['organization_id','queue_id','category_id','subcategory_id','priority_id','status_id','assignee_user_id']));$category=(int)($filters['category_id']??0);$subcategory=(int)($filters['subcategory_id']??0);if($subcategory>0&&($category<1||!$this->config->subcategoryBelongsTo($subcategory,$category))){return Response::html($this->views->render('errors/operation',['details'=>'A kiválasztott alkategória nem tartozik a megadott kategóriához.','backUrl'=>'']),422);}$filters['from']=$from;$filters['to']=$to;
        $selected=(int)($filters['organization_id']??0);if($selected>0&&!in_array($selected,$allowed,true)){return Response::html($this->views->render('errors/403'),403);}
        $scope=$selected>0?$this->analytics->selectedScope($selected,$allowed,$descendants):$allowed;$data=$this->analytics->dashboard($filters,$scope,$global&&$selected===0);
        return Response::html($this->views->render('admin/tickets/analytics',$data+['filters'=>$filters,'organizations'=>$organizations,'options'=>['queues'=>$this->config->queues(true),'categories'=>$this->config->categories(true),'subcategories'=>$this->config->subcategories(null,true),'priorities'=>$this->config->priorities(true),'statuses'=>$this->config->statuses(true),'users'=>$this->config->users()],'scopeLabel'=>$selected>0?($this->organizationName($organizations,$selected).(count($scope)>1?' – összesített':' – saját adatok')):($global?'Teljes vállalat – összesített':'Engedélyezett szervezeti scope – összesített')]));
    }
    /** @param list<array{id:int,name:string,depth:int}> $organizations */private function organizationName(array $organizations,int $id):string{foreach($organizations as$o)if($o['id']===$id)return$o['name'];return'Szervezeti egység';}
}
