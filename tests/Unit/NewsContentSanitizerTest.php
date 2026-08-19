<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Modules\News\Services\NewsContentSanitizer;
use PHPUnit\Framework\TestCase;

final class NewsContentSanitizerTest extends TestCase
{
    public function testItKeepsAllowlistedMarkupAndRemovesExecutableContent(): void
    {
        $sanitizer = new NewsContentSanitizer(dirname(__DIR__, 2) . '/storage/cache/htmlpurifier-tests');
        $html = '<h2 onclick="alert(1)">Title</h2><script>alert(1)</script>'
            . '<img src=x onerror=alert(2)><p><strong>Safe</strong> '
            . '<a href="javascript:alert(3)" target="_blank">bad</a>'
            . '<a href="https://example.com">good</a></p>';

        $result = $sanitizer->sanitize($html);

        self::assertStringContainsString('<h2>Title</h2>', $result);
        self::assertStringContainsString('<strong>Safe</strong>', $result);
        self::assertStringContainsString('href="https://example.com"', $result);
        self::assertStringNotContainsStringIgnoringCase('<script', $result);
        self::assertStringNotContainsStringIgnoringCase('javascript:', $result);
        self::assertStringNotContainsStringIgnoringCase('onerror', $result);
        self::assertStringNotContainsStringIgnoringCase('onclick', $result);
        self::assertStringNotContainsStringIgnoringCase('target=', $result);
    }
}
