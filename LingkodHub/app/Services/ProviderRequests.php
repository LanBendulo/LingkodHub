<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\ProviderRequest;
use App\Models\Service;
use App\Models\User;
use App\Notifications\ProviderRequestNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Provider requests: a new business name or a service for the catalogue. Providers ask and may withdraw
 * while the request is waiting; an admin approves or declines it. Each step notifies the other side.
 */
class ProviderRequests
{
    public function askForName(ProviderProfile $provider, string $name, ?string $reason): ProviderRequest
    {
        $this->ensureApproved($provider);
        $name = self::cleanName($name);

        if ($open = $provider->requests()->where('type', ProviderRequest::TYPE_NAME)->where('status', ProviderRequest::PENDING)->first()) {
            abort(409, 'You already asked to change your name to "'.$open->details['requestedName'].'". Wait for LingkodHub\'s answer, or withdraw that request first.');
        }
        if ($until = $this->nameWaitUntil($provider)) {
            abort(409, sprintf('You changed your business name on %s. You can ask for another change from %s.',
                $provider->business_name_changed_at->timezone(Booking::TIMEZONE)->format('M j, Y'), $until->timezone(Booking::TIMEZONE)->format('M j, Y')));
        }
        if (mb_strtolower($name) === mb_strtolower($provider->business_name)) {
            throw ValidationException::withMessages(['name' => 'That is already your business name.']);
        }
        $this->ensureNameFree($name, $provider);

        $request = $provider->requests()->create([
            'type' => ProviderRequest::TYPE_NAME,
            'details' => ['currentName' => $provider->business_name, 'requestedName' => $name],
            'reason' => $reason,
        ]);
        ProviderRequestNotification::toAdmins($request);

        return $request;
    }

    /** @param array{category_id: int, name: string, description: string, pricing: string, price_unit: ?string, price: float, duration_from: int, duration_to: int} $data */
    public function suggestService(ProviderProfile $provider, array $data, ?string $reason): ProviderRequest
    {
        $this->ensureApproved($provider);
        $name = self::cleanName($data['name']);

        $open = $provider->requests()->where('type', ProviderRequest::TYPE_SERVICE)->where('status', ProviderRequest::PENDING)->get();
        if ($open->count() >= ProviderRequest::MAX_OPEN_SERVICES) {
            abort(409, sprintf('You already have %d suggestions waiting. Wait for LingkodHub\'s answer before suggesting more.', ProviderRequest::MAX_OPEN_SERVICES));
        }
        if ($open->contains(fn (ProviderRequest $r) => mb_strtolower($r->details['name']) === mb_strtolower($name))) {
            throw ValidationException::withMessages(['name' => "You already suggested {$name}. Wait for LingkodHub's answer."]);
        }
        $this->ensureServiceNameFree($name);

        $request = $provider->requests()->create([
            'type' => ProviderRequest::TYPE_SERVICE,
            'details' => [
                'categoryId' => (int) $data['category_id'],
                'name' => $name,
                'description' => trim($data['description']),
                'pricing' => $data['pricing'],
                'priceUnit' => $data['pricing'] === 'unit' ? mb_strtolower(trim((string) $data['price_unit'])) : null,
                'price' => round((float) $data['price'], 2),
                'durationFrom' => (int) min($data['duration_from'], $data['duration_to']),
                'durationTo' => (int) max($data['duration_from'], $data['duration_to']),
            ],
            'reason' => $reason,
        ]);
        ProviderRequestNotification::toAdmins($request);

        return $request;
    }

    public function withdraw(ProviderRequest $request): void
    {
        DB::transaction(function () use ($request) {
            $locked = $this->lockPending($request, 'This request has already been answered.');
            $locked->update(['status' => ProviderRequest::WITHDRAWN, 'decided_at' => now()]);
        });
    }

