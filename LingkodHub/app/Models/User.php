<?php

namespace App\Models;

use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'profile_photo',
        'role',
        'status',
        'status_reason',
        'status_changed_at',
        'status_changed_by',
        'email_notifications',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_notifications' => 'boolean',
            'password' => 'hashed',
            'status_changed_at' => 'datetime',
        ];
    }

    /** The "forgot password" email, with a link to the website's reset page. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * The "confirm your email" link (sent when signing up and after changing the email). Use
     * App\Services\EmailVerification::send(), which doesn't fail the request when the mail server is down.
     */
    public function sendEmailVerificationNotification(string $reason = VerifyEmailNotification::RESEND): void
    {
        $this->notify(new VerifyEmailNotification($reason));
    }

    /**
     * Whether notification emails (bookings, payments...) may go to this account: the switch is on, the address was
     * confirmed (an unconfirmed address may be a typo, someone else's inbox) and the account is active.
     */
    public function wantsNotificationEmails(): bool
    {
        return $this->email_notifications !== false && $this->hasVerifiedEmail() && $this->status === 'active';
    }

    /** The admin who last suspended, reactivated, archived or restored this account. */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by')->withTrashed();
    }

    /**
     * Whether the account can use one side of LingkodHub: 'resident' (book services), 'provider' (offer them) or
     * 'admin'. One account can have both the resident and the provider side (like a shopper who also sells): a side
     * exists once its profile does. `role` is the side the account signed up with, and admins have no other side.
     */
    public function hasSide(string $side): bool
    {
        return match ($side) {
            'admin' => $this->role === 'admin',
            'resident' => $this->role !== 'admin' && $this->residentProfile !== null,
            'provider' => $this->role !== 'admin' && $this->providerProfile !== null,
            default => false,
        };
    }

    /** @return list<string> the sides this account has, the one it signed up with first */
    public function sides(): array
    {
        if ($this->role === 'admin') {
            return ['admin'];
        }
        $sides = array_values(array_filter(['resident', 'provider'], fn ($side) => $this->hasSide($side)));
        usort($sides, fn ($a, $b) => ($b === $this->role) <=> ($a === $this->role));

        return $sides;
    }

    public function hasBothSides(): bool
    {
        return $this->hasSide('resident') && $this->hasSide('provider');
    }

    public function residentProfile(): HasOne
    {
        return $this->hasOne(ResidentProfile::class);
    }

    public function providerProfile(): HasOne
    {
        return $this->hasOne(ProviderProfile::class);
    }
}
