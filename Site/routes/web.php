<?php

use App\Http\Controllers\AddressMapController;
use App\Http\Middleware\CheckClientMaintenance;
use App\Http\Middleware\ThrottleAddressMap;
use Illuminate\Support\Facades\Route;

Route::middleware(CheckClientMaintenance::class)->group(function () {
    Route::view('/', 'client.home')->name('home');
    Route::get('/komplekt/{home}', function (string $home) {
        return view('client.offer', ['home' => $home, 'offer' => config("showcase.homes.$home")]);
    })->whereIn('home', array_keys(config('showcase.homes')))->name('offer');
});

if (app()->environment('local', 'testing')) {
    Route::view('/dev/address-map', 'address-map.demo')->withoutMiddleware('web')->name('address-map.demo');
    Route::post('/dev/address-map/{operation}', AddressMapController::class)
        ->whereIn('operation', ['suggest', 'address', 'building', 'point'])->withoutMiddleware('web')
        ->middleware(ThrottleAddressMap::class)
        ->name('address-map.search');
}

Route::prefix('pro')->name('pro.')->group(__DIR__.'/pro.php');
