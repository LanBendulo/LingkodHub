<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** A photo sent in a booking chat. Stored on the private disk; shown through signed links. */
class MessageImage extends Model
{
    public const UPDATED_AT = null;

    /** Links stay the same for a whole window, so a chat that reloads every few seconds doesn't download photos again. */
    private const WINDOW_MINUTES = 30;

    protected $fillable = ['message_id', 'image_path'];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** A signed relative link that expires at the end of the next whole window (between 30 and 60 minutes from now). */
    public function url(): string
    {
        $window = self::WINDOW_MINUTES * 60;
        $expires = Carbon::createFromTimestamp((intdiv(now()->getTimestamp(), $window) + 2) * $window);
        $parts = parse_url(Storage::disk('local')->temporaryUrl($this->getRawOriginal('image_path'), $expires));

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    public function toData(): array
    {
        return ['id' => $this->id, 'url' => $this->url()];
    }
}
