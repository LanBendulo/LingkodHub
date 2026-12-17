<?php

namespace App\Http\Controllers\Api\Provider;

use App\Http\Controllers\Api\Concerns\ListsReviews;
use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Reviews residents left for the logged-in provider. Provider-only. */
class ReviewController extends Controller
{
    use ListsReviews;

    public function index(Request $request): AnonymousResourceCollection
    {
        $provider = $request->user()->providerProfile;
        abort_unless($provider, 403, 'Provider profile not found.');

        return $this->listReviews($request, Review::query()->forProvider($provider->id));
    }
}
