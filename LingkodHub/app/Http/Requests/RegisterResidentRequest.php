<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterResidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Normalise input before validating: emails are case-insensitive, phones may contain spaces. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'phone' => is_string($this->phone) ? preg_replace('/\s+/', '', $this->phone) : $this->phone,
        ]);
    }

    public function rules(): array
    {
        return [
            // Step 1: account
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            // unique() also counts archived (soft-deleted) users, matching the database constraint.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'regex:/^(\+63|0)[0-9]{10}$/'],
            'password' => ['required', 'confirmed', Password::min(8)],
            // Step 2: address
            'house_no' => ['required', 'string', 'max:50'],
            'street' => ['required', 'string', 'max:150'],
            'barangay' => ['required', 'string', Rule::exists('barangays', 'name')],
            'postal_code' => ['required', 'digits:4'],
            // Step 3: optional photo
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email is already registered. Try logging in instead.',
            'phone.regex' => 'Please enter a valid Philippine phone number.',
            'barangay.exists' => 'Please select a barangay from the list.',
            'profile_photo.max' => 'File size must be less than 5MB.',
        ];
    }
}
