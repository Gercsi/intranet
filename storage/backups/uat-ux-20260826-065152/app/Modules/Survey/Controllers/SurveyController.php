<?php

declare(strict_types=1);

namespace Intranet\Modules\Survey\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use Intranet\Modules\Survey\Services\SurveyService;

final class SurveyController
{
    public function __construct(private readonly SurveyRepository$surveys,private readonly SurveyService$service,private readonly AuthContext$auth,private readonly ViewRenderer$views,private readonly UrlGenerator$urls){}
    public function index(Request$r):Response{$uid=$this->auth->id()??0;return Response::html($this->views->render('surveys/index',['items'=>$this->surveys->hubForUser($uid)]));}
    public function show(Request$r):Response{$id=$this->id($r);$uid=$this->auth->id()??0;$survey=$this->surveys->findEligible($id,$uid);if(!$survey)return Response::html($this->views->render('errors/404'),404);return Response::html($this->views->render('surveys/show',['survey'=>$survey,'questions'=>$this->surveys->questions($id),'error'=>null]));}
    public function submit(Request$r):Response{$id=$this->id($r);try{$answers=$r->input('answers',[]);$result=$this->service->submit($id,is_array($answers)?$answers:[],(bool)$r->input('anonymous',false));return Response::html($this->views->render('surveys/completed',['result'=>$result]));}catch(\Throwable$e){$uid=$this->auth->id()??0;$survey=$this->surveys->findEligible($id,$uid);if(!$survey)return Response::html($this->views->render('errors/404'),404);return Response::html($this->views->render('surveys/show',['survey'=>$survey,'questions'=>$this->surveys->questions($id),'error'=>$e->getMessage()]),422);}}
    private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}
}
