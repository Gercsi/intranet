<?php

declare(strict_types=1);

namespace Tests\Support;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\RequestHandlerInterface;
use Intranet\Core\Http\Response;

final class CallbackHandler implements RequestHandlerInterface
{
    public bool $called = false;
    public function handle(Request $request): Response
    {
        $this->called = true;
        return Response::html('ok');
    }
}
