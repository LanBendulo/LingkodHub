<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use Illuminate\Http\JsonResponse;

class BarangayController extends Controller
{
    /** The 182 Davao City barangays for address and service-area pickers, in natural order (2-A before 10-A). */
    public function index(): JsonResponse
    {
        $barangays = Barangay::query()->get(['id', 'name', 'district'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json(['data' => $barangays]);
    }
}
