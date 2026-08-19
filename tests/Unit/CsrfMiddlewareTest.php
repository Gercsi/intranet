<?php

declare(strict_types=1);

namespace Tests\Unit;

use Intranet\Core\Http\Middleware\CsrfMiddleware;
use Intranet\Core\Http\Request;
use Intranet\Core\Security\CsrfTokenManager;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySessionStore;
use Tests\Support\CallbackHandler;

final class CsrfMiddlewareTest extends TestCase
{
    public function testStateChangingRequestWithoutTokenIsRejected(): void
    {
        $handler = new CallbackHandler();
        $response = (new CsrfMiddleware(new CsrfTokenManager(new ArraySessionStore())))->process(new Request('POST', '/change'), $handler);
        self::assertSame(419, $response->status());
        self::assertFalse($handler->called);
    }

    public function testValidTokenAllowsRequest(): void
    {
        $store = new ArraySessionStore();
        $tokens = new CsrfTokenManager($store);
        $handler = new CallbackHandler();
        $response = (new CsrfMiddleware($tokens))->process(new Request('POST', '/change', body: ['_csrf' => $tokens->token()]), $handler);
        self::assertSame(200, $response->status());
        self::assertTrue($handler->called);
    }
}
