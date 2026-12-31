<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProHistory
{
    public static function record(Model $record, string $action, array $details = []): void
    {
        DB::table('pro_events')->insert([
            'subject' => $record->getTable(), 'subject_id' => $record->id,
            'actor' => auth()->user()?->login ?? 'Система', 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'created_at' => now(),
        ]);
    }

    public static function query(Model $record): Builder
    {
        return DB::table('pro_events')->where('subject', $record->getTable())->where('subject_id', $record->id);
    }

    public static function grouped(Model $model, array $ids): Collection
    {
        return DB::table('pro_events')->where('subject', $model->getTable())
            ->whereIntegerInRaw('subject_id', $ids)->latest('id')->get()->groupBy('subject_id');
    }
}
