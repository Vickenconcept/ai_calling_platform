<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A change the phone app asked for, remembered so that sending it twice does it once. */
class MobileRequest extends Model
{
    protected $guarded = [];
}
