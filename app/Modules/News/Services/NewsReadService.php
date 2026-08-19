<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Core\Auth\AuthContext;
use Intranet\Modules\News\Entities\News;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Repositories\NewsReadRepository;
use Intranet\Modules\News\Repositories\NewsRepository;

final class NewsReadService
{
    public function __construct(private readonly NewsRepository $news, private readonly NewsReadRepository $reads, private readonly AuthContext $auth)
    {
    }

    public function open(int $id): ?News
    {
        $userId = $this->auth->id() ?? throw new NewsAccessDenied('Authentication required.');
        $news = $this->news->findVisible($id, $userId);
        if ($news !== null) { $this->reads->recordRead($id, $userId); }
        return $news;
    }

    public function acknowledge(int $id): bool
    {
        $userId = $this->auth->id() ?? throw new NewsAccessDenied('Authentication required.');
        $news = $this->news->findVisible($id, $userId);
        if ($news === null || !$news->requiresAcknowledgement) { return false; }
        $this->reads->acknowledge($id, $userId);
        return true;
    }
}
