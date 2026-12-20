<?php

namespace App\Notifications;

use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Provider verification: admins hear about new applications,
 * providers hear whether they were approved or rejected.
 */
class ProviderApplicationNotification extends AppNotification
{
    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public function __construct(public ProviderProfile $provider, public string $event, public ?string $remarks = null)
    {
        $this->provider->loadMissing('user');
    }

    protected function emailed(): bool
    {
        return true;
    }

    /** New application: tell every active admin. */
    public static function toAdmins(ProviderProfile $provider): void
    {
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();
        Notification::send($admins, new self($provider, self::SUBMITTED));
    }

    protected function payload(User $notifiable): array
    {
        $business = $this->provider->business_name;
        $owner = trim($this->provider->user?->first_name.' '.$this->provider->user?->last_name);

        [$title, $message, $link, $icon, $tone] = match ($this->event) {
            self::SUBMITTED => ['New provider application',
                "{$business} ({$owner}) applied to offer services and is waiting for review.", '/admin/providers', 'bi-person-badge', 'warning'],
            self::APPROVED => ['Your application was approved',
                "{$business} is now verified. Residents can find and book your services.", '/provider/dashboard', 'bi-patch-check-fill', 'success'],
            self::REJECTED => ['Your application was not approved',
                "{$business} was not approved.".($this->remarks ? " Reason: {$this->remarks}" : ''), '/provider/profile', 'bi-x-octagon', 'danger'],
            default => throw new InvalidArgumentException("Unknown application event {$this->event}."),
        };

        return [
            'kind' => "provider.{$this->event}",
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'icon' => $icon,
            'tone' => $tone,
            'providerId' => $this->provider->id,
        ];
    }
}
