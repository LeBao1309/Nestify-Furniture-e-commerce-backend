<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AuditLogService
{
    public function list(?string $entityType, int $perPage = 50): LengthAwarePaginator
    {
        return AuditLog::with('user')
            ->when($entityType, fn ($q) => $q->where('entity_type', $entityType))
            ->latest()
            ->paginate($perPage);
    }
}
