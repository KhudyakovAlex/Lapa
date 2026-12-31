<?php

use App\Http\Controllers\AddressMapController;
use App\Http\Controllers\Pro\AuthController;
use App\Http\Controllers\Pro\CatalogCategoryController;
use App\Http\Controllers\Pro\CatalogController;
use App\Http\Controllers\Pro\DashboardController;
use App\Http\Controllers\Pro\DeviceInstanceController;
use App\Http\Controllers\Pro\DeviceModelController;
use App\Http\Controllers\Pro\DeviceOfferController;
use App\Http\Controllers\Pro\DirectoryController;
use App\Http\Controllers\Pro\EmployeeController;
use App\Http\Controllers\Pro\HubController;
use App\Http\Controllers\Pro\HubModelController;
use App\Http\Controllers\Pro\KitController;
use App\Http\Controllers\Pro\MarketplaceController;
use App\Http\Controllers\Pro\MarketplaceTrackingController;
use App\Http\Controllers\Pro\OrderController;
use App\Http\Controllers\Pro\PurchaseController;
use App\Http\Controllers\Pro\RoleController;
use App\Http\Controllers\Pro\UserController;
use App\Http\Controllers\Pro\WarehouseController;
use App\Http\Controllers\Pro\WorkspaceLayoutController;
use App\Http\Middleware\ThrottleAddressMap;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->file(public_path('index.html'));
});

if (app()->environment('local', 'testing')) {
    Route::view('/dev/address-map', 'address-map.demo')->withoutMiddleware('web')->name('address-map.demo');
    Route::post('/dev/address-map/{operation}', AddressMapController::class)
        ->whereIn('operation', ['suggest', 'address', 'building', 'point'])->withoutMiddleware('web')
        ->middleware(ThrottleAddressMap::class)
        ->name('address-map.search');
}

