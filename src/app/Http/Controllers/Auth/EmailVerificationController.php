<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EmailVerificationController extends Controller
{
    public function verify(Request $request): JsonResponse
    {
        // id + expires + signature come from the verification link's query string,
        // posted by the SPA verify page in the request body. The signature is an
        // HMAC (keyed by APP_KEY) binding id+email+expires, so it can't be forged
        // from a known email and stops working past `expires`.
        $validated = $request->validate([
            'id'        => ['required'],
            'expires'   => ['required'],
            'signature' => ['required', 'string'],
        ]);

        $user = User::findOrFail($validated['id']);

        if ((int) $validated['expires'] < now()->timestamp) {
            return response()->json([
                'error' => ['code' => 'LINK_EXPIRED', 'message' => 'Link xác thực đã hết hạn. Vui lòng yêu cầu gửi lại.'],
            ], 403);
        }

        $expected = VerifyEmailNotification::signature(
            $user->getKey(),
            $user->getEmailForVerification(),
            (int) $validated['expires'],
        );

        if (! hash_equals($expected, $validated['signature'])) {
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
