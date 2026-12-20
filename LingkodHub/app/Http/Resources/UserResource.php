<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'firstName' => $this->first_name,
            'lastName' => $this->last_name,
            'name' => trim("{$this->first_name} {$this->last_name}"),
            'email' => $this->email,
            // Until confirmed, the user can't book, send messages or have a business approved.
            'emailVerified' => $this->hasVerifiedEmail(),
            'emailNotifications' => $this->email_notifications !== false,
            'phone' => $this->phone,
            // The side the account signed up with; `sides` lists every side it can use (resident and/or provider).
            'role' => $this->role,
            'sides' => $this->sides(),
            // The provider side's review state (pending, approved, rejected), or null without a provider side.
            'providerStatus' => $this->role === 'admin' ? null : $this->providerProfile?->verification_status,
            'status' => $this->status,
            // Relative URL, served by Laravel from storage/app/public (needs `php artisan storage:link`).
            'profilePhoto' => $this->profile_photo ? '/storage/'.$this->profile_photo : null,
        ];
    }
}
