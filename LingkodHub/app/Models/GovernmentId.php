<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Images are stored on the private "local" disk; never expose the paths publicly. */
class GovernmentId extends Model
{
    protected $fillable = ['provider_id', 'id_type', 'front_image', 'back_image', 'review_status'];

    protected $hidden = ['front_image', 'back_image'];
}
