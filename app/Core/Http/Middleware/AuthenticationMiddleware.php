<?php

declare(strict_types=1);

namespace Intranet\Core\Http\Middleware;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\MiddlewareInterface;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;

final class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly AuthContext $auth, private readonly UrlGenerator $urls)
    {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        return $this->auth->check() ? $handler->handle($request) : Response::redirect($this->urls->to('/login'));
    }
}
