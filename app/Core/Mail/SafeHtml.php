<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

final readonly class SafeHtml
{
    public function __construct(public string $value) {}
}
