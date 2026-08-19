<?php

declare(strict_types=1);

namespace Intranet\Core\Http\Middleware;

use Intranet\Core\Http\MiddlewareInterface;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;
use Intranet\Core\Security\CsrfTokenManager;

final class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly CsrfTokenManager $tokens)
    {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $handler->handle($request);
        }
        $token = $request->header('x-csrf-token') ?? $request->input('_csrf');
        if (!is_string($token) || !$this->tokens->isValid($token)) {
            return Response::json(['error' => 'Invalid CSRF token.'], 419);
        }
        return $handler->handle($request);
    }
}
