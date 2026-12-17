<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Settings > Booking rules: the late-cancel window, the auto-confirm time and whether new providers can sign up.
 * (Payments & Fees are in PaymentController.)
 */
class SettingsController extends Controller
{
    /** The public part of the rules, for the sign-up page and anyone else who needs them. */
    public function platform(): JsonResponse
    {
        return response()->json(['data' => Setting::bookingRules()]);
    }

    public function bookingRules(): JsonResponse
    {
        return response()->json(['data' => $this->rulesData()]);
    }

    public function updateBookingRules(Request $request): JsonResponse
    {
        $late = Setting::HOUR_RULES['late_cancel_hours'];
        $confirm = Setting::HOUR_RULES['confirm_within_hours'];
        $data = $request->validate([
            'late_cancel_hours' => ['required', 'integer', "between:{$late['min']},{$late['max']}"],
            'confirm_within_hours' => ['required', 'integer', "between:{$confirm['min']},{$confirm['max']}"],
            'provider_signups_open' => ['required', 'boolean'],
        ], [
            'late_cancel_hours.between' => "Choose between {$late['min']} and {$late['max']} hours.",
            'confirm_within_hours.between' => "Choose between {$confirm['min']} and {$confirm['max']} hours.",
        ]);

        $before = Setting::bookingRules();
        Setting::put('late_cancel_hours', (int) $data['late_cancel_hours']);
        Setting::put('confirm_within_hours', (int) $data['confirm_within_hours']);
        Setting::put('provider_signups_open', $data['provider_signups_open'] ? '1' : '0');
        $after = Setting::bookingRules();

        $changes = array_filter([
            $before['lateCancelHours'] !== $after['lateCancelHours']
                ? "late-cancel window {$before['lateCancelHours']} h to {$after['lateCancelHours']} h" : null,
            $before['confirmWithinHours'] !== $after['confirmWithinHours']
                ? "auto-confirm {$before['confirmWithinHours']} h to {$after['confirmWithinHours']} h" : null,
            $before['providerSignupsOpen'] !== $after['providerSignupsOpen']
                ? 'provider sign-ups '.($after['providerSignupsOpen'] ? 'opened' : 'closed') : null,
        ]);
        if ($changes) {
            ActivityLog::record($request, 'settings.booking-rules', 'Booking rules changed: '.implode(', ', $changes).'.');
        }

        return response()->json([
            'data' => $this->rulesData(),
            'message' => $changes ? 'Booking rules saved.' : 'Nothing changed.',
        ]);
    }

    private function rulesData(): array
    {
        return [
            ...Setting::bookingRules(),
            'limits' => [
                'lateCancelHours' => ['min' => Setting::HOUR_RULES['late_cancel_hours']['min'], 'max' => Setting::HOUR_RULES['late_cancel_hours']['max']],
                'confirmWithinHours' => ['min' => Setting::HOUR_RULES['confirm_within_hours']['min'], 'max' => Setting::HOUR_RULES['confirm_within_hours']['max']],
            ],
            'defaults' => [
                'lateCancelHours' => Setting::HOUR_RULES['late_cancel_hours']['default'],
                'confirmWithinHours' => Setting::HOUR_RULES['confirm_within_hours']['default'],
            ],
        ];
    }
}
