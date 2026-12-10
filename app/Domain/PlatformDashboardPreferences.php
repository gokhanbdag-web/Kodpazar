<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Config,Database,HttpError,Mode};

final class PlatformDashboardPreferences
{
    public function __construct(private Database $db)
    {
        if(!Mode::saas(Config::read()??[]))throw new HttpError(404,'Sayfa bulunamadı.');
    }

    public static function items(bool $paid): array
    {
        $items=[['id'=>'platform:firms','name'=>'Firma durumu','width'=>'6'],['id'=>'platform:modules','name'=>'Kurulu modüller','width'=>'6']];
        if($paid)$items=array_merge($items,[
            ['id'=>'platform:subscriptions','name'=>'Abonelik durumu','width'=>'12'],
            ['id'=>'platform:finance','name'=>'SaaS finans raporları','width'=>'12'],
            ['id'=>'platform:collections','name'=>'Onaylı tahsilatlar','width'=>'12'],
            ['id'=>'platform:usage','name'=>'Firma bazlı paket kullanımı','width'=>'12']]);
        return $items;
    }

    private function requireAdmin(int $id,bool $lock=false): void
    {
        if(!$this->db->one("SELECT id FROM account_identities WHERE id=? AND role='platform_admin' AND tenant_id IS NULL AND active=1".($lock?' FOR UPDATE':''),[$id]))throw new HttpError(403,'Platform yetkisi gerekli.');
    }

    public function read(int $id): array
    {
        $this->requireAdmin($id);
        $row=$this->db->one('SELECT preferences FROM platform_dashboard_preferences WHERE user_id=?',[$id]);
        return $row?json_decode($row['preferences'],true,32,JSON_THROW_ON_ERROR):[];
    }

    public function save(int $id,array $order,array $hidden,array $widths): void
    {
        $this->db->transaction(function()use($id,$order,$hidden,$widths){
            $this->requireAdmin($id,true);
            $allowed=array_column(self::items(Mode::packages(Config::read()??[])),'id');
            $layout=DashboardPreferences::normalize($allowed,$order,$hidden,$widths);
            $this->db->execute('INSERT INTO platform_dashboard_preferences(user_id,preferences) VALUES(?,?) ON DUPLICATE KEY UPDATE preferences=VALUES(preferences)',[$id,json_encode($layout,JSON_THROW_ON_ERROR)]);
        });
    }
}
