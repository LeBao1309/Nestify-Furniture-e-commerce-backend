<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Thrown by {@see \App\Services\RoleService::delete()} when the role is still
 * assigned to at least one user. Controller-agnostic — rendered to 409 in
 * bootstrap/app.php (mirrors the global-render style used for the other
 * domain "in use" / conflict exceptions there, e.g. VoucherExhaustedException,
 * OrderAlreadyPaidException).
 */
class RoleInUseException extends \RuntimeException
{
    public function __construct(public readonly int $usageCount)
    {
        parent::__construct("Role is assigned to {$usageCount} user(s).");
    }
}
