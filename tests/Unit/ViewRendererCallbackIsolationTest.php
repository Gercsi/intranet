<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;
use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Security\Escaper;
use Intranet\Core\View\ViewRenderer;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySessionStore;

final class ViewRendererCallbackIsolationTest extends TestCase
{
    public function testViewLocalVariableCannotOverwriteLayoutTranslationCallback(): void
    {
        $directory = sys_get_temp_dir() . '/intranet-view-' . bin2hex(random_bytes(5));
        mkdir($directory);
        file_put_contents($directory . '/page.php', '<?php $t = [["resource type"]]; ?>booking form');
        file_put_contents($directory . '/layout.php', '<title><?= $e($t("app.name")) ?></title><?= $content ?>');

        try {
            $session = new ArraySessionStore();
            $translator = new Translator(dirname(__DIR__, 2) . '/resources/lang', $session);
            $renderer = new ViewRenderer($directory, new Escaper(), $translator, new UrlGenerator(''), new CsrfTokenManager($session), new AuthContext());

            $html = $renderer->render('page', [], 'layout');

            self::assertStringContainsString('<title>Vállalati intranet</title>', $html);
            self::assertStringContainsString('booking form', $html);
        } finally {
            @unlink($directory . '/page.php');
            @unlink($directory . '/layout.php');
            @rmdir($directory);
        }
    }
}
