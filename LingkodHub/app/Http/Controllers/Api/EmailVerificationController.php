<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\EmailVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Email verification. The link in the email opens the website's /verify-email page, which posts the signed values
 * here: it works without signing in (people often open the email on their phone), the signature proves it came from
 * the email. Signing up and changing the email send the link; "Resend link" sends a new one.
 */
class EmailVerificationController extends Controller
{
    private const BAD_LINK = 'This link is not valid any more (it may have expired, or the email was changed since). '
        .'Sign in and press "Resend link" to get a new one.';

    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        if (! $request->hasValidRelativeSignature()) {
            return response()->json(['message' => self::BAD_LINK, 'code' => 'invalid-link'], 403);
        }
        $user = User::find($id);
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->json(['message' => self::BAD_LINK, 'code' => 'invalid-link'], 403);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email was already confirmed.', 'email' => $user->email]);
        }
        $user->markEmailAsVerified();

        return response()->json(['message' => 'Email confirmed. Thank you!', 'email' => $user->email]);
    }

    public function resend(Request $request, EmailVerification $verification): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already confirmed.', 'user' => new UserResource($user)]);
        }
        if (! $verification->send($user)) {
            return response()->json(['message' => "We couldn't send the email right now. Please try again in a few minutes."], 503);
        }

        return response()->json(['message' => "We sent a new link to {$user->email}. It works for 24 hours."]);
    }
}
