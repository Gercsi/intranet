<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;

final class DashboardController
{
    public function __construct(private readonly ViewRenderer $views, private readonly AuthContext $auth)
    {
    }

    public function index(Request $request): Response
    {
        return Response::html($this->views->render('dashboard/index', ['user' => $this->auth->user()]));
    }
}
