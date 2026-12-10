<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,Mode,Permissions,HttpError};

final class NotificationPreferences
{
    public const LABELS=['order.created'=>'Yeni sipariş','order.paid'=>'Ödeme alındı','order.cancelled'=>'Sipariş iptal edildi','order.returned'=>'İade kaydı','stock.changed'=>'Stok değişti','stock.reserved'=>'Stok rezervasyonu','stock.low'=>'Kritik stok eşiği','return.requested'=>'Yeni iade talebi','fulfillment.review'=>'Belge/gönderi işlemi incelenmeli','job.review'=>'Entegrasyon işlemi incelenmeli','connection.health'=>'Bağlantı işlem sağlığı uyarısı','module.version_changed'=>'Modül sürümü değişti','subscription.expiring'=>'Abonelik süresi yaklaşıyor'];

    public function __construct(private Database $db) {}

    public function allowed(array $user): array
    {
        if(!\KodPazar\Core\StaffResourceScope::route($user,'notifications',false))return [];
        $types=[];
        if(Permissions::allows($user,'orders'))$types=['order.created','order.paid','order.cancelled','order.returned','return.requested','fulfillment.review'];
        if(Permissions::allows($user,'inventory'))$types=array_merge($types,['stock.changed','stock.reserved','stock.low']);
        if(($user['role']??'')==='owner'){
            $config=Config::read();
            // Do not expose even a preference for uninstalled modules.
            if($config&&(new \KodPazar\Modules\Registry($this->db,$config))->connections((int)($user['tenant_id']??0)))$types=array_merge($types,['job.review','connection.health']);
            if($config&&(new \KodPazar\Modules\Registry($this->db,$config))->available((int)($user['tenant_id']??0)))$types[]='module.version_changed';
            if($config&&Mode::packages($config))$types[]='subscription.expiring';
        }
        return $types;
    }

    public function rows(array $user): array
    {
        $existing=array_column($this->db->all('SELECT * FROM notification_preferences WHERE user_id=?',[$user['id']]),null,'event_type');
        $rows=[];
        foreach($this->allowed($user) as $type)$rows[$type]=$existing[$type]??['event_type'=>$type,'panel'=>1,'email'=>0];
        return $rows;
    }

    public function save(int $tenant,array $user,array $panel,array $email): void
    {
        if((int)($user['tenant_id']??0)!==$tenant)throw new HttpError(403,'Firma oturumu gerekli.');
        $user=(new NotificationAudience($this->db))->require($tenant,$user);
        $allowed=$this->allowed($user);
        foreach(array_merge($panel,$email) as $type)if(!is_string($type))throw new HttpError(422,'Bildirim türü geçersiz.');
        if(array_diff($panel,$allowed)||array_diff($email,$allowed))throw new HttpError(422,'Bildirim türü geçersiz.');
        $this->db->transaction(function()use($tenant,$user,$panel,$email){
            $current=(new NotificationAudience($this->db))->actor($tenant,(int)$user['id'],true);
            if(!$current)throw new HttpError(403,'Bildirim yetkisi değişti.');
            $allowed=$this->allowed($current);
            if(array_diff($panel,$allowed)||array_diff($email,$allowed))throw new HttpError(403,'Bildirim yetkisi değişti.');
            foreach($allowed as $type)$this->db->execute('INSERT INTO notification_preferences(user_id,event_type,panel,email) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE panel=VALUES(panel),email=VALUES(email)',[$user['id'],$type,(int)in_array($type,$panel,true),(int)in_array($type,$email,true)]);
        });
    }
}
