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
        'cost.read'=>'Alış fiyatı ve maliyet görüntüleme',
        'profit.read'=>'Kârlılık görüntüleme',
        'return_invoice.link'=>'İade fatura referansı kaydetme',
        'return_invoice.revise'=>'İade fatura referansı düzeltme',
    ];

    public static function invoice(array $user,bool $revise=false): bool
    {
        return ($user['role']??'')==='owner'||in_array($revise?'return_invoice.revise':'return_invoice.link',$user['permissions']??[],true);
    }

    public static function cost(array $user): bool
    {
        return ($user['role']??'')==='owner'||in_array('cost.read',$user['permissions']??[],true);
    }

    public static function financial(array $user): bool
    {
        return ($user['role']??'')==='owner'||(self::cost($user)&&in_array('profit.read',$user['permissions']??[],true));
    }

    public static function allows(array $user, string $route, bool $write = false): bool
    {
        if (($user['role'] ?? '') === 'owner') return true;
        if (($user['role'] ?? '') !== 'staff') return false;
        if (!StaffResourceScope::route($user,$route,$write)) return false;
        if (in_array($route,['profile','notifications'],true)) return true;
        if(str_starts_with($route,'module-page:')){
            $parts=explode(':',$route);
            if(count($parts)!==3)return false;
            $grants=$user['module_pages']??[];
            $restrictions=$user['module_page_restrictions']??[];
            return array_key_exists($parts[1],$grants)&&(!array_key_exists($parts[1],$restrictions)||in_array($parts[2],$restrictions[$parts[1]],true))&&(!$write||(int)$grants[$parts[1]]===1);
        }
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
