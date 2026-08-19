<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class NewsEditorAssetTest extends TestCase
{
    public function testRichTextSourceIsSynchronizedBeforeNativeFormValidation(): void
    {
        $root = dirname(__DIR__, 2);
        $script = file_get_contents($root . '/public/assets/js/news-editor.js');
        $view = file_get_contents($root . '/resources/views/admin/news/form.php');

        self::assertIsString($script);
        self::assertStringContainsString("editor.addEventListener('input', synchronize)", $script);
        self::assertIsString($view);
        self::assertDoesNotMatchRegularExpression('/<textarea[^>]+name="body"[^>]+required/', $view);
    }
}
