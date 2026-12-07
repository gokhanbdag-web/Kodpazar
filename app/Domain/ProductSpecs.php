<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ProductSpecs
{
    public const LABELS=['vat_rate'=>'KDV (%)','weight'=>'Ağırlık (kg)','length_cm'=>'Uzunluk (cm)','width_cm'=>'Genişlik (cm)','height_cm'=>'Yükseklik (cm)','desi'=>'Desi'];
    public function __construct(private Database $db) {}

    public function save(int $tenant,int $product,array $input): void
    {
        $values=[];
        foreach(self::LABELS as $key=>$label){
            $value=trim((string)($input[$key]??'0'));
            if(!preg_match($key==='weight'?'/^\d{1,7}(\.\d{1,3})?$/D':'/^\d{1,8}(\.\d{1,2})?$/D',$value)||($key==='vat_rate'&&(float)$value>100))throw new \InvalidArgumentException('Geçersiz '.$label);
            $values[]=$value;
        }
        $this->db->execute('INSERT INTO product_specs(tenant_id,product_id,vat_rate,weight,length_cm,width_cm,height_cm,desi) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE vat_rate=VALUES(vat_rate),weight=VALUES(weight),length_cm=VALUES(length_cm),width_cm=VALUES(width_cm),height_cm=VALUES(height_cm),desi=VALUES(desi)',[$tenant,$product,...$values]);
    }

    public function cost(int $tenant,int $variant,string $cost): void
    {
        if($cost==='')$this->db->execute('DELETE FROM variant_costs WHERE tenant_id=? AND variant_id=?',[$tenant,$variant]);
        else $this->db->execute('INSERT INTO variant_costs(tenant_id,variant_id,cost) VALUES(?,?,?) ON DUPLICATE KEY UPDATE cost=VALUES(cost)',[$tenant,$variant,Catalog::money($cost)]);
    }

    public function read(int $tenant,int $product): array
    {
        return $this->db->one('SELECT * FROM product_specs WHERE tenant_id=? AND product_id=?',[$tenant,$product])??[];
    }
}
