<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

final class RouteDefinition
{
    /** @param callable(Request): Response $handler @param list<MiddlewareInterface> $middleware */
    public function __construct(
        public readonly mixed $handler,
        public readonly array $middleware = [],
    ) {
    }
}
