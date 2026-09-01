<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Repositories\NewsCategoryRepository;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Modules\News\Repositories\NewsReadRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Repositories\NewsEngagementRepository;
use Intranet\Modules\News\Services\NewsReadService;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Survey\Repositories\SurveyRepository;

final class NewsFeedController
{
    public function __construct(
        private readonly NewsRepository $news,
        private readonly NewsCategoryRepository $categories,
        private readonly NewsFileRepository $files,
        private readonly NewsReadRepository $reads,
        private readonly NewsReadService $readService,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly EventRepository $events,
        private readonly SurveyRepository $surveys,
        private readonly NewsEngagementRepository $engagement,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
    ) {
    }

    public function index(Request $request): Response
    {
        if (!$this->authorizer->can('news.view')) { return Response::html($this->views->render('errors/403'), 403); }
        $filters = array_intersect_key($request->all(), array_flip(['category_id','locale','query']));
        $items = $this->news->feedForUser((int) $this->auth->id(), $filters);
        $userId=(int)$this->auth->id();
        $upcomingEvents=$this->authorizer->canAny('event.view')?array_slice($this->events->listVisible($userId),0,5):[];
        $registeredEvents=$this->authorizer->canAny('event.view')?array_slice($this->events->listVisible($userId,['view'=>'mine']),0,3):[];
        return Response::html($this->views->render('dashboard/index', [
            'user' => $this->auth->user(), 'items' => $items, 'filters' => $filters, 'categories' => $this->categories->all(true),
            'upcomingEvents'=>$upcomingEvents,'registeredEvents'=>$registeredEvents,'eventTimezone'=>'Europe/Budapest',
        ]));
    }

    public function show(Request $request): Response
    {
        if (!$this->authorizer->can('news.view')) { return Response::html($this->views->render('errors/403'), 403); }
        $id = $this->id($request);
        $news = $this->readService->open($id);
        if ($news === null) { return Response::html($this->views->render('errors/404'), 404); }
        return Response::html($this->views->render('news/show', [
            'news' => $news, 'safeBody' => $this->sanitizer->sanitize($news->body), 'files' => $this->files->forNews($id),
            'acknowledged' => $this->reads->hasAcknowledged($id, (int) $this->auth->id()),
            'acknowledgedNow' => (bool) $request->input('acknowledged'),
            'linkedSurveys' => $this->surveys->linkedForNews($id,(int)$this->auth->id()),
            'comments'=>$this->engagement->comments($id),'reactionCounts'=>$this->engagement->reactionCounts($id),
            'currentReaction'=>$this->engagement->currentReaction($id,(int)$this->auth->id()),
        ]));
    }

    public function acknowledge(Request $request): Response
    {
        $id = $this->id($request);
        if (!$this->readService->acknowledge($id)) { return Response::html($this->views->render('errors/404'), 404); }
        return Response::redirect($this->urls->to("/news/{$id}?acknowledged=1"));
    }

    private function id(Request $request): int { $vars = $request->attribute('route_vars', []); return (int) ($vars['id'] ?? 0); }
}
