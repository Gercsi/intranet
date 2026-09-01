<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\News\Entities\News;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Exceptions\NewsValidationException;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsAudienceRepository;
use Intranet\Modules\News\Repositories\NewsCategoryRepository;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Modules\News\Repositories\NewsLookupRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Services\NewsFileStorage;
use Intranet\Modules\News\Services\NewsInputFactory;
use Intranet\Modules\News\Services\NewsService;
use Intranet\Modules\News\Services\NewsContentSanitizer;
use Intranet\Modules\Survey\Repositories\SurveyRepository;

final class NewsAdminController
{
    public function __construct(
        private readonly NewsRepository $news,
        private readonly NewsAudienceRepository $audiences,
        private readonly NewsCategoryRepository $categories,
        private readonly NewsLookupRepository $lookups,
        private readonly NewsFileRepository $files,
        private readonly NewsFileStorage $fileStorage,
        private readonly NewsInputFactory $inputs,
        private readonly NewsService $service,
        private readonly NewsContentSanitizer $sanitizer,
        private readonly NewsPolicy $policy,
        private readonly SurveyRepository $surveys,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
        private readonly string $applicationTimezone,
    ) {
    }

    public function index(Request $request): Response
    {
        if (!$this->mayManageAny()) { return $this->forbidden(); }
        $filters = $this->filters($request);
        try{foreach(['publish_from','publish_to']as$key)if(($filters[$key]??'')!=='')$filters[$key]=BusinessDate::date((string)$filters[$key]);}catch(\Throwable){return Response::html($this->views->render('errors/operation',['details'=>'Érvénytelen dátum.','backUrl'=>$this->urls->to('/admin/news')]),422);}
        return Response::html($this->views->render('admin/news/index', [
            'items' => $this->news->adminList($filters, $this->requireUserId()), 'filters' => $filters,
            'categories' => $this->categories->all(), 'authors' => $this->lookups->authors(),
            'saved' => $request->input('saved'),
        ]));
    }

    public function create(Request $request): Response
    {
        if (!$this->authorizer->canAny('news.create')) { return $this->forbidden(); }
        return $this->form(null, [], [], $this->emptyValues());
    }

    public function store(Request $request): Response
    {
        try {
            $input = $this->inputs->fromRequest($request);
            if($input->public&&$this->ids($request->input('survey_ids',[]))!==[]){throw new \RuntimeException('Nyilvános hírhez nem kapcsolható kérdőív, quiz, poll vagy pulse.');}
            $id = $this->service->create($input, $this->auditContext($request));
            if($this->authorizer->canAny('survey.link_news')){$this->surveys->linkNews($id,$this->ids($request->input('survey_ids',[])));}
            $this->storeUploads($request, $id);
            return Response::redirect($this->urls->to("/admin/news/{$id}/edit?saved=1"));
        } catch (NewsValidationException $exception) {
            return $this->form(null, $exception->errors, [], $request->all(), 422);
        } catch (NewsAccessDenied) {
            return $this->forbidden();
        } catch (\Throwable) {
            return $this->form(null, ['form' => ['news.validation.save_failed']], [], $request->all(), 422);
        }
    }

    public function edit(Request $request): Response
    {
        $news = $this->find($request);
        if ($news === null) { return $this->notFound(); }
        if (!$this->policy->canEdit($news) && !$this->policy->canPublish($news) && !$this->policy->canApprove($news)) { return $this->forbidden(); }
        return $this->form($news, [], $this->files->forNews($news->id), $this->valuesFromNews($news), saved: (bool) $request->input('saved'));
    }

