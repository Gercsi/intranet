<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

interface RequestHandlerInterface
{
    public function handle(Request $request): Response;
}
