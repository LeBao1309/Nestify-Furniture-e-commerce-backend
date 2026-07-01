<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AuditLogService
{
    /** Sự kiện hành vi khách hàng — KHÔNG thuộc audit trail quản trị. */
    private const BEHAVIORAL_ACTIONS = [RecentlyViewedService::VIEW_ACTION];

    public function list(?string $entityType, int $perPage = 50): LengthAwarePaginator
    {
        return AuditLog::with('user')
            ->whereNotIn('action', self::BEHAVIORAL_ACTIONS)
            ->when($entityType, fn ($q) => $q->where('entity_type', $entityType))
            ->latest()
            ->paginate($perPage);
    }
}
