<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditLogService $service) {}

    public function index(Request $request): JsonResponse
    {
        $logs = $this->service->list(
            $request->query('entity_type'),
            $request->query('action'),
        );

        return response()->json([
            'data' => AuditLogResource::collection($logs->items()),
            'meta' => [
                'pagination' => [
                    'total'     => $logs->total(),
                    'page'      => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                    'per_page'  => $logs->perPage(),
                ],
            ],
        ]);
    }
}
