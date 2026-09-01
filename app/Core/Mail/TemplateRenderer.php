<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use RuntimeException;

final class TemplateRenderer
{
    public const VARIABLES = [
        'user_name','user_email','ticket_id','ticket_title','ticket_status','ticket_priority','ticket_url',
        'requester_name','resolver_name','resolver_organization','comment','news_title','news_url','event_title',
        'event_start','newsletter_title','newsletter_content','newsletter_text','created_at',
    ];

    /** @param list<string> $allowed @param array<string,scalar|SafeHtml|null> $values */
    public function render(string $template, array $allowed, array $values, bool $html = false): string
    {
        $allowed = array_values(array_intersect(self::VARIABLES, $allowed));
        preg_match_all('/\{([a-z][a-z0-9_]*)\}/i', $template, $matches);
        $unknown = array_values(array_diff(array_unique($matches[1] ?? []), $allowed));
        if ($unknown !== []) {
            throw new RuntimeException('Nem engedélyezett sablonváltozó: ' . implode(', ', $unknown));
        }
        return (string) preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/i', static function (array $match) use ($values, $html): string {
            $value = $values[$match[1]] ?? '';
            if ($html && $value instanceof SafeHtml) { return $value->value; }
            $text = is_scalar($value) ? (string) $value : '';
            return $html ? htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $text;
        }, $template);
    }

    /** @param list<string> $allowed */
    public function validate(string $subject, string $html, string $text, array $allowed): void
    {
        if (preg_match('/[\r\n]/', $subject) === 1) { throw new RuntimeException('A tárgy nem tartalmazhat sortörést.'); }
        $this->render($subject, $allowed, []);
        $this->render($html, $allowed, [], true);
        $this->render($text, $allowed, []);
    }
}
