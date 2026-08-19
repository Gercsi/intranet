<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsReportRepository;
use Intranet\Modules\News\Repositories\NewsRepository;

final class NewsReportController
{
    public function __construct(private readonly NewsRepository $news, private readonly NewsReportRepository $reports, private readonly NewsPolicy $policy, private readonly ViewRenderer $views)
    {
    }

    public function show(Request $request): Response
    {
        $vars = $request->attribute('route_vars', []); $id = (int) ($vars['id'] ?? 0);
        $news = $this->news->find($id);
        if ($news === null) { return Response::html($this->views->render('errors/404'), 404); }
        if (!$this->policy->canViewReports($news)) { return Response::html($this->views->render('errors/403'), 403); }
        $filter = (string) $request->input('filter', 'all');
        return Response::html($this->views->render('admin/news/report', [
            'news' => $news, 'summary' => $this->reports->summary($id), 'recipients' => $this->reports->recipients($id, $filter), 'filter' => $filter,
        ]));
    }
}
