<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\{Database,HttpError};use KodPazar\Modules\Registry;
final class Fulfillment {
    private Database $db;private Registry $registry;
    public function __construct(Database $db,Registry $registry){$this->db=$db;$this->registry=$registry;}
    public function enqueue(int $tenant,string $moduleId,int $connection,int $order,string $kind): void {
        $module=$this->registry->require($tenant,$moduleId);$type=$module['type'];
        if($type==='invoice'&&in_array($kind,['e_invoice','e_archive','e_dispatch'],true)){$table='documents';$operation='create_document';}
        elseif($type==='shipping'&&$kind==='shipment'){$table='shipments';$operation='create_shipment';}
        else throw new HttpError(422,'İşlem türü geçersiz.');
        $allowed=false;foreach($this->registry->connections($tenant,$type) as $c)if((int)$c['id']===$connection&&$c['module_id']===$moduleId&&in_array($operation,$c['capabilities'],true))$allowed=true;
        if(!$allowed)throw new HttpError(403,'Bağlantı yetkisi bulunamadı.');
        $this->db->transaction(function()use($tenant,$connection,$order,$kind,$table,$operation){
            (new ShipmentCoverage($this->db))->lock($tenant,$order);
            if(!$this->db->one('SELECT id FROM orders WHERE tenant_id=? AND id=? AND status=\'paid\' FOR UPDATE',[$tenant,$order]))throw new HttpError(404,'Ödenmiş sipariş bulunamadı.');
            $details=$this->db->one('SELECT * FROM order_details WHERE tenant_id=? AND order_id=?',[$tenant,$order]);
            if(!$details||$details['customer_name']==='')throw new HttpError(422,'Sipariş müşteri bilgileri eksik.');
            if($table==='documents'&&($details['billing_address']===''||($kind==='e_invoice'&&$details['tax_number']==='')))throw new HttpError(422,'Fatura adresi veya vergi bilgileri eksik.');
            if($table==='shipments'&&($details['shipping_address']===''||$details['shipping_city']===''||$details['shipping_district']===''||$details['customer_phone']===''||((float)$details['shipping_desi']<=0&&(float)$details['shipping_weight']<=0)))throw new HttpError(422,'Gönderi adresi, telefon veya ölçü bilgileri eksik.');
            if(in_array($kind,['e_invoice','e_archive'],true)&&$this->db->one("SELECT id FROM documents WHERE tenant_id=? AND order_id=? AND kind IN ('e_invoice','e_archive')",[$tenant,$order]))throw new HttpError(409,'Sipariş için fatura kaydı zaten mevcut.');
            if($table==='shipments'&&$this->db->one('SELECT id FROM partial_shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]))throw new HttpError(409,'Parçalı gönderi geçmişi bulunan siparişe tam gönderi açılamaz.');
            if($table==='shipments'&&($this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND order_id=?',[$tenant,$order])||$this->db->one("SELECT id FROM return_requests WHERE tenant_id=? AND order_id=? AND status IN ('requested','approved','received')",[$tenant,$order])))throw new HttpError(409,'İade geçmişi veya açık iade bulunan sipariş için parçalı gönderi kullanın.');
            $existing=$table==='documents'?$this->db->one('SELECT id FROM documents WHERE tenant_id=? AND order_id=? AND kind=?',[$tenant,$order,$kind]):$this->db->one('SELECT id FROM shipments WHERE tenant_id=? AND order_id=?',[$tenant,$order]);if($existing)throw new HttpError(409,'Bu sipariş için işlem zaten oluşturulmuş.');
            if($table==='documents')$this->db->execute('INSERT INTO documents(tenant_id,connection_id,order_id,kind) VALUES(?,?,?,?)',[$tenant,$connection,$order,$kind]);else $this->db->execute('INSERT INTO shipments(tenant_id,connection_id,order_id) VALUES(?,?,?)',[$tenant,$connection,$order]);$id=$this->db->id();
            if($table==='shipments')(new ShippingTariffSnapshots($this->db))->capture($tenant,$connection,'full',$id,(string)$details['shipping_desi']);
            $payload=json_encode(['record_id'=>$id,'order_id'=>$order,'kind'=>$kind],JSON_THROW_ON_ERROR);$key=hash('sha256',$tenant.'|'.$operation.'|'.$order.'|'.$kind);
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,$payload,$key]);
        });
    }
}
