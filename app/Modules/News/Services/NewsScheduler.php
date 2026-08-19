<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Modules\News\Repositories\NewsRepository;

final class NewsScheduler
{
    public function __construct(private readonly NewsRepository $news, private readonly NewsService $service)
    {
    }

    public function run(int $limit = 100): int
    {
        $items = $this->news->dueForPublication($limit);
        foreach ($items as $item) { $this->service->publishScheduled($item); }
        return count($items);
    }
}
