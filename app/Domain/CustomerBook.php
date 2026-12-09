<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{AuditChanges,Database,HttpError};

final class CustomerBook
{
    public const CUSTOMER_FIELDS=['customer_name'=>'Müşteri adı / unvan','customer_email'=>'E-posta','customer_phone'=>'Telefon','tax_number'=>'Vergi / kimlik numarası','tax_office'=>'Vergi dairesi'];
    public const ADDRESS_FIELDS=['billing_address'=>'Fatura adresi','shipping_address'=>'Teslimat adresi','shipping_city'=>'İl','shipping_district'=>'İlçe','shipping_postcode'=>'Posta kodu','shipping_country'=>'Ülke kodu'];
    public function __construct(private Database $db) {}

    public function save(int $tenant,int $id,array $input,?int $actor=null): int
    {
        $values=array_intersect_key(OrderData::normalize($input),self::CUSTOMER_FIELDS);
        if($values['customer_name']==='')throw new \InvalidArgumentException('Müşteri adı gerekli.');
        return $this->db->transaction(function()use($tenant,$id,$values,$actor){
            $this->lockTenant($tenant);
            if($id)$this->requireMutable($tenant,$id);
            if($id){
                $before=$this->db->one('SELECT * FROM customers WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
                if(!$before)throw new HttpError(404,'Müşteri bulunamadı.');
                $this->db->execute('UPDATE customers SET customer_name=?,customer_email=?,customer_phone=?,tax_number=?,tax_office=? WHERE tenant_id=? AND id=?',[...array_values($values),$tenant,$id]);
                AuditChanges::record($this->db,$tenant,$actor,'customer',$id,$before,$values+$before);
                return $id;
            }
            $this->db->execute('INSERT INTO customers(tenant_id,customer_name,customer_email,customer_phone,tax_number,tax_office) VALUES(?,?,?,?,?,?)',[$tenant,...array_values($values)]);
            $id=$this->db->id();
            AuditChanges::record($this->db,$tenant,$actor,'customer',$id,[],$values+['active'=>1]);
            return $id;
        });
    }

    public function address(int $tenant,int $customer,int $id,array $input,?int $actor=null): int
    {
        $label=trim((string)($input['label']??''));
        $values=array_intersect_key(OrderData::normalize($input),self::ADDRESS_FIELDS);
        if($label===''||strlen($label)>120||$values['billing_address']===''||$values['shipping_address']==='')throw new \InvalidArgumentException('Adres adı, fatura ve teslimat adresi gerekli.');
        return $this->db->transaction(function()use($tenant,$customer,$id,$label,$values,$actor){
            $this->lockTenant($tenant);
            $this->requireMutable($tenant,$customer);
            if(!$this->db->one('SELECT id FROM customers WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$customer]))throw new HttpError(404,'Müşteri bulunamadı.');
            if($id){
                $before=$this->db->one('SELECT * FROM customer_addresses WHERE tenant_id=? AND customer_id=? AND id=? FOR UPDATE',[$tenant,$customer,$id]);
                if(!$before)throw new HttpError(404,'Adres bulunamadı.');
                $this->db->execute('UPDATE customer_addresses SET label=?,billing_address=?,shipping_address=?,shipping_city=?,shipping_district=?,shipping_postcode=?,shipping_country=? WHERE tenant_id=? AND id=?',[$label,...array_values($values),$tenant,$id]);
                AuditChanges::record($this->db,$tenant,$actor,'customer_address',$id,['label'=>$before['label']]+$before,['label'=>$label]+$values+$before);
                return $id;
            }
            $this->db->execute('INSERT INTO customer_addresses(tenant_id,customer_id,label,billing_address,shipping_address,shipping_city,shipping_district,shipping_postcode,shipping_country) VALUES(?,?,?,?,?,?,?,?,?)',[$tenant,$customer,$label,...array_values($values)]);
            $id=$this->db->id();
            AuditChanges::record($this->db,$tenant,$actor,'customer_address',$id,[],['label'=>$label]+$values+['active'=>1]);
            return $id;
        });
    }

    public function toggle(int $tenant,string $kind,int $id,?int $actor=null): void
    {
        $table=['customer'=>'customers','address'=>'customer_addresses'][$kind]??null;
        if(!$table)throw new HttpError(422,'Geçersiz kayıt türü.');
        $entity=$kind==='customer'?'customer':'customer_address';
        $this->db->transaction(function()use($tenant,$table,$entity,$id,$actor){
            $this->lockTenant($tenant);
            $customer=$table==='customers'?$id:(int)($this->db->one('SELECT customer_id FROM customer_addresses WHERE tenant_id=? AND id=?',[$tenant,$id])['customer_id']??0);
            $this->requireMutable($tenant,$customer);
            $before=$this->db->one("SELECT active FROM $table WHERE tenant_id=? AND id=? FOR UPDATE",[$tenant,$id]);
            if(!$before)throw new HttpError(404,'Kayıt bulunamadı.');
            $active=1-(int)$before['active'];
            $this->db->execute("UPDATE $table SET active=? WHERE tenant_id=? AND id=?",[$active,$tenant,$id]);
            AuditChanges::record($this->db,$tenant,$actor,$entity,$id,$before,['active'=>$active]);
        });
    }

    private function lockTenant(int $tenant): void
    {
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Etkin firma gerekli.');
    }

    private function requireMutable(int $tenant,int $customer): void
    {
        if(!$this->db->one('SELECT id FROM customers WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$customer]))throw new HttpError(404,'Müşteri bulunamadı.');
        if($this->db->one('SELECT customer_id FROM customer_privacy_erasure WHERE tenant_id=? AND customer_id=?',[$tenant,$customer]))throw new HttpError(409,'Kimlik bilgileri temizlenmiş müşteri düzenlenemez.');
    }

    public function rows(int $tenant,string $q=''): array
    {
        $q='%'.substr(trim($q),0,150).'%';
        return $this->db->all('SELECT c.*,EXISTS(SELECT 1 FROM customer_privacy_erasure e WHERE e.tenant_id=c.tenant_id AND e.customer_id=c.id) erased FROM customers c WHERE tenant_id=? AND (customer_name LIKE ? OR customer_email LIKE ? OR customer_phone LIKE ?) ORDER BY customer_name,id LIMIT 100',[$tenant,$q,$q,$q]);
    }

    public function addresses(int $tenant,int $customer): array
    {
        return $this->db->all('SELECT * FROM customer_addresses WHERE tenant_id=? AND customer_id=? ORDER BY label,id',[$tenant,$customer]);
    }

    public function options(int $tenant): array
    {
        return $this->db->all("SELECT a.id,CONCAT(c.customer_name,' / ',a.label) name FROM customer_addresses a JOIN customers c ON c.tenant_id=a.tenant_id AND c.id=a.customer_id WHERE a.tenant_id=? AND a.active=1 AND c.active=1 ORDER BY c.customer_name,a.label LIMIT 500",[$tenant]);
    }

    public function snapshot(int $tenant,int $address): array
    {
        $row=$this->db->one('SELECT c.customer_name,c.customer_email,c.customer_phone,c.tax_number,c.tax_office,a.billing_address,a.shipping_address,a.shipping_city,a.shipping_district,a.shipping_postcode,a.shipping_country FROM customer_addresses a JOIN customers c ON c.tenant_id=a.tenant_id AND c.id=a.customer_id WHERE a.tenant_id=? AND a.id=? AND a.active=1 AND c.active=1'.($this->db->pdo->inTransaction()?' FOR SHARE':''),[$tenant,$address]);
        if(!$row)throw new HttpError(404,'Etkin müşteri adresi bulunamadı.');
        return $row;
    }

    public function link(int $tenant,int $order,int $address): void
    {
        $this->db->execute('INSERT INTO order_customer_links(tenant_id,order_id,address_id) VALUES(?,?,?)',[$tenant,$order,$address]);
    }
}
