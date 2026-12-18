<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * "Forgot password": email a one-time reset link, then set a new password with it.
 * Works for every role. Archived accounts are not found (soft-deleted users are excluded).
 */
class PasswordResetController extends Controller
{
    /**
     * Sends the reset link. The answer is the same whether or not the email has an account,
     * so this cannot be used to find out who is registered.
     */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::sendResetLink(['email' => strtolower(trim($data['email']))]);

        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return response()->json([
            'message' => "If an account uses this email, a link to reset the password is on its way. It expires in {$minutes} minutes.",
        ]);
    }

    /** Sets the new password and signs the account out everywhere. */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);
        $data['email'] = strtolower(trim($data['email']));

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password])->save(); // hashed by the model cast
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => $status === Password::RESET_THROTTLED
                    ? 'Please wait a moment before trying again.'
                    : 'This reset link is invalid or has expired. Please ask for a new one.',
            ]);
        }

        return response()->json(['message' => 'Your password has been changed. You can now log in with it.']);
    }
}
