<?php

use App\Http\Controllers\Pro\AuthController;
use App\Http\Controllers\Pro\CatalogCategoryController;
use App\Http\Controllers\Pro\CatalogController;
use App\Http\Controllers\Pro\DashboardController;
use App\Http\Controllers\Pro\DeviceModelController;
use App\Http\Controllers\Pro\DeviceOfferController;
use App\Http\Controllers\Pro\RoleController;
use App\Http\Controllers\Pro\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->file(public_path('index.html'));
});

Route::prefix('pro')->name('pro.')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');

    Route::middleware('pro.auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::middleware('pro.permission:panel.pro.users.open')->group(function () {
            Route::get('users', [UserController::class, 'index'])
                ->middleware('pro.permission:users.read')->name('users.index');
            Route::middleware('pro.permission:users.update')->group(function () {
                Route::get('users/create', [UserController::class, 'create'])->name('users.create');
                Route::post('users', [UserController::class, 'store'])->name('users.store');
                Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
                Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
            });
        });

        Route::middleware('pro.permission:panel.pro.roles.open')->group(function () {
            Route::get('roles', [RoleController::class, 'index'])
                ->middleware('pro.permission:roles.read')->name('roles.index');
            Route::get('roles/{role}/edit', [RoleController::class, 'edit'])
                ->middleware('pro.permission:roles.read')->name('roles.edit');
            Route::middleware('pro.permission:roles.update')->group(function () {
                Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
                Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
                Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
                Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
            });
        });

        Route::middleware('pro.permission:panel.pro.catalog.open')->group(function () {
            Route::get('catalog', [CatalogController::class, 'index'])
                ->middleware('pro.permission:catalog.read')->name('catalog.index');
            Route::get('catalog/models', [DeviceModelController::class, 'index'])
                ->middleware('pro.permission:catalog.read')->name('catalog.models.index');

            Route::middleware('pro.permission:catalog.update')->group(function () {
                if (app()->environment('local', 'testing')) {
                    Route::middleware('pro.permission:catalog.read')->group(function () {
                        Route::get('catalog/dev/ozon', [DeviceOfferController::class, 'ozonModels']);
                        Route::post('catalog/dev/ozon/{model}', [DeviceOfferController::class, 'storeOzon']);
                    });
                }
                Route::get('catalog/categories/create', [CatalogCategoryController::class, 'create'])->name('catalog.categories.create');
                Route::post('catalog/categories', [CatalogCategoryController::class, 'store'])->name('catalog.categories.store');
                Route::get('catalog/categories/{category}/edit', [CatalogCategoryController::class, 'edit'])->name('catalog.categories.edit');
                Route::put('catalog/categories/{category}', [CatalogCategoryController::class, 'update'])->name('catalog.categories.update');
                Route::post('catalog/categories/{category}/move', [CatalogCategoryController::class, 'move'])->name('catalog.categories.move');
                Route::delete('catalog/categories/{category}', [CatalogCategoryController::class, 'destroy'])->name('catalog.categories.destroy');

                Route::get('catalog/models/create', [DeviceModelController::class, 'create'])->name('catalog.models.create');
                Route::post('catalog/models', [DeviceModelController::class, 'store'])->name('catalog.models.store');
                Route::get('catalog/models/{model}/edit', [DeviceModelController::class, 'edit'])->name('catalog.models.edit');
                Route::put('catalog/models/{model}', [DeviceModelController::class, 'update'])->name('catalog.models.update');
                Route::post('catalog/models/{model}/move', [DeviceModelController::class, 'move'])->name('catalog.models.move');
                Route::delete('catalog/models/{model}', [DeviceModelController::class, 'destroy'])->name('catalog.models.destroy');

                Route::delete('catalog/photos/{photo}', [DeviceModelController::class, 'destroyPhoto'])->name('catalog.photos.destroy');
                Route::post('catalog/photos/{photo}/move', [DeviceModelController::class, 'movePhoto'])->name('catalog.photos.move');
                Route::post('catalog/photos/{photo}/main', [DeviceModelController::class, 'mainPhoto'])->name('catalog.photos.main');

                Route::post('catalog/offers/preview', [DeviceOfferController::class, 'preview'])
                    ->middleware('throttle:30,1')->name('catalog.offers.preview');
                Route::get('catalog/models/{model}/offers', [DeviceOfferController::class, 'rows'])
                    ->middleware('pro.permission:catalog.read')->name('catalog.offers.rows');
                Route::post('catalog/models/{model}/offers', [DeviceOfferController::class, 'store'])->name('catalog.offers.store');
                Route::put('catalog/offers/{offer}', [DeviceOfferController::class, 'update'])->name('catalog.offers.update');
                Route::post('catalog/offers/{offer}/move', [DeviceOfferController::class, 'move'])->name('catalog.offers.move');
                Route::delete('catalog/offers/{offer}', [DeviceOfferController::class, 'destroy'])->name('catalog.offers.destroy');
            });
        });
    });
});
