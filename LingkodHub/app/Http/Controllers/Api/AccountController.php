<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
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
    public function updateEmail(Request $request): JsonResponse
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
        $user->update(['email' => $data['email']]);

        return response()->json([
            'user' => new UserResource($user),
            'message' => "Email changed. Log in with {$data['email']} from now on.",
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