    public function update(Request $request): Response
    {
        $news = $this->find($request);
        if ($news === null) { return $this->notFound(); }
        try {
            $input = $this->inputs->fromRequest($request);
            if($input->public&&$this->ids($request->input('survey_ids',[]))!==[]){throw new \RuntimeException('Nyilvános hírhez nem kapcsolható kérdőív, quiz, poll vagy pulse.');}
            $version = (int) $request->input('version', 0);
            $this->service->update($news->id, $input, $version, $this->auditContext($request));
            if($this->authorizer->canAny('survey.link_news')){$this->surveys->linkNews($news->id,$this->ids($request->input('survey_ids',[])));}
            if ($this->policy->canPublishPublic($news->ownerOrganizationalUnitId)) {
                $ids=is_array($request->input('public_file_ids',[]))?array_values(array_filter(array_map('intval',$request->input('public_file_ids',[])))):[];
                $this->files->setPublicFlags($news->id,$ids);
            }
            $this->storeUploads($request, $news->id);
            return Response::redirect($this->urls->to("/admin/news/{$news->id}/edit?saved=1"));
        } catch (NewsValidationException $exception) {
            return $this->form($news, $exception->errors, $this->files->forNews($news->id), $request->all(), 422);
        } catch (NewsAccessDenied) {
            return $this->forbidden();
        } catch (\Throwable) {
            return $this->form($news, ['form' => ['news.validation.save_failed']], $this->files->forNews($news->id), $request->all(), 409);
        }
    }

    public function preview(Request $request): Response
    {
        $news = $this->find($request);
        if ($news === null) { return $this->notFound(); }
        if (!$this->policy->canEdit($news) && !$this->policy->canPublish($news) && !$this->policy->canApprove($news)) { return $this->forbidden(); }
        return Response::html($this->views->render('admin/news/preview', ['news' => $news, 'safeBody' => $this->sanitizer->sanitize($news->body), 'files' => $this->files->forNews($news->id)]));
    }

    public function submit(Request $request): Response { return $this->action($request, fn (int $id) => $this->service->submitForApproval($id, $this->auditContext($request))); }
    public function approve(Request $request): Response { return $this->action($request, fn (int $id) => $this->service->approve($id, $this->auditContext($request))); }
    public function publish(Request $request): Response { return $this->action($request, fn (int $id) => $this->service->publish($id, $this->auditContext($request))); }
    public function archive(Request $request): Response { return $this->action($request, fn (int $id) => $this->service->archive($id, $this->auditContext($request))); }
    public function reject(Request $request): Response
    {
        return $this->action($request, fn (int $id) => $this->service->reject($id, is_string($request->input('reason')) ? $request->input('reason') : null, $this->auditContext($request)));
    }

    private function action(Request $request, callable $action): Response
    {
        $id = $this->id($request);
        try {
            $action($id);
            return Response::redirect($this->urls->to("/admin/news/{$id}/edit?saved=1"));
        } catch (NewsAccessDenied) {
            return $this->forbidden();
        } catch (\Throwable) {
            return Response::html($this->views->render('errors/operation', ['backUrl' => $this->urls->to("/admin/news/{$id}/edit")]), 409);
        }
    }

    /** @param array<string, list<string>> $errors @param list<array<string, mixed>> $files @param array<string, mixed> $values */
    private function form(?News $news, array $errors, array $files, array $values, int $status = 200, bool $saved = false): Response
    {
        if (isset($values['body']) && is_string($values['body'])) {
            // The editor initializes through innerHTML; sanitize redisplayed invalid input as well.
            $values['body'] = $this->sanitizer->sanitize($values['body']);
        }
        $options = $this->lookups->formOptions();
        $options['categories'] = $this->categories->all(true);
        if ($news !== null && !isset($values['organizational_unit_ids'])) {
            $audience = $this->audiences->get($news->id, $news->companyWide);
            $values += [
                'organizational_unit_ids' => $audience->organizationalUnitIds, 'group_ids' => $audience->groupIds,
                'role_ids' => $audience->roleIds, 'user_ids' => $audience->userIds,
                'include_descendants' => $audience->includeOrganizationalDescendants, 'is_company_wide' => $audience->companyWide,
            ];
        }
        return Response::html($this->views->render('admin/news/form', compact('news','errors','files','values','options','saved') + [
            'canSubmit' => $news !== null && $this->policy->canSubmit($news),
            'canApprove' => $news !== null && $this->policy->canApprove($news),
            'canPublish' => $news !== null && $this->policy->canPublish($news),
            'canArchive' => $news !== null && $this->policy->canArchive($news),
            'canPublishPublic' => $this->policy->canPublishPublic($news?->ownerOrganizationalUnitId),
            'surveyOptions' => $this->authorizer->canAny('survey.link_news') ? $this->surveys->adminList($this->auth->id()) : [],
            'linkedSurveyIds' => $news ? $this->surveys->linkedIds($news->id) : [],
        ]), $status);
    }

