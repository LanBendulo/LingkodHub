<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Str;

/** Tells a resident that the provider replied to their review. */
class ReviewReplyNotification extends AppNotification
{
    public function __construct(public Review $review)
    {
        $this->review->loadMissing(['booking.providerService.service', 'booking.providerService.provider']);
    }

    protected function payload(User $notifiable): array
    {
        $review = $this->review;
        $providerService = $review->booking->providerService;

        return [
            'kind' => 'review.replied',
            'title' => 'Reply to your review',
            'message' => "{$providerService->provider->business_name} replied to your review of {$providerService->service->name}: “"
                .Str::limit((string) $review->reply, 120).'”',
            'link' => "/resident/bookings/{$review->booking_id}",
            'icon' => 'bi-reply-fill',
            'tone' => 'info',
            'bookingId' => $review->booking_id,
        ];
    }
}
