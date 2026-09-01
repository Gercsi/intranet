<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class NewsletterAdminUxTest extends TestCase
{
    public function testResponsiveRankingHelpForceTestAndPreviewControlsArePresent():void{$root=dirname(__DIR__,2);$form=(string)file_get_contents($root.'/resources/views/admin/newsletters/form.php');$layout=(string)file_get_contents($root.'/resources/views/layouts/app.php');self::assertStringContainsString('col-12 col-sm-6 col-lg-4',$form);self::assertStringContainsString('newsletter-help',$form);self::assertStringContainsString('/force-test',$form);self::assertStringContainsString('viewport=desktop',$form);self::assertStringContainsString('viewport=mobile',$form);self::assertStringContainsString('target="_blank"',$form);self::assertStringContainsString('ACE minta betöltése',$form);self::assertStringContainsString("'type'=>'hero_news'",$form);self::assertStringContainsString("'type'=>'two_column_news'",$form);self::assertStringContainsString('newsletter-live-workspace',$form);self::assertStringContainsString('col-12 col-xl-6',$form);self::assertStringContainsString('newsletter-live-preview-frame',$form);self::assertStringContainsString('/admin/newsletters/preview-live',$form);self::assertStringNotContainsString('<script>',$form);self::assertStringContainsString('newsletter-editor.js',$layout);}
}
