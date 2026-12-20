<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;

/**
 * Adding a provider side to an account that already exists: the provider application without the account details
 * (name, email, phone, password and profile photo come from the account).
 */
class BecomeProviderRequest extends RegisterProviderRequest
{
    private const ACCOUNT_FIELDS = ['first_name', 'last_name', 'email', 'phone', 'password', 'profile_photo'];

    protected function prepareForValidation(): void
    {
        $this->merge([
            'business_phone' => is_string($this->business_phone) ? preg_replace('/\s+/', '', $this->business_phone) : $this->business_phone,
        ]);
    }

    public function rules(): array
    {
        return Arr::except(parent::rules(), self::ACCOUNT_FIELDS);
    }
}
