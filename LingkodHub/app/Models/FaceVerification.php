<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The selfie is stored on the private "local" disk; never expose the path publicly. */
class FaceVerification extends Model
{
    const UPDATED_AT = null; // the table only has created_at

    protected $fillable = ['provider_id', 'selfie_image', 'admin_review_notes', 'verification_result', 'verified_at'];

    protected $hidden = ['selfie_image'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
