<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use function FastRoute\simpleDispatcher;

final class Router implements RequestHandlerInterface
{
    /** @var list<array{0: string, 1: string, 2: RouteDefinition}> */
    private array $routes = [];

    /** @param callable(Request): Response $handler @param list<MiddlewareInterface> $middleware */
    public function add(string $method, string $path, callable $handler, array $middleware = []): void
    {
        $this->routes[] = [strtoupper($method), $path, new RouteDefinition($handler, $middleware)];
    }

    public function handle(Request $request): Response
    {
        $dispatcher = simpleDispatcher(function (RouteCollector $collector): void {
            foreach ($this->routes as [$method, $path, $definition]) {
                $collector->addRoute($method, $path, $definition);
            }
        });
        $match = $dispatcher->dispatch($request->method(), $request->path());
        if ($match[0] === Dispatcher::NOT_FOUND) {
            return Response::html('<h1>404</h1>', 404);
        }
        if ($match[0] === Dispatcher::METHOD_NOT_ALLOWED) {
            return (new Response('', 405, ['Allow' => implode(', ', $match[1])]))->withHeader('Content-Type', 'text/plain; charset=UTF-8');
        }

        /** @var RouteDefinition $definition */
        $definition = $match[1];
        $request = $request->withAttribute('route_vars', $match[2]);
        $destination = new class($definition->handler) implements RequestHandlerInterface {
            public function __construct(private readonly mixed $handler) {}
            public function handle(Request $request): Response { return ($this->handler)($request); }
        };
        return (new MiddlewarePipeline($definition->middleware, $destination))->handle($request);
    }
}
