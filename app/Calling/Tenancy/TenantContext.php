<?php

namespace App\Calling\Tenancy;

use Closure;

/**
 * The tenant (team) the current request or job acts for. Tenant-owned models
 * filter on it automatically (see BelongsToTenant). HTTP requests set it in
 * middleware; jobs and commands set it explicitly with run().
 */
class TenantContext
{
    private ?int $teamId = null;

    public function set(?int $teamId): void
    {
        $this->teamId = $teamId;
    }

    public function id(): ?int
    {
        return $this->teamId;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int $teamId, Closure $callback): mixed
    {
        $previous = $this->teamId;
        $this->teamId = $teamId;

        try {
            return $callback();
        } finally {
            $this->teamId = $previous;
        }
    }
}
