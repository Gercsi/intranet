<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FormLabelsAssetTest extends TestCase
{
    public function testUnlabelledControlsReceiveVisibleAssociatedLabelsAndHelp(): void
    {
        $root=dirname(__DIR__,2);$script=file_get_contents($root.'/public/assets/js/form-labels.js');$layout=file_get_contents($root.'/resources/views/layouts/app.php');
        self::assertIsString($script);self::assertStringContainsString("label.htmlFor = control.id",$script);self::assertStringContainsString("control.before(label)",$script);self::assertStringContainsString("validation_rules: 'Validációs szabályok'",$script);self::assertStringContainsString("aria-describedby",$script);self::assertIsString($layout);self::assertStringContainsString('/assets/js/form-labels.js',$layout);
    }
}
