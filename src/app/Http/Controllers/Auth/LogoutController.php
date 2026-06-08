<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LogoutController extends Controller
{
    public function destroy(Request $request, AuthService $service): JsonResponse
    {
        $service->logout($request->user());
        return response()->json(null, 204);
    }
}
