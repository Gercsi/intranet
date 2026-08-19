<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

use RuntimeException;

final class MiddlewarePipeline implements RequestHandlerInterface
{
    /** @param list<MiddlewareInterface> $middleware */
    public function __construct(
        private readonly array $middleware,
        private readonly RequestHandlerInterface $destination,
        private int $index = 0,
    ) {
    }

    public function handle(Request $request): Response
    {
        if (!isset($this->middleware[$this->index])) {
            return $this->destination->handle($request);
        }
        $middleware = $this->middleware[$this->index];
        if (!$middleware instanceof MiddlewareInterface) {
            throw new RuntimeException('Invalid middleware in pipeline.');
        }
        $next = new self($this->middleware, $this->destination, $this->index + 1);
        return $middleware->process($request, $next);
    }
}
