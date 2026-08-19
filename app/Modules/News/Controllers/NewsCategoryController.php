<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Exceptions\NewsValidationException;
use Intranet\Modules\News\Repositories\NewsCategoryRepository;
use Intranet\Modules\News\Services\NewsCategoryService;

final class NewsCategoryController
{
    public function __construct(
        private readonly NewsCategoryRepository $categories,
        private readonly NewsCategoryService $service,
        private readonly Authorizer $authorizer,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
    ) {
    }

    public function index(Request $request): Response
    {
        if (!$this->authorizer->can('news.manage_categories')) { return Response::html($this->views->render('errors/403'), 403); }
        return Response::html($this->views->render('admin/news/categories', ['categories' => $this->categories->all(), 'saved' => $request->input('saved')]));
    }

    public function store(Request $request): Response { return $this->save($request, null); }
    public function update(Request $request): Response { $vars = $request->attribute('route_vars', []); return $this->save($request, (int) ($vars['id'] ?? 0)); }

    private function save(Request $request, ?int $id): Response
    {
        try {
            $this->service->save($id, (string) $request->input('name_hu'), (string) $request->input('name_en'), (string) $request->input('slug'), (int) $request->input('sort_order'), (bool) $request->input('is_active'), ['request_id' => $request->attribute('request_id')]);
            return Response::redirect($this->urls->to('/admin/news/categories?saved=1'));
        } catch (NewsAccessDenied) {
            return Response::html($this->views->render('errors/403'), 403);
        } catch (NewsValidationException $exception) {
            return Response::html($this->views->render('admin/news/categories', ['categories' => $this->categories->all(), 'errors' => $exception->errors, 'values' => $request->all()]), 422);
        } catch (\Throwable) {
            return Response::html($this->views->render('errors/operation', ['backUrl' => $this->urls->to('/admin/news/categories')]), 409);
        }
    }
}