    public function approveName(ProviderRequest $request, User $admin, ?string $note): ProviderRequest
    {
        $request = DB::transaction(function () use ($request, $admin, $note) {
            $locked = $this->lockPending($request);
            $provider = ProviderProfile::whereKey($locked->provider_id)->lockForUpdate()->firstOrFail();
            $name = $locked->details['requestedName'];
            $this->ensureNameFree($name, $provider);

            $provider->update([
                'previous_business_name' => $provider->business_name,
                'business_name' => $name,
                'business_name_changed_at' => now(),
            ]);
            // Bookings still under way follow the new name; finished ones keep the name they were made under.
            Booking::query()
                ->whereIn('provider_service_id', $provider->providerServices()->select('id'))
                ->whereNotIn('status', [Booking::STATUS_COMPLETED, ...Booking::CLOSED_STATUSES])
                ->update(['provider_name' => $name]);

            $locked->update($this->decision(ProviderRequest::APPROVED, $admin, $note));

            return $locked;
        });
        $request->provider->user?->notify(new ProviderRequestNotification($request));

        return $request;
    }

    /**
     * Adds the service to the catalogue (everyone can offer it), with the details the admin settled on,
     * and to the asking provider's services at their price, moved inside the allowed range if needed.
     *
     * @param  array<string, mixed>  $service  validated catalogue fields
     * @return array{0: ProviderRequest, 1: float} the request and the price the provider got
     */
    public function approveService(ProviderRequest $request, User $admin, array $service, ?string $note): array
    {
        [$request, $price] = DB::transaction(function () use ($request, $admin, $service, $note) {
            $locked = $this->lockPending($request);
            $this->ensureServiceNameFree($service['name']);

            $created = Service::create($service);
            [$min, $max] = $created->providerPriceRange();
            $price = round(min(max((float) $locked->details['price'], $min), $max), 2);
            $created->providerServices()->create([
                'provider_id' => $locked->provider_id,
                'price' => $price,
                'is_available' => true,
            ]);

            $locked->update([...$this->decision(ProviderRequest::APPROVED, $admin, $note), 'service_id' => $created->id]);

            return [$locked, $price];
        });
        $request->provider->user?->notify(new ProviderRequestNotification($request, $price));

        return [$request, $price];
    }

    public function decline(ProviderRequest $request, User $admin, string $note): ProviderRequest
    {
        $request = DB::transaction(function () use ($request, $admin, $note) {
            $locked = $this->lockPending($request);
            $locked->update($this->decision(ProviderRequest::DECLINED, $admin, $note));

            return $locked;
        });
        $request->provider->user?->notify(new ProviderRequestNotification($request));

        return $request;
    }

    /** When the provider may ask for another name change, or null if they can now. */
    public function nameWaitUntil(ProviderProfile $provider): ?\Illuminate\Support\Carbon
    {
        $until = $provider->business_name_changed_at?->copy()->addDays(ProviderRequest::NAME_WAIT_DAYS);

        return $until && $until->isFuture() ? $until : null;
    }

    public static function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    private function decision(string $status, User $admin, ?string $note): array
    {
        return ['status' => $status, 'decided_by' => $admin->id, 'decided_at' => now(), 'admin_note' => $note];
    }

    private function lockPending(ProviderRequest $request, string $message = 'This request has already been answered or withdrawn.'): ProviderRequest
    {
        $locked = ProviderRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
        abort_unless($locked->isPending(), 409, $message);

        return $locked;
    }

    private function ensureApproved(ProviderProfile $provider): void
    {
        abort_unless($provider->verification_status === 'approved', 409, 'You can send requests once LingkodHub has approved your application.');
    }

    private function ensureNameFree(string $name, ProviderProfile $provider): void
    {
        $taken = ProviderProfile::query()->whereKeyNot($provider->id)
            ->whereRaw('lower(business_name) = ?', [mb_strtolower($name)])->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Another provider already uses this name.']);
        }
    }

    private function ensureServiceNameFree(string $name): void
    {
        $existing = Service::query()->whereRaw('lower(name) = ?', [mb_strtolower(self::cleanName($name))])->first();
        if ($existing) {
            throw ValidationException::withMessages(['name' => $existing->is_active
                ? "{$existing->name} is already in the catalogue. Add it from \"Add a service\" instead."
                : "{$existing->name} is already in the catalogue, but paused."]);
        }
    }
}
