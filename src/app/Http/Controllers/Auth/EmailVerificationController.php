<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EmailVerificationController extends Controller
{
    public function verify(Request $request): JsonResponse
    {
        // id + hash come from the verification link's query string, posted by the
        // SPA verify page in the request body (mirrors the reset-password flow).
        $validated = $request->validate([
            'id'   => ['required'],
            'hash' => ['required', 'string'],
        ]);

        $user = User::findOrFail($validated['id']);

        if (! hash_equals(sha1($user->email), $validated['hash'])) {
            return response()->json([
                'error' => ['code' => 'INVALID_LINK', 'message' => 'Link xác thực không hợp lệ.'],
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return response()->json([
            'data' => ['message' => 'Email xác thực thành công.'],
        ]);
    }

    /**
     * Resend the verification email to the authenticated user (no-op if already
     * verified). Throttled at the route level.
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'data' => ['message' => 'Đã gửi lại email xác thực (nếu tài khoản chưa xác thực).'],
        ]);
    }
}
