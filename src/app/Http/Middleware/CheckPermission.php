<?php
namespace App\Http\Middleware;
use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Vui lòng đăng nhập.'
                ]
            ], 401);
        }

        if (!$user->can($permission)) {
            $this->logDenied($request, $user, $permission);

            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Bạn không có quyền thực hiện thao tác này.'
                ]
            ], 403);
        }

        return $next($request);
    }

    /**
     * Ghi lại lần bị chặn 403 vào audit trail. Audit là phụ trợ:
     * lỗi ghi KHÔNG được làm hỏng phản hồi 403 nên bọc try/catch.
     */
    private function logDenied(Request $request, $user, string $permission): void
    {
        try {
            AuditLog::create([
                'user_id'     => $user->id,
                'action'      => 'access.denied',
                'entity_type' => null,
                'entity_id'   => null,
                'old_values'  => null,
                'new_values'  => [
                    'permission' => $permission,
                    'method'     => $request->method(),
                    'path'       => $request->path(),
                ],
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Không ghi được audit access.denied', ['error' => $e->getMessage()]);
        }
    }
}
