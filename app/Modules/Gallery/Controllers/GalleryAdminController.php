<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;
use Intranet\Modules\Gallery\Services\GalleryService;
use Intranet\Modules\Gallery\Services\GalleryStorage;
use Intranet\Modules\News\Repositories\NewsLookupRepository;

final class GalleryAdminController
{
    public function __construct(private readonly GalleryRepository$repo,private readonly GalleryService$service,private readonly GalleryStorage$storage,private readonly NewsLookupRepository$lookups,private readonly Authorizer$authorizer,private readonly AuthContext$auth,private readonly ViewRenderer$views,private readonly UrlGenerator$urls){}
    public function index(Request$r):Response{if(!$this->authorizer->canAny('gallery.create')&&!$this->authorizer->canAny('gallery.edit'))return$this->forbidden();return Response::html($this->views->render('admin/galleries/index',['items'=>$this->repo->adminList()]));}
    public function create(Request$r):Response{if(!$this->authorizer->canAny('gallery.create'))return$this->forbidden();return$this->form(null);}
    public function edit(Request$r):Response{$g=$this->repo->find($this->id($r));if(!$g||!$this->authorizer->canAny('gallery.edit'))return$this->forbidden();return$this->form($g);}
    public function save(Request$r):Response{try{$id=$this->service->save($r->all());$sort=count($this->repo->images($id,1,1000))*10;foreach($r->uploadedFiles('images')as$u)if($u->error!==UPLOAD_ERR_NO_FILE){$this->storage->store($u,$id,(int)$this->auth->id(),$sort);$sort+=10;}return Response::redirect($this->urls->to('/admin/galleries/'.$id.'/edit?message='.rawurlencode('Galéria mentve.')));}catch(\Throwable$e){return$this->error($e);}}
    public function image(Request$r):Response{try{$id=$this->id($r);$this->service->updateImage($id,(int)$r->input('image_id'),(string)$r->input('caption'),(int)$r->input('sort_order'),(bool)$r->input('is_cover'));return Response::redirect($this->urls->to('/admin/galleries/'.$id.'/edit'));}catch(\Throwable$e){return$this->error($e);}}
    public function archive(Request$r):Response{try{$this->service->archive($this->id($r));return Response::redirect($this->urls->to('/admin/galleries'));}catch(\Throwable$e){return$this->error($e);}}
    private function form(?array$g):Response{return Response::html($this->views->render('admin/galleries/form',['gallery'=>$g,'images'=>$g?$this->repo->images((int)$g['id'],1,1000):[],'targets'=>$g?$this->repo->targets((int)$g['id']):['organizational_units'=>[],'groups'=>[],'roles'=>[],'users'=>[]],'options'=>$this->lookups->formOptions(),'message'=>(string)($_GET['message']??'')]));}private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}private function forbidden():Response{return Response::html($this->views->render('errors/403'),403);}private function error(\Throwable$e):Response{return Response::html($this->views->render('errors/operation',['details'=>$e->getMessage(),'backUrl'=>$this->urls->to('/admin/galleries')]),$e->getMessage()==='403'?403:422);}
}
