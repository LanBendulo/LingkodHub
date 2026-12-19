<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A problem a resident reported, instead of confirming the job was done or within a few days after it was completed
 * (after_completion). The provider can answer once; an admin resolves it.
 */
class BookingDispute extends Model
{
    /** Residents can report a problem up to this many days after a job is completed. */
    public const LATE_REPORT_DAYS = 7;

    /** Admins are shown that the provider may still answer for this long after the report. */
    public const ANSWER_HOURS = 48;

    /** Photos with a report, and with the provider's answer. */
    public const MAX_PHOTOS = 5;

    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    public const REASONS = [
        'not-done' => 'The job was not done',
        'unfinished' => 'The job is unfinished',
        'poor-quality' => 'Poor quality of work',
        'damage' => 'Something was damaged',
        'overcharged' => 'Asked to pay more than agreed',
        'returned' => 'The problem came back',
        'other' => 'Something else',
    ];

    /** How an admin can close it: the job counts as done, or the booking is cancelled. */
    public const RESOLUTIONS = [Booking::STATUS_COMPLETED, Booking::STATUS_CANCELLED];

    protected $fillable = [
        'booking_id', 'reported_by', 'reason', 'details', 'status', 'resolution', 'resolution_notes', 'price_reduction', 'resolved_by', 'resolved_at',
        'after_completion', 'response', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'responded_at' => 'datetime', 'price_reduction' => 'decimal:2', 'after_completion' => 'boolean'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** Until when the provider is expected to answer (null once they have, or once it is resolved). */
    public function answerBy(): ?\Illuminate\Support\Carbon
    {
        return $this->isOpen() && $this->responded_at === null ? $this->created_at->copy()->addHours(self::ANSWER_HOURS) : null;
    }

    /**
     * Shape shared by the booking pages and the admin Disputes page.
     * Pass the booking's images to include the report's and the answer's photos.
     *
     * @param  iterable<BookingImage>|null  $images
     */
    public function toData(?iterable $images = null): array
    {
        $photos = fn (string $stage) => $images === null ? [] : collect($images)
            ->where('stage', $stage)->sortBy('id')->map->toData()->values()->all();

        return [
            'id' => $this->id,
            'reason' => $this->reason,
            'reasonLabel' => $this->reasonLabel(),
            'details' => $this->details,
            'status' => $this->status,
            'resolution' => $this->resolution,
            'resolutionNotes' => $this->resolution_notes,
            'priceReduction' => $this->price_reduction === null ? null : (float) $this->price_reduction,
            'createdAt' => $this->created_at?->toIso8601String(),
            'resolvedAt' => $this->resolved_at?->toIso8601String(),
            'afterCompletion' => $this->after_completion,
            'photos' => $photos(BookingImage::STAGE_PROBLEM),
            'answer' => $this->response === null ? null : [
                'text' => $this->response,
                'at' => $this->responded_at?->toIso8601String(),
                'photos' => $photos(BookingImage::STAGE_ANSWER),
            ],
            'answerBy' => $this->answerBy()?->toIso8601String(),
        ];
    }
}
