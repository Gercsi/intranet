<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Services\NewsEngagementService;

final class NewsEngagementController
{
    public function __construct(private readonly NewsEngagementService$service,private readonly UrlGenerator$urls,private readonly ViewRenderer$views){}
    public function comment(Request$r):Response{try{$id=$this->id($r);$this->service->comment($id,(string)$r->input('comment'));return Response::redirect($this->urls->to('/news/'.$id.'#comments'));}catch(\Throwable$e){return$this->error($e);}}
    public function react(Request$r):Response{try{$id=$this->id($r);$type=(int)$r->input('reaction_type_id');$this->service->react($id,$type>0?$type:null);return Response::redirect($this->urls->to('/news/'.$id.'#reactions'));}catch(\Throwable$e){return$this->error($e);}}
    public function moderate(Request$r):Response{try{$news=$this->service->moderate((int)$r->input('comment_id'),(string)$r->input('status'));return Response::redirect($this->urls->to('/news/'.$news.'#comments'));}catch(\Throwable$e){return$this->error($e);}}
    private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}private function error(\Throwable$e):Response{return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/portal')]),in_array($e->getMessage(),['403','404'],true)?(int)$e->getMessage():422);}
}
