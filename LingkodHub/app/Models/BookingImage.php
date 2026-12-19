<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A photo attached to a booking. Stored on the private disk; shown through short-lived signed links. */
class BookingImage extends Model
{
    const UPDATED_AT = null;

    public const STAGE_BEFORE = 'before';   // from the resident, when booking

    public const STAGE_PROBLEM = 'problem'; // from the resident, with a problem report

    public const STAGE_ANSWER = 'answer';   // from the provider, with their answer to a report

    /** Proof of work from the provider while the job is under way. */
    public const WORK_STAGES = ['during', 'after'];

    private const LINK_MINUTES = 30;

    protected $fillable = ['booking_id', 'uploaded_by', 'image_path', 'stage', 'caption'];

    protected $hidden = ['image_path'];

    /** Short-lived signed link to the file, as a relative URL (the frontend serves the API on the same origin). */
    public static function signedPath(string $path): string
    {
        $url = Storage::disk('local')->temporaryUrl($path, now()->addMinutes(self::LINK_MINUTES));
        $parts = parse_url($url);

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /** Small shape used with problem reports. */
    public function toData(): array
    {
        return [
            'id' => $this->id,
            'url' => self::signedPath($this->getRawOriginal('image_path')),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
