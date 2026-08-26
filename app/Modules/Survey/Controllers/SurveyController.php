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
    public function __construct(private readonly SurveyRepository $surveys,private readonly SurveyService $service,private readonly AuthContext $auth,private readonly ViewRenderer $views,private readonly UrlGenerator $urls){}

    public function index(Request $request):Response
    {
        $items=$this->surveys->hubForUser($this->auth->id()??0);
        foreach($items as &$item){$completed=$this->service->completedSubmission((int)$item['id']);$item['completed_by_user']=!(bool)$item['multiple_submissions_allowed']&&$completed!==null;$item['completion']=$completed;}unset($item);
        return Response::html($this->views->render('surveys/index',['items'=>$items]));
    }

    public function show(Request $request):Response
    {
        $id=$this->id($request);$uid=$this->auth->id()??0;$survey=$this->surveys->findEligible($id,$uid);
        if(!$survey)return Response::html($this->views->render('errors/404'),404);
        $completed=$this->service->completedSubmission($id);
        if(!(bool)$survey['multiple_submissions_allowed']&&$completed!==null)return$this->alreadyCompleted($survey,$completed);
        return Response::html($this->views->render('surveys/show',['survey'=>$survey,'questions'=>$this->surveys->questions($id),'error'=>null]));
    }

    public function submit(Request $request):Response
    {
        $id=$this->id($request);
        try{$answers=$request->input('answers',[]);$result=$this->service->submit($id,is_array($answers)?$answers:[],(bool)$request->input('anonymous',false));return Response::html($this->views->render('surveys/completed',['result'=>$result]));}
        catch(\Throwable $exception){$uid=$this->auth->id()??0;$survey=$this->surveys->findEligible($id,$uid);if(!$survey)return Response::html($this->views->render('errors/404'),404);$completed=$this->service->completedSubmission($id);if(!(bool)$survey['multiple_submissions_allowed']&&$completed!==null)return$this->alreadyCompleted($survey,$completed);return Response::html($this->views->render('surveys/show',['survey'=>$survey,'questions'=>$this->surveys->questions($id),'error'=>$exception->getMessage()]),422);}
    }

    /** @param array<string,mixed> $survey @param array<string,mixed> $submission */
    private function alreadyCompleted(array $survey,array $submission):Response{return Response::html($this->views->render('surveys/already-completed',['survey'=>$survey,'submission'=>$submission]));}
    private function id(Request $request):int{return(int)(($request->attribute('route_vars',[]))['id']??0);}
}
