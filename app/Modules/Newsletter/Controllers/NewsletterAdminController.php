<?php

declare(strict_types=1);

namespace Intranet\Modules\Newsletter\Controllers;

use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Repositories\NewsLookupRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\Newsletter\Repositories\NewsletterRepository;
use Intranet\Modules\Newsletter\Services\NewsletterService;

final class NewsletterAdminController
{
    public function __construct(private readonly NewsletterRepository$repo,private readonly NewsletterService$service,private readonly NewsRepository$news,private readonly NewsLookupRepository$lookups,private readonly Authorizer$authorizer,private readonly ViewRenderer$views,private readonly UrlGenerator$urls){}
    public function index(Request$r):Response{if(!$this->authorizer->canAny('newsletter.view'))return$this->forbidden();return Response::html($this->views->render('admin/newsletters/index',['items'=>$this->repo->all(),'message'=>(string)$r->input('message','')]));}
    public function create(Request$r):Response{if(!$this->authorizer->canAny('newsletter.create'))return$this->forbidden();return$this->form(null);}
    public function edit(Request$r):Response{$n=$this->repo->find($this->id($r));if(!$n||!$this->authorizer->canAny('newsletter.edit'))return$this->forbidden();return$this->form($n);}
    public function save(Request$r):Response{try{$id=$this->service->save($r->all());return Response::redirect($this->urls->to('/admin/newsletters/'.$id.'/edit?message='.rawurlencode('Hírlevél mentve.')));}catch(\Throwable$e){return$this->error($e);}}
    public function send(Request$r):Response{try{$result=$this->service->run($this->id($r),(string)$r->input('trigger','manual'),($u=(int)$r->input('test_user_id'))>0?$u:null);return Response::redirect($this->urls->to('/admin/newsletters/'.$this->id($r).'/runs/'.$result['run_id']));}catch(\Throwable$e){return$this->error($e);}}
    public function forceTest(Request$r):Response{try{$result=$this->service->forceTestToCurrentUser($this->id($r));$message='Tesztlevél a profilban megadott címre a kézbesítési sorba helyezve ('.$result['item_count'].' látható hír).';return Response::redirect($this->urls->to('/admin/newsletters/'.$this->id($r).'/edit?message='.rawurlencode($message)));}catch(\Throwable$e){return$this->error($e);}}
    public function preview(Request$r):Response{try{$preview=$this->service->previewForCurrentUser($this->id($r));$viewport=(string)$r->input('viewport','desktop');$viewport=in_array($viewport,['desktop','mobile'],true)?$viewport:'desktop';return Response::html($this->views->render('admin/newsletters/preview',['preview'=>$preview,'viewport'=>$viewport],'layouts/newsletter-preview'));}catch(\Throwable$e){return$this->error($e);}}
    public function previewDocument(Request$r):Response{try{$preview=$this->service->previewForCurrentUser($this->id($r));return Response::html($preview['html']);}catch(\Throwable$e){return$this->error($e);}}
    public function livePreview(Request$r):Response{try{return Response::html($this->service->livePreview($r->all()));}catch(\Throwable$e){$message=htmlspecialchars($e->getMessage()==='403'?'Nincs jogosultság az előnézethez.':$e->getMessage(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');return Response::html('<!doctype html><html lang="hu"><meta charset="utf-8"><body style="font-family:Arial,sans-serif;padding:24px;color:#8b1e2d;background:#fff5f5"><strong>Az előnézet nem frissíthető.</strong><p>'.$message.'</p></body></html>',422);}}
    public function schedule(Request$r):Response{try{$this->service->schedule($this->id($r),$r->all());return Response::redirect($this->urls->to('/admin/newsletters/'.$this->id($r).'/edit?message='.rawurlencode('Ütemezés mentve.')));}catch(\Throwable$e){return$this->error($e);}}
    public function duplicate(Request$r):Response{try{$id=$this->service->duplicate($this->id($r));return Response::redirect($this->urls->to('/admin/newsletters/'.$id.'/edit'));}catch(\Throwable$e){return$this->error($e);}}
    public function run(Request$r):Response{if(!$this->authorizer->canAny('newsletter.view_audit'))return$this->forbidden();$id=(int)(($r->attribute('route_vars',[]))['run']??0);return Response::html($this->views->render('admin/newsletters/run',['newsletter'=>$this->repo->find($this->id($r)),'run'=>array_values(array_filter($this->repo->runs($this->id($r)),fn($x)=>(int)$x['id']===$id))[0]??null,'deliveries'=>$this->repo->deliveries($id)]));}
    private function form(?array$n):Response{$targets=$n?$this->repo->audience((int)$n['id']):['organizational_units'=>[],'groups'=>[],'roles'=>[],'users'=>[]];return Response::html($this->views->render('admin/newsletters/form',['newsletter'=>$n,'targets'=>$targets,'selectedNews'=>$n?$this->repo->manualNews((int)$n['id']):[],'options'=>$this->lookups->formOptions(),'newsItems'=>$this->news->adminList(['not_expired'=>true],null,100),'runs'=>$n?$this->repo->runs((int)$n['id']):[],'message'=>(string)($_GET['message']??'')]));}
    private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}private function error(\Throwable$e):Response{return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/admin/newsletters')]),$e->getMessage()==='403'?403:422);}
}
