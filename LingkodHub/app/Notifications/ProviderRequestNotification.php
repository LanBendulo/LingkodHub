<?php

namespace App\Notifications;

use App\Models\ProviderRequest;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/**
 * Provider requests (new business name, new service). Admins hear about new requests; the provider hears
 * the answer. $price is the price the provider got for an approved service.
 */
class ProviderRequestNotification extends AppNotification
{
    public function __construct(public ProviderRequest $request, public ?float $price = null)
    {
        $this->request->loadMissing(['provider', 'service']);
    }

    protected function emailed(): bool
    {
        return true;
    }

    public static function toAdmins(ProviderRequest $request): void
    {
        $admins = User::query()->where('role', 'admin')->where('status', 'active')->get();
        Notification::send($admins, new self($request));
    }

    protected function payload(User $notifiable): array
    {
        return $notifiable->role === 'admin' ? $this->forAdmin() : $this->forProvider();
    }

    private function forAdmin(): array
    {
        $r = $this->request;
        $business = $r->provider->business_name;
        $isName = $r->type === ProviderRequest::TYPE_NAME;

        return [
            'kind' => 'provider-request.submitted',
            'title' => $isName ? 'Business name change requested' : 'New service suggested',
            'message' => $isName
                ? sprintf('%s wants to be called "%s".', $business, $r->details['requestedName'])
                : sprintf('%s suggested adding %s to the catalogue.', $business, $r->details['name']),
            'link' => '/admin/requests',
            'icon' => $isName ? 'bi-pencil-square' : 'bi-plus-square',
            'tone' => 'info',
        ];
    }

    private function forProvider(): array
    {
        $r = $this->request;
        $isName = $r->type === ProviderRequest::TYPE_NAME;
        $approved = $r->status === ProviderRequest::APPROVED;
        $note = $r->admin_note ? ' Note from LingkodHub: '.$r->admin_note : '';

        if (! $approved) {
            return [
                'kind' => 'provider-request.declined',
                'title' => $isName ? 'Name change not approved' : 'Service suggestion not approved',
                'message' => sprintf('LingkodHub did not approve %s.%s', $r->title(), $note),
                'link' => $isName ? '/provider/profile' : '/provider/services',
                'icon' => 'bi-x-circle',
                'tone' => 'danger',
            ];
        }

        if ($isName) {
            return [
                'kind' => 'provider-request.approved',
                'title' => 'Business name changed',
                'message' => sprintf('You are now "%s". Residents see the new name on your page and on bookings still under way.%s',
                    $r->details['requestedName'], $note),
                'link' => '/provider/profile',
                'icon' => 'bi-check-circle',
                'tone' => 'success',
            ];
        }

        $service = $r->service;
        $asked = (float) $r->details['price'];
        $moved = $this->price !== null && abs($this->price - $asked) > 0.005;

        return [
            'kind' => 'provider-request.approved',
            'title' => 'New service added',
            'message' => sprintf('%s is now in the catalogue and on your services at ₱%s%s. Residents can book it now.%s',
                $service?->name ?? $r->details['name'], number_format((float) $this->price),
                $moved ? ' (the closest price inside the allowed range; you can change it)' : '', $note),
            'link' => '/provider/services',
            'icon' => 'bi-check-circle',
            'tone' => 'success',
        ];
    }
}
