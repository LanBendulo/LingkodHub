<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A photo attached to a booking. Stored on the private disk; shown through short-lived signed links. */
class BookingImage extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['booking_id', 'uploaded_by', 'image_path', 'stage', 'caption'];

    protected $hidden = ['image_path'];
}
