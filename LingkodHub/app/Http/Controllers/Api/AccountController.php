<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Notifications\VerifyEmailNotification;
use App\Services\EmailVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Login details, for every role. Both changes need the current password, so someone at an
 * unlocked computer can't take the account over.
 */
class AccountController extends Controller
{
    /** Changes the login email. The new address must be confirmed again (a link is sent to it). */
    public function updateEmail(Request $request, EmailVerification $verification): JsonResponse
    {
        $user = $request->user();
        $request->merge(['email' => is_string($request->email) ? strtolower(trim($request->email)) : $request->email]);
        $data = $request->validate([
            // unique() also counts archived users, matching the database constraint.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'string'],
        ], [
            'email.unique' => 'Another account already uses this email.',
            'current_password.required' => 'Enter your current password.',
        ]);
        $this->checkPassword($user, $data['current_password']);

        if ($data['email'] === $user->email) {
            throw ValidationException::withMessages(['email' => 'This is already your email.']);
        }
        $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
        $sent = $verification->send($user, VerifyEmailNotification::CHANGED);

        return response()->json([
            'user' => new UserResource($user),
            'message' => "Email changed. Log in with {$data['email']} from now on. "
                .($sent ? 'We sent a link there: please open it to confirm the new address.'
                    : 'We could not send the confirmation link just now: use "Resend link" at the top of the page.'),
        ]);
    }

    /** The switch for notification emails (bookings, payments...). Verification and password emails always go out. */
    public function updateEmailNotifications(Request $request): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $user = $request->user();
        $user->update(['email_notifications' => $data['enabled']]);

        return response()->json([
            'user' => new UserResource($user),
            'message' => $data['enabled']
                ? 'Email notifications are on.'
                : 'Email notifications are off. You still get notifications here in LingkodHub.',
        ]);
    }

    /** Changes the password and signs out every other device (their tokens are deleted). */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.required' => 'Enter your current password.',
            'password.confirmed' => 'The new passwords do not match.',
        ]);
        $this->checkPassword($user, $data['current_password']);

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a password different from your current one.']);
        }
        $user->update(['password' => $data['password']]); // hashed by the model cast

        $current = $user->currentAccessToken();
        $signedOut = $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($current->getKey()))
            ->delete();

        return response()->json([
            'message' => $signedOut > 0
                ? 'Password changed. You were signed out on your other devices.'
                : 'Password changed.',
        ]);
    }

    private function checkPassword($user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not correct.']);
        }
    }
}
