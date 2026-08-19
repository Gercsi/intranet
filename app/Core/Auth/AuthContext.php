<?php

declare(strict_types=1);

namespace Intranet\Core\Auth;

final class AuthContext
{
    private ?UserIdentity $user = null;
    public function user(): ?UserIdentity { return $this->user; }
    public function setUser(?UserIdentity $user): void { $this->user = $user; }
    public function check(): bool { return $this->user instanceof UserIdentity; }
    public function id(): ?int { return $this->user?->id; }
}
