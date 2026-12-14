<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use Illuminate\Http\JsonResponse;

class BarangayController extends Controller
{
    /** Davao City barangays, for address and service-area pickers. */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Barangay::query()->orderBy('name')->get(['id', 'name', 'district']),
        ]);
    }
}
