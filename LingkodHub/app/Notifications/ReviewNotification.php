<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Str;

/** Tells a provider that a resident reviewed one of their jobs, or changed that review. */
class ReviewNotification extends AppNotification
{
    public function __construct(public Review $review, public bool $edited = false)
    {
        $this->review->loadMissing(['booking.providerService.service', 'resident.user']);
    }

    protected function payload(User $notifiable): array
    {
        $review = $this->review;
        $service = $review->booking->providerService->service->name;
        $text = $review->review ? ': “'.Str::limit($review->review, 120).'”' : '.';

        $name = self::shortName($review->resident?->user);

        return [
            'kind' => $this->edited ? 'review.edited' : 'review.received',
            'title' => $this->edited ? "Review changed to {$review->rating} stars" : "New {$review->rating}-star review",
            'message' => $this->edited
                ? "{$name} edited their review of your {$service}, now {$review->rating}/5{$text}"
                    .($review->reply !== null ? ($review->review ? '.' : '').' You may want to update your reply.' : '')
                : "{$name} rated your {$service} {$review->rating}/5{$text}",
            'link' => '/provider/reviews',
            'icon' => 'bi-star-fill',
            'tone' => $review->rating >= 4 ? 'success' : ($review->rating === 3 ? 'warning' : 'danger'),
            'bookingId' => $review->booking_id,
        ];
    }
}
