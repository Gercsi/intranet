<?php

declare(strict_types=1);

namespace Intranet\Core\Error;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\View\ViewRenderer;
use Psr\Log\LoggerInterface;
use Throwable;

final class ErrorHandler
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ViewRenderer $views,
        private readonly bool $debug,
    ) {
    }

    public function handle(Throwable $exception, Request $request, string $requestId): Response
    {
        $this->logger->error('Unhandled application exception', [
            'exception' => $exception,
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => $request->path(),
        ]);
        $details = $this->debug ? $exception->getMessage() : null;
        return Response::html($this->views->render('errors/500', compact('requestId', 'details'), 'layouts/minimal'), 500);
    }
}
