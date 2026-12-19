<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A chat message between a booking's resident and provider: text, photos (up to MAX_PHOTOS), or both. */
class Message extends Model
{
    public const UPDATED_AT = null;

    public const MAX_LENGTH = 1000;

    public const MAX_PHOTOS = 3;

    protected $fillable = ['booking_id', 'sender_id', 'body', 'read_at'];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(MessageImage::class)->orderBy('id');
    }

    /** Short text for lists and notifications: the text, or "Sent a photo" for a message that is photos only. */
    public function preview(int $limit = 120): string
    {
        if (trim((string) $this->body) !== '') {
            return Str::limit($this->body, $limit);
        }
        $count = $this->relationLoaded('images') ? $this->images->count() : $this->images()->count();

        return $count > 1 ? "Sent {$count} photos" : 'Sent a photo';
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
