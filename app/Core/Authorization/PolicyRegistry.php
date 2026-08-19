<?php

declare(strict_types=1);

namespace Intranet\Core\Authorization;

use Intranet\Core\Auth\UserIdentity;
use RuntimeException;

final class PolicyRegistry
{
    /** @var array<string, PolicyInterface> */
    private array $policies = [];

    /** @param iterable<PolicyInterface> $policies */
    public function __construct(iterable $policies = [])
    {
        foreach ($policies as $policy) {
            $this->policies[$policy->resourceType()] = $policy;
        }
    }

    public function allows(UserIdentity $user, string $action, object $resource): bool
    {
        $type = $resource::class;
        if (!isset($this->policies[$type])) {
            throw new RuntimeException("No authorization policy registered for {$type}");
        }
        return $this->policies[$type]->allows($user, $action, $resource);
    }
}
