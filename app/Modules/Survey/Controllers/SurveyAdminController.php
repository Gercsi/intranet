<?php

declare(strict_types=1);

namespace Intranet\Modules\Survey\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Repositories\NewsLookupRepository;
use Intranet\Modules\Survey\Policies\SurveyPolicy;
use Intranet\Modules\Survey\Repositories\SurveyRepository;
use Intranet\Modules\Survey\Services\SurveyService;

final class SurveyAdminController
{
    public function __construct(private readonly SurveyRepository$surveys,private readonly SurveyService$service,private readonly SurveyPolicy$policy,private readonly NewsLookupRepository$lookups,private readonly AuthContext$auth,private readonly ViewRenderer$views,private readonly UrlGenerator$urls){}
    public function index(Request$r):Response{if(!$this->mayManage())return$this->forbidden();return Response::html($this->views->render('admin/surveys/index',['items'=>$this->surveys->adminList($this->auth->id())]));}
    public function create(Request$r):Response{if(!$this->policy->canAny('survey.create'))return$this->forbidden();return$this->form(null);}
    public function edit(Request$r):Response{$s=$this->surveys->find($this->id($r));if(!$s||!$this->policy->can('survey.edit',$s['owner_organizational_unit_id']===null?null:(int)$s['owner_organizational_unit_id']))return$this->forbidden();return$this->form($s);}
    public function save(Request$r):Response{try{$id=$this->service->save($r->all());return Response::redirect($this->urls->to('/admin/surveys/'.$id.'/edit?saved=1'));}catch(\Throwable$e){return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/admin/surveys')]),$e->getMessage()==='403'?403:422);}}
    public function question(Request$r):Response{try{$id=$this->id($r);$this->service->saveQuestion($id,$r->all());return Response::redirect($this->urls->to('/admin/surveys/'.$id.'/edit?saved=1'));}catch(\Throwable$e){return$this->error($e);}}
    public function deleteQuestion(Request$r):Response{try{$id=$this->id($r);$this->service->deleteQuestion($id,(int)$r->input('question_id'));return Response::redirect($this->urls->to('/admin/surveys/'.$id.'/edit?saved=1'));}catch(\Throwable$e){return$this->error($e);}}
    public function action(Request$r):Response{try{$id=$this->id($r);$action=(string)(($r->attribute('route_vars',[]))['action']??'');if($action==='duplicate')$id=$this->service->duplicate($id);else$this->service->transition($id,$action);return Response::redirect($this->urls->to('/admin/surveys/'.$id.'/edit?saved=1'));}catch(\Throwable$e){return$this->error($e);}}
    public function report(Request$r):Response{try{$id=$this->id($r);return Response::html($this->views->render('admin/surveys/report',['survey'=>$this->surveys->find($id),'report'=>$this->service->report($id)]));}catch(\Throwable$e){return$this->error($e);}}
    public function export(Request$r):Response{try{$id=$this->id($r);$survey=$this->surveys->find($id);$report=$this->service->report($id);$rows=[['question','type','answers','average','correct_rate','distribution','text_answers']];foreach($report['questions']as$q)$rows[]=[(string)$q['question_text'],(string)$q['question_type'],(string)$q['answer_count'],(string)($q['average']??''),(string)($q['correct_rate']??''),json_encode($q['distribution'],JSON_UNESCAPED_UNICODE),implode(' | ',$q['text_answers'])];$stream=fopen('php://temp','r+');foreach($rows as$row)fputcsv($stream,$row,';');rewind($stream);$body=stream_get_contents($stream)?:'';return new Response("\xEF\xBB\xBF".$body,200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="survey-'.$id.'-results.csv"','X-Content-Type-Options'=>'nosniff']);}catch(\Throwable$e){return$this->error($e);}}
    private function form(?array$s):Response{$targets=$s?$this->surveys->targets((int)$s['id']):['organizational_units'=>[],'groups'=>[],'roles'=>[],'users'=>[]];return Response::html($this->views->render('admin/surveys/form',['survey'=>$s,'questions'=>$s?$this->surveys->questions((int)$s['id']):[],'targets'=>$targets,'options'=>$this->lookups->formOptions(),'saved'=>(bool)($_GET['saved']??false)]));}
    private function mayManage():bool{foreach(['survey.create','survey.edit','survey.publish','survey.view_results']as$p)if($this->policy->canAny($p))return true;return false;}
    private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}private function error(\Throwable$e):Response{return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/admin/surveys')]),$e->getMessage()==='403'?403:422);}
}
