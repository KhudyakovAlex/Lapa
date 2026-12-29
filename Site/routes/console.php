<?php

use App\Models\DeviceModel;
use App\Models\User;
use App\Services\OfferWriter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (app()->environment('local', 'testing')) {
    Artisan::command('offer:reject {user} {model} {check} {reason}', function () {
        $user = User::findOrFail($this->argument('user'));
        if ($user->status !== 'active' || ! $user->hasPanel('catalog') || ! $user->hasPermission('catalog', 'update')) {
            return 1;
        }

        $model = DeviceModel::findOrFail($this->argument('model'));
        OfferWriter::reportRejection($user->id, $model->id, $this->argument('check'), $this->argument('reason'));
        $this->info('Причина отказа передана в Pro. Предложение не добавлено.');

        return 0;
    })->purpose('Сообщить в Pro о несовпадении товара без изменения каталога');

    Artisan::command('offer:add {user} {model} {url} {--shop=} {--price=} {--from=} {--to=}', function () {
        $user = User::findOrFail($this->argument('user'));
        if ($user->status !== 'active' || ! $user->hasPanel('catalog') || ! $user->hasPermission('catalog', 'update')) {
            $this->error('Нет доступа к изменению каталога.');

            return 1;
        }

        $model = DeviceModel::findOrFail($this->argument('model'));
        try {
            $offer = OfferWriter::append($model, [
                'url' => $this->argument('url'),
                'shop' => $this->option('shop'),
                'price' => $this->option('price'),
                'delivery_from' => $this->option('from'),
                'delivery_to' => $this->option('to'),
            ], skipDuplicate: true);
        } catch (ValidationException $error) {
            $this->error($error->getMessage());

            return 1;
        }

        $result = $offer->wasRecentlyCreated ? 'Добавлено' : 'Уже существует';
        $this->info("{$result} предложение #{$offer->id} для «{$model->title}».");

        return 0;
    })->purpose('Добавить предложение из карточки товара в локальную базу');
}
