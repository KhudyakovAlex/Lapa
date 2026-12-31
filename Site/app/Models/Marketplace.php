<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marketplace extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['code', 'title', 'short_title', 'logo'];

    public function domains(): HasMany
    {
        return $this->hasMany(MarketplaceDomain::class, 'marketplace_code')->orderBy('host');
    }
}
