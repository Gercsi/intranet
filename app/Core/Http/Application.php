<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

use Intranet\Core\Auth\SessionAuthenticator;
use Intranet\Core\Error\ErrorHandler;
use Intranet\Core\Session\SecureSessionManager;

final class Application
{
    /** @param list<MiddlewareInterface> $middleware */
    public function __construct(
        private readonly Router $router,
        private readonly array $middleware,
        private readonly SecureSessionManager $sessions,
        private readonly SessionAuthenticator $authenticator,
        private readonly ErrorHandler $errors,
    ) {
    }

    public function handle(Request $request): Response
    {
        $requestId = $this->uuid();
        try {
            $this->sessions->start();
            $this->authenticator->restore();
            $request = $request->withAttribute('request_id', $requestId);
            return (new MiddlewarePipeline($this->middleware, $this->router))->handle($request)
                ->withHeader('X-Request-Id', $requestId);
        } catch (\Throwable $exception) {
            return $this->errors->handle($exception, $request, $requestId)
                ->withHeader('X-Request-Id', $requestId);
        }
    }

    public function run(Request $request): void
    {
        $this->handle($request)->send();
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
