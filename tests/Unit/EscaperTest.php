<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Security\Escaper;
use PHPUnit\Framework\TestCase;

final class EscaperTest extends TestCase
{
    public function testItEscapesHtmlAndQuotes(): void
    {
        self::assertSame('&lt;script&gt;&quot;x&quot;&lt;/script&gt;', (new Escaper())->html('<script>"x"</script>'));
    }
}