Route::prefix('pro')->name('pro.')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');

    Route::middleware('pro.auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        if (app()->environment('local', 'testing') || config('address-map.enabled')) {
            Route::view('map', 'pro.map')->name('map');
            Route::post('address-map/{operation}', AddressMapController::class)
                ->whereIn('operation', ['suggest', 'address', 'building', 'point'])
                ->middleware(ThrottleAddressMap::class)->name('address-map.search');
        }

        Route::prefix('layouts')->name('layouts.')->controller(WorkspaceLayoutController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{layout}', 'update')->whereNumber('layout')->name('update');
            Route::delete('{layout}', 'destroy')->whereNumber('layout')->name('destroy');
            Route::put('defaults/{preset}', 'updateDefault')->whereIn('preset', WorkspaceLayoutController::DEFAULTS)->name('defaults.update');
        });

        Route::controller(DirectoryController::class)->middleware('pro.permission:directories.read')->group(function () {
            Route::prefix('directories/protocols')->name('protocols.')
                ->middleware('pro.permission:panel.pro.protocols.open')->group(function () {
                    Route::get('/', 'protocols')->name('index');
                    Route::post('/', 'saveProtocol')->middleware('pro.permission:directories.update')->name('store');
                    Route::put('{protocol}', 'saveProtocol')->middleware('pro.permission:directories.update')->name('update');
                });
            Route::prefix('directories/marketplaces')->name('marketplace-directory.')
                ->middleware('pro.permission:panel.pro.marketplace-directory.open')->group(function () {
                    Route::get('/', 'marketplaces')->name('index');
                    Route::post('/', 'saveMarketplace')->middleware('pro.permission:directories.update')->name('store');
                    Route::put('{marketplace}', 'saveMarketplace')->middleware('pro.permission:directories.update')->name('update');
                });
            Route::prefix('directories/firmware-versions')->name('firmware-versions.')
                ->middleware('pro.permission:panel.pro.firmware-versions.open')->group(function () {
                    Route::get('/', 'versions')->name('index');
                    Route::post('/', 'saveVersion')->middleware('pro.permission:directories.update')->name('store');
                    Route::put('{version}', 'saveVersion')->whereNumber('version')
                        ->middleware('pro.permission:directories.update')->name('update');
                });
        });

        if (app()->environment('local', 'testing')) {
            Route::prefix('marketplaces')->name('marketplaces.')->controller(MarketplaceController::class)
                ->middleware(['pro.permission:panel.pro.marketplaces.open', 'pro.permission:marketplaces.read'])
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('summary', 'summary')->name('summary')
                        ->middleware(['pro.permission:catalog.read', 'pro.permission:panel.pro.instances.open', 'pro.permission:instances.read']);
                    Route::prefix('purchases/{purchase}')->whereNumber('purchase')
                        ->middleware(['pro.permission:catalog.read', 'pro.permission:panel.pro.instances.open', 'pro.permission:instances.read'])
                        ->group(function () {
                            Route::get('/', [PurchaseController::class, 'show'])->name('purchase');
                            Route::post('/repeats', [PurchaseController::class, 'repeats'])
                                ->middleware(['pro.permission:marketplaces.update', 'pro.permission:instances.update'])->name('repeats');
                            Route::post('/correct', [PurchaseController::class, 'correct'])
                                ->middleware(['pro.permission:marketplaces.update', 'pro.permission:instances.update'])->name('correct');
                            Route::post('/amount', [PurchaseController::class, 'amount'])
                                ->middleware(['pro.permission:marketplaces.update', 'pro.permission:instances.update'])->name('amount');
                            Route::post('/pickup', [PurchaseController::class, 'pickup'])
                                ->middleware('pro.permission:marketplaces.update')->name('pickup');
                            Route::post('/units', [PurchaseController::class, 'store'])
                                ->middleware(['pro.permission:marketplaces.update', 'pro.permission:instances.update'])->name('units');
                            Route::post('/movement', [PurchaseController::class, 'move'])
                                ->middleware(['pro.permission:marketplaces.update', 'pro.permission:instances.update'])->name('movement');
                        });
                    Route::post('/', 'store')->middleware('pro.permission:marketplaces.update')->name('store');
                    Route::middleware('pro.permission:catalog.read')->group(function () {
                        Route::get('alerts', [MarketplaceTrackingController::class, 'alerts'])->name('alerts');
                        Route::post('alerts', [MarketplaceTrackingController::class, 'read'])->name('alerts.read');
                    });
                    Route::middleware(['pro.permission:marketplaces.update', 'pro.permission:catalog.read'])->group(function () {
                        Route::get('{account}/tracking', [MarketplaceTrackingController::class, 'targets'])
                            ->whereNumber('account')->name('tracking');
                        Route::post('{account}/tracking', [MarketplaceTrackingController::class, 'record'])
                            ->whereNumber('account')->name('tracking.record');
                        Route::get('{account}/purchases', 'preview')->whereNumber('account')->name('preview');
                        Route::post('{account}/runs', 'recordRun')->whereNumber('account')->name('runs');
                        Route::post('{account}/purchases', 'import')->whereNumber('account')->name('import');
                        Route::post('{account}/reconcile', 'reconcile')->whereNumber('account')->name('reconcile')
                            ->middleware(['pro.permission:panel.pro.instances.open', 'pro.permission:instances.read', 'pro.permission:instances.update']);
                    });
                    Route::delete('{account}', 'destroy')->whereNumber('account')
                        ->middleware('pro.permission:marketplaces.update')->name('destroy');
                });
        }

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

        Route::middleware(['pro.permission:panel.pro.hub-models.open', 'pro.permission:hub-models.read'])
            ->group(function () {
                Route::redirect('directories/hardware-versions', '/pro/hub-models');
                Route::prefix('hub-models')->name('hub-models.')->controller(HubModelController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('{hubModel}', 'show')->whereNumber('hubModel')->name('show');
                    Route::middleware('pro.permission:hub-models.update')->group(function () {
                        Route::get('create', 'create')->name('create');
                        Route::post('/', 'store')->name('store');
                        Route::put('{hubModel}', 'update')->whereNumber('hubModel')->name('update');
                    });
                });
            });

        Route::prefix('orders')->name('orders.')->controller(OrderController::class)
            ->middleware(['pro.permission:panel.pro.orders.open', 'pro.permission:orders.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{order}', 'show')->whereNumber('order')->name('show');
                Route::put('{order}/status', 'advance')->whereNumber('order')->name('advance')
                    ->middleware('pro.permission:orders.update');
                Route::middleware(['pro.permission:orders.update', 'pro.permission:orders.all'])->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::post('{order}/receive', 'receive')->whereNumber('order')->name('receive');
                    Route::put('{order}', 'update')->whereNumber('order')->name('update');
                });
            });

        Route::prefix('employees')->name('employees.')->controller(EmployeeController::class)
            ->middleware(['pro.permission:panel.pro.employees.open', 'pro.permission:employees.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{employee}', 'show')->whereNumber('employee')->name('show');
                Route::middleware('pro.permission:employees.update')->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::put('{employee}', 'update')->whereNumber('employee')->name('update');
                });
            });

        Route::prefix('warehouses')->name('warehouses.')->controller(WarehouseController::class)
            ->middleware(['pro.permission:panel.pro.warehouses.open', 'pro.permission:warehouses.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{warehouse}', 'show')->whereNumber('warehouse')->name('show');
                Route::middleware('pro.permission:warehouses.update')->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::put('{warehouse}', 'update')->whereNumber('warehouse')->name('update');
                });
            });

        Route::prefix('hubs')->name('hubs.')->controller(HubController::class)
            ->middleware(['pro.permission:panel.pro.hubs.open', 'pro.permission:hubs.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{hub}', 'show')->whereNumber('hub')->name('show');
                Route::middleware('pro.permission:hubs.update')->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::put('{hub}', 'update')->whereNumber('hub')->name('update');
                    Route::middleware(['pro.permission:panel.pro.instances.open', 'pro.permission:instances.read'])->group(function () {
                        Route::post('{hub}/parts', 'addPart')->whereNumber('hub')->name('parts.store');
                        Route::delete('{hub}/parts/{instance}', 'removePart')->whereNumber(['hub', 'instance'])->name('parts.destroy');
                    });
                });
            });

        Route::prefix('kits')->name('kits.')->controller(KitController::class)
            ->middleware(['pro.permission:panel.pro.kits.open', 'pro.permission:kits.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{kit}', 'show')->whereNumber('kit')->name('show');
                Route::middleware('pro.permission:kits.update')->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::put('{kit}', 'update')->whereNumber('kit')->name('update');
                    Route::post('{kit}/instances', 'addInstance')->whereNumber('kit')->name('instances.store');
                    Route::delete('{kit}/instances/{instance}', 'removeInstance')->whereNumber(['kit', 'instance'])->name('instances.destroy');
                });
            });

        Route::prefix('instances')->name('instances.')->controller(DeviceInstanceController::class)
            ->middleware(['pro.permission:panel.pro.instances.open', 'pro.permission:instances.read'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::middleware('pro.permission:instances.update')->group(function () {
                    Route::get('create', 'create')->name('create');
                    Route::post('/', 'store')->name('store');
                    Route::put('{instance}', 'update')->name('update');
                    Route::post('{instance}/issues', 'saveIssue')->name('issues.store');
                    Route::put('{instance}/issues/{issue}', 'saveIssue')->name('issues.update');
                });
                Route::get('{instance}', 'show')->name('show');
                Route::get('{instance}/issues', 'issues')->name('issues');
                Route::get('{instance}/photo', 'photo')->name('photo');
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
