<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public const MAX_DAYS_AHEAD = 90;

    public function authorize(): bool
    {
        return true; // route is limited to residents
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'address' => is_string($this->address) ? trim($this->address) : $this->address,
            'notes' => is_string($this->notes) ? trim($this->notes) : $this->notes,
        ]);
    }

    public function rules(): array
    {
        $today = now(Booking::TIMEZONE)->toDateString();
        $lastDay = now(Booking::TIMEZONE)->addDays(self::MAX_DAYS_AHEAD)->toDateString();

        return [
            'provider_service_id' => ['required', 'integer', 'exists:provider_services,id'],
            // How many units, for services priced per unit (checked against the service's limit in the controller).
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'booking_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}", "before_or_equal:{$lastDay}"],
            'booking_time' => ['required', 'date_format:H:i', 'after_or_equal:06:00', 'before_or_equal:20:00'],
            'address' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'notes' => ['required', 'string', 'max:2000'],
            'payment_method' => ['required', Rule::in(Payment::METHODS), Rule::in($this->enabledMethods())],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** GCash and Maya can only be chosen once an admin has set LingkodHub's account for them. */
    private function enabledMethods(): array
    {
        return array_keys(array_filter(Setting::paymentMethods(), fn ($m) => $m['enabled']));
    }

    public function messages(): array
    {
        return [
            'booking_date.after_or_equal' => 'Please choose today or a later date.',
            'booking_date.before_or_equal' => 'Bookings can be made up to '.self::MAX_DAYS_AHEAD.' days ahead.',
            'booking_time.after_or_equal' => 'Please choose a time between 6:00 AM and 8:00 PM.',
            'booking_time.before_or_equal' => 'Please choose a time between 6:00 AM and 8:00 PM.',
            'barangay.exists' => 'Please choose a barangay from the list.',
            'notes.required' => 'Please describe the problem so the provider can prepare.',
            'payment_method.in' => 'This payment method is not available right now. Please choose another.',
            'quantity.min' => 'Please book at least 1.',
            'images.max' => 'You can attach up to 5 photos.',
            'images.*.max' => 'Each photo must be 5 MB or smaller.',
            'images.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'images.*.mimes' => 'Photos must be images (JPG, PNG or WebP).',
        ];
    }

    public function attributes(): array
    {
        return [
            'provider_service_id' => 'service',
            'booking_date' => 'date',
            'booking_time' => 'time',
            'payment_method' => 'payment method',
        ];
    }
}
