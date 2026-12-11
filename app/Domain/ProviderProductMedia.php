<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\{ProviderContext,Registry};

final class ProviderProductMedia
{
    public const TTL=604800;

    public function __construct(private Database $db,private Registry $registry,private string $key) {}

    public static function token(string $key,int $tenant,int $connection,int $image,int $expires): string
    {
        return hash_hmac('sha256','provider-media|'.$tenant.'|'.$connection.'|'.$image.'|'.$expires,$key);
    }

    public function urls(int $tenant,int $connection,array $images): array
    {
        $origin=ProviderContext::origin();
        if($origin===null)throw new \RuntimeException('HTTPS uygulama adresi yapılandırılmadı.');
        $expires=time()+self::TTL;
        foreach($images as &$image){
            $id=(int)$image['id'];
            $image['public_url']=$origin.'/index.php?'.http_build_query(['r'=>'provider-media','tenant'=>$tenant,'connection'=>$connection,'image'=>$id,'expires'=>$expires,'token'=>self::token($this->key,$tenant,$connection,$id,$expires)]);
            unset($image['local_path']);
        }
        unset($image);
        return $images;
    }

    public function send(int $tenant,int $connection,int $image,int $expires,string $token): void
    {
        if($expires<time()||$expires>time()+self::TTL||!hash_equals(self::token($this->key,$tenant,$connection,$image,$expires),$token))throw new HttpError(404,'Görsel bulunamadı.');
        $row=$this->db->one('SELECT c.module_id,i.mime FROM product_images i JOIN products p ON p.tenant_id=i.tenant_id AND p.id=i.product_id AND p.active=1 JOIN listings l ON l.tenant_id=p.tenant_id AND l.product_id=p.id AND l.connection_id=? AND (l.status IN ('queued','submitted','pending','published') OR EXISTS(SELECT 1 FROM jobs j WHERE j.tenant_id=l.tenant_id AND j.connection_id=l.connection_id AND j.operation='republish_product' AND j.status='running' AND JSON_UNQUOTE(JSON_EXTRACT(j.payload,'$.product_id'))=CAST(l.product_id AS CHAR))) JOIN connections c ON c.tenant_id=l.tenant_id AND c.id=l.connection_id AND c.active=1 JOIN tenants t ON t.id=i.tenant_id AND t.active=1 WHERE i.tenant_id=? AND i.id=?',[$connection,$tenant,$image]);
        if(!$row||!in_array($row['mime'],['image/jpeg','image/png','image/webp'],true))throw new HttpError(404,'Görsel bulunamadı.');
        $m=$this->registry->require($tenant,$row['module_id']);
        if(!(json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR)['public_product_images']??false))throw new HttpError(404,'Görsel bulunamadı.');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        (new ProductImages($this->db))->send($tenant,$image);
    }
}
