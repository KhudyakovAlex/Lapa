<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceDomain extends Model
{
    protected $primaryKey = 'host';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['host'];
}
