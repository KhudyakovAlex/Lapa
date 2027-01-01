<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Route;

// Доступные разделы для любой оболочки Pro. Права на сами операции проверяют маршруты.
final class ProNavigation
{
    public static function forUser(User $actor): array
    {
        $read = fn (string $key) => $actor->hasPanel($key) && $actor->hasPermission($key, 'read');
        $directory = fn (string $key) => $actor->hasPermission('directories', 'read') && $actor->hasPanel($key);
        $catalog = $read('catalog');
        $groups = [];
        $add = function (string $group, string $key, string $title, string $icon, string $route) use (&$groups) {
            $groups[$group][$key] = ['title' => $title, 'icon' => $icon, 'url' => route('pro.'.$route)];
        };

        if (Route::has('pro.map')) {
            $add('main', 'map', 'Карта', 'map', 'map');
        }
        if ($catalog) {
            $add('catalog', 'tree', 'Категории', 'folder-tree', 'catalog.index');
            $add('catalog', 'models', 'Модели', 'boxes', 'catalog.models.index');
        }
        if (Order::visibleTo($actor)) {
            $add('inventory', 'orders', 'Заказы', 'clipboard-list', 'orders.index');
        }
        if (Employee::visibleTo($actor)) {
            $add('inventory', 'employees', 'Сотрудники', 'contact-round', 'employees.index');
        }
        if (Warehouse::visibleTo($actor)) {
            $add('inventory', 'warehouses', 'Склады', 'warehouse', 'warehouses.index');
        }
        if ($read('instances')) {
            $add('inventory', 'instances', 'Экземпляры', 'package', 'instances.index');
        }
        if ($read('hub-models')) {
            $add('inventory', 'hub-models', 'Модели хабов', 'boxes', 'hub-models.index');
        }
        if ($read('hubs')) {
            $add('inventory', 'hubs', 'Хабы', 'router', 'hubs.index');
        }
        if ($read('kits')) {
            $add('inventory', 'kits', 'Комплекты', 'package-open', 'kits.index');
        }
        if (Route::has('pro.marketplaces.index') && $read('marketplaces')) {
            $add('inventory', 'marketplaces', 'Мои маркетплейсы', 'store', 'marketplaces.index');
        }
        if ($directory('protocols')) {
            $add('directories', 'protocols', 'Протоколы', 'list', 'protocols.index');
        }
        if ($directory('marketplace-directory')) {
            $add('directories', 'marketplace-directory', 'Маркетплейсы', 'store', 'marketplace-directory.index');
        }
        if ($directory('firmware-versions')) {
            $add('directories', 'firmware-versions', 'Версии прошивки', 'list', 'firmware-versions.index');
        }
        if ($read('users')) {
            $add('access', 'users', 'Пользователи', 'users', 'users.index');
        }
        if ($read('roles')) {
            $add('access', 'roles', 'Роли и права', 'shield-check', 'roles.index');
        }

        return $groups;
    }
}
