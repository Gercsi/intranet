<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;
use Intranet\Modules\Gallery\Services\GalleryStorage;

final class GalleryFileController
{
    public function __construct(private readonly GalleryRepository$repo,private readonly GalleryStorage$storage,private readonly Authorizer$authorizer,private readonly AuthContext$auth){}
    public function show(Request$r):Response{$id=(int)(($r->attribute('route_vars',[]))['id']??0);$file=$this->repo->fileVisible($id,(int)$this->auth->id());if(!$file&&$this->authorizer->canAny('gallery.manage'))$file=$this->repo->managedFile($id);if(!$file)return Response::html('404',404);$path=$this->storage->path($file);return new Response(file_get_contents($path)?:'',200,['Content-Type'=>(string)$file['mime_type'],'Content-Length'=>(string)filesize($path),'Content-Disposition'=>'inline; filename="'.str_replace(["\r","\n",'"'],'',(string)$file['original_name']).'"','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, max-age=300']);}
}
