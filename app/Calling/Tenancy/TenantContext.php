<?php

namespace App\Calling\Tenancy;

use Closure;
use Throwable;
use WeakMap;

/**
 * The tenant (team) the current request or job acts for. Tenant-owned models
 * filter on it automatically (see BelongsToTenant). HTTP requests set it in
 * middleware; jobs and commands set it explicitly with run().
 */
class TenantContext
{
    /** @var WeakMap<Throwable, int>|null the tenant each failure happened for, kept after its work was left */
    private static ?WeakMap $failures = null;

    private ?int $teamId = null;

    public function set(?int $teamId): void
    {
        $this->teamId = $teamId;
    }

    public function id(): ?int
    {
        return $this->teamId;
    }

    public static function teamOf(Throwable $e): ?int
    {
        return self::$failures[$e] ?? null;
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
        } catch (Throwable $e) {
            self::$failures ??= new WeakMap;
            self::$failures[$e] ??= $teamId;

            throw $e;
        } finally {
            $this->teamId = $previous;
        }
    }
}
