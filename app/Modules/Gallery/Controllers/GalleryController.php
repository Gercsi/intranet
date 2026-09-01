<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;

final class GalleryController
{
    public function __construct(private readonly GalleryRepository$repo,private readonly Authorizer$authorizer,private readonly AuthContext$auth,private readonly ViewRenderer$views){}
    public function index(Request$r):Response{if(!$this->authorizer->canAny('gallery.view'))return Response::html($this->views->render('errors/403'),403);$page=max(1,(int)$r->input('page',1));return Response::html($this->views->render('galleries/index',['items'=>$this->repo->forUser((int)$this->auth->id(),$page),'page'=>$page]));}
    public function show(Request$r):Response{if(!$this->authorizer->canAny('gallery.view'))return Response::html($this->views->render('errors/403'),403);$id=$this->id($r);$g=$this->repo->findVisible($id,(int)$this->auth->id());if(!$g)return Response::html($this->views->render('errors/404'),404);$page=max(1,(int)$r->input('page',1));return Response::html($this->views->render('galleries/show',['gallery'=>$g,'images'=>$this->repo->images($id,$page),'page'=>$page]));}
    private function id(Request$r):int{return(int)(($r->attribute('route_vars',[]))['id']??0);}
}
