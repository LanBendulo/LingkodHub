<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceCategoryResource;
use App\Models\ServiceCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceCategoryController extends Controller
{
    /** All categories with their active services. Public: no login needed. */
    public function index(): AnonymousResourceCollection
    {
        $categories = ServiceCategory::query()
            ->with(['services' => fn ($query) => $query
                ->active()
                ->withAvg('providerServices', 'price')
                ->orderBy('id')])
            ->orderBy('id')
            ->get();

        return ServiceCategoryResource::collection($categories);
    }
}
