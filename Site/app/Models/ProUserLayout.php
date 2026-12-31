<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProUserLayout extends Model
{
    protected $fillable = ['user_id', 'name', 'state'];

    protected $casts = ['user_id' => 'integer', 'state' => 'array'];
}
