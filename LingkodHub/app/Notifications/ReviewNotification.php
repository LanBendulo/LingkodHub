<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Str;

/** Tells a provider that a resident reviewed one of their jobs. */
class ReviewNotification extends AppNotification
{
    public function __construct(public Review $review)
    {
        $this->review->loadMissing(['booking.providerService.service', 'resident.user']);
    }

    protected function payload(User $notifiable): array
    {
        $review = $this->review;
        $service = $review->booking->providerService->service->name;
        $text = $review->review ? ': “'.Str::limit($review->review, 120).'”' : '.';

        return [
            'kind' => 'review.received',
            'title' => "New {$review->rating}-star review",
            'message' => self::shortName($review->resident?->user)." rated your {$service} {$review->rating}/5{$text}",
            'link' => '/provider/reviews',
            'icon' => 'bi-star-fill',
            'tone' => $review->rating >= 4 ? 'success' : ($review->rating === 3 ? 'warning' : 'danger'),
            'bookingId' => $review->booking_id,
        ];
    }
}
