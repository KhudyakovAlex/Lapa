<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ProUserLayout extends Model
{
    protected $fillable = ['user_id', 'name', 'state'];

    protected $casts = ['user_id' => 'integer', 'state' => 'array'];

    public static function forWorkspace(User $user): array
    {
        return [
            'personal' => self::where('user_id', $user->id)->orderBy('name')->get(['id', 'name', 'state']),
            'defaults' => DB::table('pro_default_layouts')->pluck('state', 'key')
                ->map(fn ($state) => $state === null ? null : json_decode($state, true)),
        ];
    }
}
