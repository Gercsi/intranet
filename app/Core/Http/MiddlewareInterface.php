<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

interface MiddlewareInterface
{
    public function process(Request $request, RequestHandlerInterface $handler): Response;
}
