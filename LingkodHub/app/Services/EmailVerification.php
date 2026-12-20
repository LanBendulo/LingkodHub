<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Throwable;

/** Sends the "confirm your email" link without failing the request if the mail server is down. */
class EmailVerification
{
    /**
     * True when the email went out. On failure the error is logged and the user can press "Resend link" later.
     * $reason: VerifyEmailNotification::SIGNUP, CHANGED or RESEND (changes the wording).
     */
    public function send(User $user, string $reason = VerifyEmailNotification::RESEND): bool
    {
        try {
            $user->sendEmailVerificationNotification($reason);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
