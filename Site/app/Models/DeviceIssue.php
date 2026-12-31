<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceIssue extends Model
{
    public const STATES = ['open' => 'Открыта', 'working' => 'В работе', 'resolved' => 'Решена'];

    protected $fillable = ['blocking', 'stage', 'kind', 'description', 'detected_on', 'status', 'solution', 'resolved_on'];
}
