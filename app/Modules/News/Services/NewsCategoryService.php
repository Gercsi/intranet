<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Modules\News\Exceptions\NewsAccessDenied;
use Intranet\Modules\News\Exceptions\NewsValidationException;
use Intranet\Modules\News\Repositories\NewsCategoryRepository;

final class NewsCategoryService
{
    public function __construct(
        private readonly NewsCategoryRepository $categories,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly AuditLogger $audit,
    ) {
    }

    public function save(?int $id, string $nameHu, string $nameEn, string $slug, int $sortOrder, bool $active, array $auditContext = []): int
    {
        if (!$this->authorizer->can('news.manage_categories')) { throw new NewsAccessDenied('news.manage_categories denied'); }
        $nameHu = trim($nameHu); $nameEn = trim($nameEn); $slug = trim(mb_strtolower($slug));
        $errors = [];
        if ($nameHu === '') { $errors['name_hu'][] = 'validation.required'; }
        if ($nameEn === '') { $errors['name_en'][] = 'validation.required'; }
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) { $errors['slug'][] = 'news.validation.slug'; }
        if ($errors !== []) { throw new NewsValidationException($errors); }
        if ($id === null) {
            $id = $this->categories->create($nameHu, $nameEn, $slug, max(0, $sortOrder), $active);
            $event = 'news.category_created';
        } else {
            $this->categories->update($id, $nameHu, $nameEn, $slug, max(0, $sortOrder), $active);
            $event = 'news.category_updated';
        }
        $this->audit->record($event, $this->auth->id(), 'news_category', (string) $id, newValues: compact('nameHu','nameEn','slug','sortOrder','active'), metadata: $auditContext);
        return $id;
    }
}
