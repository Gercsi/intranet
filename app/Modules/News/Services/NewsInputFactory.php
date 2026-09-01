<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Http\Request;
use Intranet\Core\Validation\BusinessDate;
use Intranet\Modules\News\DTO\NewsAudience;
use Intranet\Modules\News\DTO\NewsInput;
use Intranet\Modules\News\Exceptions\NewsValidationException;

final class NewsInputFactory
{
    public function __construct(private readonly string $applicationTimezone)
    {
    }

    public function fromRequest(Request $request): NewsInput
    {
        $errors = [];
        $title = trim((string) $request->input('title', ''));
        $summary = trim((string) $request->input('summary', ''));
        $body = trim((string) $request->input('body', ''));
        $categoryId = filter_var($request->input('category_id'), FILTER_VALIDATE_INT) ?: 0;
        $ownerOrg = filter_var($request->input('owner_organizational_unit_id'), FILTER_VALIDATE_INT) ?: null;
        $locale = (string) $request->input('locale', 'hu');
        if ($title === '') { $errors['title'][] = 'validation.required'; }
        if (mb_strlen($title) > 255) { $errors['title'][] = 'validation.max'; }
        if ($summary === '') { $errors['summary'][] = 'validation.required'; }
        if (mb_strlen($summary) > 2000) { $errors['summary'][] = 'validation.max'; }
        if ($body === '') { $errors['body'][] = 'validation.required'; }
        if ($categoryId < 1) { $errors['category_id'][] = 'validation.required'; }
        if (!in_array($locale, ['hu', 'en'], true)) { $errors['locale'][] = 'validation.in'; }

        $publishAt = $this->utcDate($request->input('publish_at'), 'publish_at', $errors);
        $expiresAt = $this->utcDate($request->input('expires_at'), 'expires_at', $errors);
        if ($publishAt !== null && $expiresAt !== null && $expiresAt <= $publishAt) { $errors['expires_at'][] = 'news.validation.expiry_after_publish'; }

        $audience = new NewsAudience(
            (bool) $request->input('is_company_wide', false),
            $this->integerList($request->input('organizational_unit_ids', [])),
            (bool) $request->input('include_descendants', false),
            $this->integerList($request->input('group_ids', [])),
            $this->integerList($request->input('role_ids', [])),
            $this->integerList($request->input('user_ids', [])),
        );
        if ($audience->isEmpty()) { $errors['audience'][] = 'news.validation.audience_required'; }
        if ($errors !== []) { throw new NewsValidationException($errors); }

        $translationGroup = trim((string) $request->input('translation_group_id', ''));
        if ($translationGroup !== '' && preg_match('/^[0-9a-fA-F-]{36}$/', $translationGroup) !== 1) {
            throw new NewsValidationException(['translation_group_id' => ['news.validation.translation_group']]);
        }
        return new NewsInput(
            $categoryId, $ownerOrg, $title, $summary, $body, $locale,
            (bool) $request->input('is_featured', false),
            (bool) $request->input('requires_acknowledgement', false),
            $publishAt, $expiresAt, $audience, $translationGroup === '' ? null : $translationGroup,
            (bool) $request->input('is_public', false),
            (bool) $request->input('show_author_public', false),
            (bool) $request->input('comments_enabled', false),
            (bool) $request->input('reactions_enabled', false),
        );
    }

    /** @param array<string, list<string>> $errors */
    private function utcDate(mixed $value, string $field, array &$errors): ?string
    {
        if (!is_string($value) || trim($value) === '') { return null; }
        try {
            return BusinessDate::utcDateTime($value, $this->applicationTimezone);
        } catch (\Throwable) {
            $errors[$field][] = 'news.validation.invalid_date';
            return null;
        }
    }

    /** @return list<int> */
    private function integerList(mixed $values): array
    {
        if (!is_array($values)) { return []; }
        $ids = array_map('intval', $values);
        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
