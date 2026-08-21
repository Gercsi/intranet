<?php

declare(strict_types=1);

namespace Intranet\Core\Http\Middleware;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\MiddlewareInterface;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;

final class PasswordChangeRequiredMiddleware implements MiddlewareInterface
{
    private const ALLOWED_PATHS = ['/password/change', '/logout'];

    public function __construct(private readonly AuthContext $auth, private readonly UrlGenerator $urls)
    {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $user = $this->auth->user();
        if ($user !== null && $user->mustChangePassword && !in_array($request->path(), self::ALLOWED_PATHS, true)) {
            return Response::redirect($this->urls->to('/password/change'));
        }

        return $handler->handle($request);
    }
}
