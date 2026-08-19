<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

final class NewsSlugger
{
    public function slug(string $title): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title;
        $value = preg_replace('/[^A-Za-z0-9]+/', '-', $value) ?? '';
        $value = trim(mb_strtolower($value), '-');
        return mb_substr($value === '' ? 'hir' : $value, 0, 220) . '-' . bin2hex(random_bytes(5));
    }
}
