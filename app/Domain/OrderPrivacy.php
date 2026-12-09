<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

final class OrderPrivacy
{
    public function __construct(private Database $db) {}

    private function authorize(int $tenant,int $actor): void
    {
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Etkin firma gerekli.');
        if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner' FOR UPDATE",[$tenant,$actor]))throw new HttpError(403,'Firma sahibi yetkisi gerekli.');
    }

    private function order(int $tenant,int $order): array
    {
        $row=$this->db->one('SELECT o.id,o.source,o.external_id,o.status,o.total,o.created_at,d.* FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.id=? FOR UPDATE',[$tenant,$order]);
        if(!$row)throw new HttpError(404,'Sipariş bulunamadı.');
        return $row;
    }

    public function export(int $tenant,int $actor,int $order): array
    {
        return $this->db->transaction(function()use($tenant,$actor,$order){
            $this->authorize($tenant,$actor);
            $row=$this->order($tenant,$order);
            $items=$this->db->all('SELECT i.id,v.sku,i.quantity,i.unit_price FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.order_id=? ORDER BY i.id',[$tenant,$order]);
            $notes=$this->db->all("SELECT id,body,created_at FROM order_history WHERE tenant_id=? AND order_id=? AND event_type='note' ORDER BY id LIMIT 5001",[$tenant,$order]);
            $returns=$this->db->all('SELECT id,item_id,quantity,reason,description,status,created_at FROM return_requests WHERE tenant_id=? AND order_id=? ORDER BY id LIMIT 5001',[$tenant,$order]);
            if(count($notes)>5000||count($returns)>5000)throw new HttpError(409,'Kayıt sınırı aşıldı; kontrollü veri talebi gerekli.');
            $erased=$this->db->one('SELECT erased_at FROM order_privacy_erasure WHERE tenant_id=? AND order_id=?',[$tenant,$order]);
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.order_export',(string)$order);
            return ['format'=>1,'order'=>array_diff_key($row,array_flip(['commission','shipping_cost','other_cost'])),'items'=>$items,'notes'=>$notes,'return_requests'=>$returns,'erased_at'=>$erased['erased_at']??null,'scope'=>'Core order snapshot and operational notes. Review third-party data before disclosure. Provider documents and archives require separate review.'];
        });
    }

    public function erase(int $tenant,int $actor,int $order): bool
    {
        return $this->db->transaction(function()use($tenant,$actor,$order){
            $this->authorize($tenant,$actor);
            if(!$this->clearLocked($tenant,$this->order($tenant,$order)))throw new HttpError(409,'Açık, ödenmiş veya belge/sağlayıcı bağlantılı kayıtlar saklama incelemesi gerektirir.');
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.order_erasure',(string)$order);
            return true;
        });
    }

    /** Caller holds the tenant and order locks and has verified owner authority. */
    public function clearLocked(int $tenant,array $row): bool
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Privacy transaction required.');
        $id=(int)$row['order_id'];
        if((int)$row['tenant_id']!==$tenant)throw new \LogicException('Privacy tenant mismatch.');
        if($this->db->one('SELECT order_id FROM order_privacy_erasure WHERE tenant_id=? AND order_id=?',[$tenant,$id]))return true;
        if($row['status']!=='cancelled'||$row['paid_at']!==null||!in_array($row['source'],['manual','api'],true))return false;
        foreach(['documents','shipments','partial_shipments','return_requests','order_returns'] as $table)
            if($this->db->one("SELECT id FROM $table WHERE tenant_id=? AND order_id=? LIMIT 1",[$tenant,$id]))return false;
        $this->db->execute("UPDATE order_details SET customer_name='',customer_email='',customer_phone='',tax_number='',tax_office='',billing_address='',shipping_address='',shipping_city='',shipping_district='',shipping_postcode='',shipping_country='ZZ' WHERE tenant_id=? AND order_id=?",[$tenant,$id]);
        $this->db->execute("UPDATE order_history SET body='[redacted]' WHERE tenant_id=? AND order_id=? AND event_type='note'",[$tenant,$id]);
        $this->db->execute('INSERT INTO order_privacy_erasure(tenant_id,order_id) VALUES(?,?)',[$tenant,$id]);
        return true;
    }
}