    private function storeUploads(Request $request, int $newsId): void
    {
        $public=(bool)$request->input('uploads_public',false) && $this->policy->canPublishPublic();
        foreach ($request->uploadedFiles('featured_image') as $file) {
            if ($file->error !== UPLOAD_ERR_NO_FILE) { $this->fileStorage->storeAndAttach($file, $newsId, $this->requireUserId(), 'featured', $public); }
        }
        foreach ($request->uploadedFiles('attachments') as $file) {
            if ($file->error !== UPLOAD_ERR_NO_FILE) { $this->fileStorage->storeAndAttach($file, $newsId, $this->requireUserId(), 'attachment', $public); }
        }
        foreach ($request->uploadedFiles('video') as $file) {
            if ($file->error !== UPLOAD_ERR_NO_FILE) { $this->fileStorage->storeAndAttach($file, $newsId, $this->requireUserId(), 'video', false); }
        }
    }

    private function requireUserId(): int
    {
        return $this->auth->id() ?? throw new NewsAccessDenied('Authentication required.');
    }
    /** @return list<int> */ private function ids(mixed$v):array{return is_array($v)?array_values(array_unique(array_filter(array_map('intval',$v)))):[];}

    private function find(Request $request): ?News { return $this->news->find($this->id($request)); }
    private function id(Request $request): int { $vars = $request->attribute('route_vars', []); return (int) ($vars['id'] ?? 0); }
    private function mayManageAny(): bool { foreach (['news.create','news.edit','news.edit_own','news.approve','news.publish','news.view_reports'] as $p) { if ($this->authorizer->canAny($p)) { return true; } } return false; }
    private function forbidden(): Response { return Response::html($this->views->render('errors/403'), 403); }
    private function notFound(): Response { return Response::html($this->views->render('errors/404'), 404); }
    /** @return array<string, mixed> */
    private function filters(Request $request): array { return array_intersect_key($request->all(), array_flip(['status','approval_status','locale','category_id','author_user_id','query','publish_from','publish_to','target_type'])); }
    /** @return array<string, mixed> */
    private function auditContext(Request $request): array { return ['request_id' => $request->attribute('request_id'), 'ip' => $request->ipAddress()]; }
    /** @return array<string, mixed> */
    private function emptyValues(): array { return ['locale' => 'hu', 'is_company_wide' => false, 'is_public'=>false, 'show_author_public'=>true, 'comments_enabled'=>false,'reactions_enabled'=>false,'include_descendants' => true, 'organizational_unit_ids' => [], 'group_ids' => [], 'role_ids' => [], 'user_ids' => []]; }
    /** @return array<string, mixed> */
    private function valuesFromNews(News $news): array
    {
        return ['category_id' => $news->categoryId, 'owner_organizational_unit_id' => $news->ownerOrganizationalUnitId, 'title' => $news->title, 'summary' => $news->summary,
            'body' => $news->body, 'locale' => $news->locale, 'is_featured' => $news->featured, 'requires_acknowledgement' => $news->requiresAcknowledgement, 'is_public'=>$news->public, 'show_author_public'=>$news->showAuthorPublic,'comments_enabled'=>$news->commentsEnabled,'reactions_enabled'=>$news->reactionsEnabled,
            'publish_at' => $this->localDate($news->publishAt), 'expires_at' => $this->localDate($news->expiresAt), 'version' => $news->version];
    }
    private function localDate(?string $utc): string { if ($utc === null) { return ''; } return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($this->applicationTimezone))->format('Y-m-d\TH:i'); }
}
