<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Ticket\Repositories\NotificationRepository;

final class NotificationController
{
    public function __construct(private readonly NotificationRepository $notifications,private readonly AuthContext $auth,private readonly ViewRenderer $views,private readonly UrlGenerator $urls)
    {
    }
    public function index(Request $request): Response { $user=$this->auth->id();if($user===null){return Response::html('403',403);}return Response::html($this->views->render('notifications/index',['items'=>$this->notifications->forUser($user)])); }
    public function read(Request $request): Response { $user=$this->auth->id();if($user===null){return Response::html('403',403);}$v=$request->attribute('route_vars',[]);$this->notifications->markRead((int)($v['id']??0),$user);$ticket=(int)$request->input('ticket_id',0);$event=(int)$request->input('event_id',0);$target=$ticket>0?'/tickets/'.$ticket:($event>0?'/events/'.$event:'/notifications');return Response::redirect($this->urls->to($target)); }
}
