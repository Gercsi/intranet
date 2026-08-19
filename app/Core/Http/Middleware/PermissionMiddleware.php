<?php

declare(strict_types=1);

namespace Intranet\Core\Http\Middleware;

use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Core\Http\MiddlewareInterface;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;

final class PermissionMiddleware implements MiddlewareInterface
{
    /** @param callable(Request): ?PermissionScope|null $scopeResolver */
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly string $permission,
        private readonly mixed $scopeResolver = null,
    ) {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $scope = is_callable($this->scopeResolver) ? ($this->scopeResolver)($request) : null;
        return $this->authorizer->can($this->permission, $scope)
            ? $handler->handle($request)
            : Response::html('<h1>403</h1>', 403);
    }
}
