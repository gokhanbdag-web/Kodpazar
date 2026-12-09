<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

final class CustomerPrivacy
{
    public function __construct(private Database $db) {}

    private function authorize(int $tenant,int $actor): void
    {
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Etkin firma gerekli.');
        if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner' FOR UPDATE",[$tenant,$actor]))throw new HttpError(403,'Firma sahibi yetkisi gerekli.');
    }

    private function customer(int $tenant,int $customer): array
    {
        $row=$this->db->one('SELECT * FROM customers WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$customer]);
        if(!$row)throw new HttpError(404,'Müşteri bulunamadı.');
        return $row;
    }

    private function linked(int $tenant,int $customer): array
    {
        return $this->db->all('SELECT o.id,o.source,o.external_id,o.status,o.total,o.created_at,d.* FROM order_customer_links l JOIN customer_addresses a ON a.tenant_id=l.tenant_id AND a.id=l.address_id JOIN orders o ON o.tenant_id=l.tenant_id AND o.id=l.order_id JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE l.tenant_id=? AND a.customer_id=? ORDER BY o.id LIMIT 5001 FOR UPDATE',[$tenant,$customer]);
    }

    public function export(int $tenant,int $actor,int $customer): array
    {
        return $this->db->transaction(function()use($tenant,$actor,$customer){
            $this->authorize($tenant,$actor);
            $row=$this->customer($tenant,$customer);
            $addresses=$this->db->all('SELECT * FROM customer_addresses WHERE tenant_id=? AND customer_id=? ORDER BY id LIMIT 5001',[$tenant,$customer]);
            $orders=$this->linked($tenant,$customer);
            if(count($addresses)>5000||count($orders)>5000)throw new HttpError(409,'Kayıt sınırı aşıldı; kontrollü veri talebi gerekli.');
            $erased=$this->db->one('SELECT erased_at FROM customer_privacy_erasure WHERE tenant_id=? AND customer_id=?',[$tenant,$customer]);
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.customer_export',(string)$customer);
            return ['format'=>1,'customer'=>$row,'addresses'=>$addresses,'linked_orders'=>$orders,'erased_at'=>$erased['erased_at']??null,'scope'=>'Core address book and explicitly linked order snapshots. External provider data, unlinked orders, financial artifacts and backups require separate review.'];
        });
    }

    /** Clear only address-book copies and non-financial cancelled local snapshots.
     * The owner must separately decide retention obligations for other data.
     */
    public function erase(int $tenant,int $actor,int $customer): array
    {
        return $this->db->transaction(function()use($tenant,$actor,$customer){
            $this->authorize($tenant,$actor);
            $this->customer($tenant,$customer);
            if($this->db->one('SELECT customer_id FROM customer_privacy_erasure WHERE tenant_id=? AND customer_id=?',[$tenant,$customer]))return ['already_erased'=>true,'redacted_orders'=>0,'retained_orders'=>0];
            $orders=$this->linked($tenant,$customer);
            if(count($orders)>5000)throw new HttpError(409,'Kayıt sınırı aşıldı; kontrollü veri talebi gerekli.');
            foreach($orders as $order){
                if($order['status']==='pending')throw new HttpError(409,'Önce açık siparişi sonuçlandırın.');
            }
            $redacted=0;$retained=0;
            foreach($orders as $order){
                $id=(int)$order['order_id'];
                if($order['status']!=='cancelled'||$order['paid_at']!==null||!in_array($order['source'],['manual','api'],true)
                    ||$this->db->one('SELECT id FROM documents WHERE tenant_id=? AND order_id=? LIMIT 1',[$tenant,$id])
                    ||$this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=? LIMIT 1',[$tenant,$id])
                    ||$this->db->one('SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=? LIMIT 1',[$tenant,$id])
                    ||$this->db->one('SELECT id FROM return_requests WHERE tenant_id=? AND order_id=? LIMIT 1',[$tenant,$id])){
                    $retained++;continue;
                }
                $this->db->execute("UPDATE order_details SET customer_name='',customer_email='',customer_phone='',tax_number='',tax_office='',billing_address='',shipping_address='',shipping_city='',shipping_district='',shipping_postcode='',shipping_country='ZZ' WHERE tenant_id=? AND order_id=?",[$tenant,$id]);
                $redacted++;
            }
            $this->db->execute("UPDATE customers SET customer_name=?,customer_email='',customer_phone='',tax_number='',tax_office='',active=0 WHERE tenant_id=? AND id=?",['Anonim müşteri #'.$customer,$tenant,$customer]);
            $this->db->execute("UPDATE customer_addresses SET label=CONCAT('Anonim adres #',id),billing_address='',shipping_address='',shipping_city='',shipping_district='',shipping_postcode='',shipping_country='ZZ',active=0 WHERE tenant_id=? AND customer_id=?",[$tenant,$customer]);
            $this->db->execute('INSERT INTO customer_privacy_erasure(tenant_id,customer_id) VALUES(?,?)',[$tenant,$customer]);
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.customer_erasure','Customer '.$customer.'; redacted '.$redacted.'; retained '.$retained);
            return ['already_erased'=>false,'redacted_orders'=>$redacted,'retained_orders'=>$retained];
        });
    }
}
