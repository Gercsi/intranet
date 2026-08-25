<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\News\Services\NewsFileStorage;

final class PublicNewsController
{
    public function __construct(private readonly NewsRepository $news, private readonly NewsFileRepository $files, private readonly NewsFileStorage $storage, private readonly NewsContentSanitizer $sanitizer, private readonly ViewRenderer $views) {}

    public function index(Request $request): Response
    {
        return Response::html($this->views->render('public/index',['items'=>$this->news->publicFeed()], 'layouts/public'));
    }

    public function show(Request $request): Response
    {
        $id=(int)(($request->attribute('route_vars',[]))['id']??0);
        $news=$this->news->findPublic($id);
        if ($news===null) return Response::html($this->views->render('errors/404',[], 'layouts/public'),404);
        return Response::html($this->views->render('public/news',['news'=>$news,'safeBody'=>$this->sanitizer->sanitize($news->body),'files'=>$this->files->publicForNews($id)],'layouts/public'));
    }

    public function file(Request $request): Response
    {
        $id=(int)(($request->attribute('route_vars',[]))['id']??0);
        $file=$this->files->findPublic($id);
        if ($file===null) return Response::html('404',404);
        $path=$this->storage->absolutePath($file);
        $name=str_replace(["\r","\n",'"'],'',(string)$file['original_name']);
        return new Response(file_get_contents($path)?:'',200,[
            'Content-Type'=>(string)$file['mime_type'],'Content-Length'=>(string)filesize($path),
            'Content-Disposition'=>(str_starts_with((string)$file['mime_type'],'image/')?'inline':'attachment').'; filename="'.$name.'"',
            'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=3600',
        ]);
    }
}
