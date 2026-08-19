<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Modules\Ticket\Policies\TicketPolicy;
use Intranet\Modules\Ticket\Repositories\TicketFileRepository;
use Intranet\Modules\Ticket\Repositories\TicketRepository;
use Intranet\Modules\Ticket\Services\TicketFileStorage;

final class TicketFileController
{
    public function __construct(private readonly TicketFileRepository $files,private readonly TicketRepository $tickets,private readonly TicketPolicy $policy,private readonly TicketFileStorage $storage)
    {
    }
    public function download(Request $request): Response
    {
        $v=$request->attribute('route_vars',[]);$file=$this->files->find((int)($v['id']??0));if($file===null){return Response::html('404',404);}$ticket=$this->tickets->find((int)$file['ticket_id']);if($ticket===null||!$this->policy->canView($ticket)){return Response::html('404',404);}$path=$this->storage->absolutePath($file);$name=str_replace(["\r","\n",'"'],'',(string)$file['original_name']);return new Response(file_get_contents($path)?:'',200,['Content-Type'=>(string)$file['mime_type'],'Content-Length'=>(string)filesize($path),'Content-Disposition'=>'attachment; filename="'.$name.'"','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
