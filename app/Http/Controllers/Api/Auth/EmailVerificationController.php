<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function verify(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) { // NOSONAR: Laravel VerifyEmail uses sha1; route uses HMAC-SHA256 signed middleware
            return response()->json(['message' => 'رابط التفعيل غير صالح.'], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            if ($user instanceof MustVerifyEmail) {
                event(new Verified($user));
            }
        }

        return response()->json(['status' => 'verified', 'message' => 'تم تأكيد البريد الإلكتروني بنجاح.']);
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['status' => 'already_verified', 'message' => 'البريد الإلكتروني مؤكد بالفعل.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['status' => 'sent', 'message' => 'تم إرسال رابط التفعيل إلى بريدك الإلكتروني.']);
    }
}
