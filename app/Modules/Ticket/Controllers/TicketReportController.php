<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Ticket\Repositories\TicketRepository;

final class TicketReportController
{
    public function __construct(private readonly TicketRepository $tickets,private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly ViewRenderer $views)
    {
    }
    public function index(Request $request): Response { $user=$this->auth->id();if($user===null||!$this->authorizer->canAny('ticket.view_reports')){return Response::html($this->views->render('errors/403'),403);}return Response::html($this->views->render('admin/tickets/report',['summary'=>$this->tickets->reportSummary($user),'byStatus'=>$this->tickets->reportByStatus($user)])); }
}
