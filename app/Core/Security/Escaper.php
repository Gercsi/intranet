<?php

declare(strict_types=1);

namespace Intranet\Core\Security;

final class Escaper
{
    public function html(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
