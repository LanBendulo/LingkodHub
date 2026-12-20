<?php

namespace App\Http\Requests;

use App\Models\Service;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RegisterProviderRequest extends FormRequest
{
    /** Government ID types offered on the registration page (servicesData.js idTypes). */
    public const ID_TYPES = ['national-id', 'drivers-license', 'passport', 'umid', 'prc-id', 'postal-id', 'voters-id'];

    private const IMAGE = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    /** Admins can close provider sign-ups (Settings > Booking rules). */
    public function authorize(): bool
    {
        return Setting::providerSignupsOpen();
    }

    protected function failedAuthorization(): void
    {
        throw new HttpException(403, 'Provider sign-ups are closed for now. Please check back later.');
    }

    protected function prepareForValidation(): void
    {
        $stripSpaces = fn ($v) => is_string($v) ? preg_replace('/\s+/', '', $v) : $v;

        $this->merge([
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'phone' => $stripSpaces($this->phone),
            'business_phone' => $stripSpaces($this->business_phone),
        ]);
    }

    public function rules(): array
    {
        $phone = ['required', 'regex:/^(\+63|0)[0-9]{10}$/'];

        return [
            // Step 1: account
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => $phone,
            'password' => ['required', 'confirmed', Password::min(8)],
            // Step 2: business
            'business_name' => ['required', 'string', 'max:150'],
            'business_description' => ['required', 'string', 'max:2000'],
            'business_phone' => $phone,
            'experience_years' => ['required', 'integer', 'min:0', 'max:80'],
            'house_no' => ['required', 'string', 'max:50'],
            'street' => ['required', 'string', 'max:150'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'postal_code' => ['required', 'digits:4'],
            // Step 3: services and prices
            'services' => ['required', 'array', 'min:1'],
            'services.*.service_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('services', 'id')->where('is_active', true),
            ],
            'services.*.price' => ['required', 'numeric', 'min:1', 'max:100000'],
            // Step 4: government ID (both sides)
            'id_type' => ['required', Rule::in(self::ID_TYPES)],
            'id_front' => ['required', ...self::IMAGE],
            'id_back' => ['required', ...self::IMAGE],
            // Step 5: a selfie holding the ID; an admin compares it with the ID photo
            'selfie' => ['required', ...self::IMAGE],
            // Step 6: profile
            'logo' => ['nullable', ...self::IMAGE],
            'profile_photo' => ['nullable', ...self::IMAGE],
            'introduction' => ['required', 'string', 'max:1000'],
            'terms_accepted' => ['accepted'],
            // Agreement that the ID photos may be checked automatically, including by an AI service (App\Services\IdChecks)
            'id_check_consent' => ['accepted'],
        ];
    }

    /** Each price must be inside the service's range (the inspection fee range for quote-based services). */
    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->hasAny(['services', 'services.*'])) {
                return;
            }
            $services = Service::whereIn('id', collect($this->input('services'))->pluck('service_id'))->get()->keyBy('id');
            foreach ($this->input('services', []) as $i => $item) {
                $service = $services->get($item['service_id'] ?? null);
                if (! $service) {
                    continue;
                }
                [$min, $max] = $service->providerPriceRange();
                $price = (float) $item['price'];
                if ($price < $min || $price > $max) {
                    $validator->errors()->add("services.{$i}.price", sprintf('The %s for %s must be between ₱%s and ₱%s.',
                        $service->isQuoteBased() ? 'inspection fee' : 'price', $service->name, number_format($min), number_format($max)));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email is already registered. Try logging in instead.',
            'phone.regex' => 'Please enter a valid Philippine mobile number.',
            'business_phone.regex' => 'Please enter a valid Philippine phone number.',
            'barangay.exists' => 'Please select a barangay from the list.',
            'services.required' => 'Please select at least one service.',
            'services.*.service_id.exists' => 'One of the selected services is no longer available.',
            'services.*.service_id.distinct' => 'Each service can only be selected once.',
            'services.*.price.min' => 'Please set a price for all selected services.',
            'services.*.price.required' => 'Please set a price for all selected services.',
            'id_front.required' => 'Please upload front of ID.',
            'id_back.required' => 'Please upload back of ID.',
            'selfie.required' => 'Please take a selfie holding your ID.',
            '*.max' => 'File size must be less than 5MB.',
            'terms_accepted.accepted' => 'Please confirm that these details are true and yours.',
            'id_check_consent.accepted' => 'Please agree to the ID check. An admin still makes the decision.',
        ];
    }
}
