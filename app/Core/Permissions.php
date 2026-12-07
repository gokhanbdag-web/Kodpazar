<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Permissions
{
    public const LABELS = [
        'dashboard.read'=>'Genel bakış',
        'catalog.read'=>'Ürün, kategori ve marka görüntüleme',
        'catalog.write'=>'Ürün, kategori ve marka düzenleme',
        'inventory.read'=>'Depo ve stok görüntüleme',
        'inventory.write'=>'Depo ve stok işlemleri',
        'orders.read'=>'Sipariş görüntüleme',
        'orders.write'=>'Sipariş işlemleri',
        'reports.read'=>'Rapor görüntüleme',
    ];

    public static function allows(array $user, string $route, bool $write = false): bool
    {
        if (($user['role'] ?? '') === 'owner') return true;
        if (($user['role'] ?? '') !== 'staff') return false;
        if (in_array($route,['profile','notifications'],true)) return true;
        $group = [
            'dashboard'=>'dashboard','reports'=>'reports',
            'products'=>'catalog','product'=>'catalog','product-image'=>'catalog','categories'=>'catalog','brands'=>'catalog','attributes'=>'catalog',
            'warehouses'=>'inventory','inventory'=>'inventory','orders'=>'orders','customers'=>'orders','order-detail'=>'orders','returns'=>'orders',
        ][$route] ?? null;
        if ($group === null) return false;
        $permission = $group.'.'.($write?'write':'read');
        $grants = $user['permissions'] ?? array_keys(self::LABELS);
        return in_array($permission,$grants,true);
    }

    public static function enforce(array $user, string $route, bool $write): void
    {
        if (!self::allows($user,$route,$write)) {
            throw new HttpError(403,'Bu işlem için yetkiniz yok.');
        }
    }
}
