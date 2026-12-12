<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Bind signed provider return evidence to exact carrier packages before physical receipt. */
final class ProviderReturnPackages
{
    public function __construct(private Database $db){}

    public static function normalize($raw,int $quantity): array
    {
        if(!is_array($raw)||!$raw||array_keys($raw)!==range(0,count($raw)-1))throw new \InvalidArgumentException('Invalid return package allocation.');
        return ProviderCustodyPackages::normalize(json_encode($raw,JSON_THROW_ON_ERROR),$quantity);
    }

    private static function fingerprint(array $data): string
    {
        if(!isset($data['carrier_packages'],$data['refund_amount'],$data['line_terms'])||($data['refund_reference']??'')==='')throw new HttpError(409,'Taşıyıcı iadesi için eksiksiz ödeme ve kalem kanıtı gerekli.');
        return hash('sha256',json_encode([
            $data['order_external_id'],$data['sku'],(int)$data['quantity'],
            ProviderCancellationParts::reference($data['refund_reference']),
            Money::decimal(Money::minor($data['refund_amount'])),ProviderReturnLine::terms($data),
            self::normalize($data['carrier_packages'],(int)$data['quantity'])
        ],JSON_THROW_ON_ERROR));
    }

    public function bound(int $tenant,int $request): bool
    {
        return $this->db->one('SELECT request_id FROM provider_return_package_evidence WHERE tenant_id=? AND request_id=?',[$tenant,$request])!==null;
    }

    public function bind(int $tenant,int $connection,int $order,int $request,array $data): void
    {
        (new ShipmentCoverage($this->db))->lock($tenant,$order);
        $q=$this->db->one('SELECT * FROM return_requests WHERE tenant_id=? AND order_id=? AND id=? FOR UPDATE',[$tenant,$order,$request]);
        if(!$q||(int)$q['quantity']!==(int)$data['quantity']||!in_array($q['status'],['requested','approved','received','completed'],true))throw new HttpError(409,'İade talebi paket kanıtına uygun değil.');
        $item=(int)$q['item_id'];
        (new ProviderReturnLine($this->db))->select($tenant,$order,$data['sku'],ProviderReturnLine::terms($data),$item);
        $hash=self::fingerprint($data);
        $previous=$this->db->one('SELECT * FROM provider_return_package_evidence WHERE tenant_id=? AND request_id=? FOR UPDATE',[$tenant,$request]);
        if($previous){
            if((int)$previous['connection_id']!==$connection||!hash_equals($previous['evidence_hash'],$hash))throw new HttpError(409,'Paket iade kanıtı değiştirilemez.');
            return;
        }
        if($q['status']==='received')throw new HttpError(409,'Fiziksel teslimden sonra yeni paket kanıtı bağlanamaz.');
        // Both ledgers may coexist for disjoint refund references and capacity.
        if($this->db->one('SELECT claim_id FROM provider_custody_return_links WHERE tenant_id=? AND refund_reference=? FOR UPDATE',[$tenant,$data['refund_reference']]))throw new HttpError(409,'Ödeme referansı eski taşıyıcı incelemesine bağlı.');
        if($this->db->one('SELECT request_id FROM provider_return_package_evidence WHERE tenant_id=? AND refund_reference=? FOR UPDATE',[$tenant,$data['refund_reference']]))throw new HttpError(409,'Ödeme referansı başka iadeye bağlı.');
        $existing=$q['status']==='completed'?(int)$q['resolution_id']:0;
        if($existing){
            $old=$this->db->one('SELECT r.id FROM order_returns r JOIN return_shipment_coverage c ON c.return_id=r.id WHERE r.tenant_id=? AND r.order_id=? AND r.item_id=? AND r.id=? AND r.reference=? AND r.quantity=? AND r.refund_amount=? AND c.delivered_quantity=r.quantity FOR UPDATE',[$tenant,$order,$item,$existing,$data['refund_reference'],$data['quantity'],$data['refund_amount']]);
            if(!$old||$data['status']!=='refunded')throw new HttpError(409,'Geçmiş fiziksel iade kanıtı eksik.');
        }elseif($this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=? FOR UPDATE',[$tenant,$data['refund_reference']]))throw new HttpError(409,'Ödeme referansı kullanılmış.');
        if($this->db->one("SELECT r.id FROM order_returns r LEFT JOIN return_shipment_coverage c ON c.return_id=r.id LEFT JOIN return_requests q ON q.tenant_id=r.tenant_id AND q.resolution_id=r.id LEFT JOIN provider_return_package_evidence e ON e.tenant_id=q.tenant_id AND e.request_id=q.id LEFT JOIN provider_custody_return_links l ON l.tenant_id=q.tenant_id AND l.return_request_id=q.id WHERE r.tenant_id=? AND r.item_id=? AND r.id<>? AND (c.return_id IS NULL OR c.delivered_quantity>0) AND e.request_id IS NULL AND l.claim_id IS NULL LIMIT 1",[$tenant,$item,$existing]))throw new HttpError(409,'Diğer geçmiş fiziksel iadelerin paket kanıtı belirsiz.');
        $packages=new ProviderCustodyPackages($this->db);$verified=[];
        foreach(self::normalize($data['carrier_packages'],(int)$data['quantity']) as $part){
            $ship=$packages->evidence($tenant,$order,$item,$part['quantity'],$part['reference']);
            if(!$existing&&!$this->db->one('SELECT id FROM connections WHERE tenant_id=? AND id=? AND active=1',[$tenant,$ship['connection_id']]))throw new HttpError(409,'Etkin taşıyıcı bağlantısı gerekli.');
            if($existing&&!in_array($ship['status'],['delivered','returned'],true))throw new HttpError(409,'Geçmiş paket dönüşü doğrulanmadı.');
            $packages->capacity($tenant,$item,$ship,$part['quantity']);
            $verified[]=$ship+['allocated'=>$part['quantity'],'reference'=>$part['reference']];
        }
        $this->db->execute('INSERT INTO provider_return_package_evidence(tenant_id,request_id,connection_id,order_id,item_id,refund_reference,evidence_hash) VALUES(?,?,?,?,?,?,?)',[$tenant,$request,$connection,$order,$item,$data['refund_reference'],$hash]);
        foreach($verified as $ship)$this->db->execute('INSERT INTO provider_return_package_allocations(tenant_id,request_id,shipment_kind,shipment_id,carrier_connection_id,carrier_reference,quantity) VALUES(?,?,?,?,?,?,?)',[$tenant,$request,$ship['kind'],$ship['id'],$ship['connection_id'],$ship['reference'],$ship['allocated']]);
    }

    public function verify(int $tenant,int $order,int $item,int $request,int $quantity,bool $completed=false): bool
    {
        $bound=$this->db->one('SELECT * FROM provider_return_package_evidence WHERE tenant_id=? AND request_id=? FOR UPDATE',[$tenant,$request]);
        if(!$bound)return false;
        if((int)$bound['order_id']!==$order||(int)$bound['item_id']!==$item)throw new HttpError(409,'Paket iade kalemi değişmiş.');
        $links=$this->db->all("SELECT c.payload,c.connection_id FROM channel_records c JOIN return_requests q ON q.tenant_id=c.tenant_id AND q.id=c.local_id WHERE c.tenant_id=? AND c.kind='return' AND q.id=? AND q.order_id=? AND q.item_id=? AND q.quantity=? AND q.status IN ('approved','received','completed') FOR UPDATE",[$tenant,$request,$order,$item,$quantity]);
        if(count($links)!==1||(int)$links[0]['connection_id']!==(int)$bound['connection_id'])throw new HttpError(409,'Tek sağlayıcı iade bağlantısı gerekli.');
        $data=json_decode($links[0]['payload'],true,32,JSON_THROW_ON_ERROR);
        if($data['status']!=='refunded'||!hash_equals($bound['evidence_hash'],self::fingerprint($data)))throw new HttpError(409,'Paket iade kanıtı değişmiş veya ödeme iadesi doğrulanmadı.');
        $rows=$this->db->all('SELECT * FROM provider_return_package_allocations WHERE tenant_id=? AND request_id=? ORDER BY carrier_reference FOR UPDATE',[$tenant,$request]);
        $parts=[];$packages=new ProviderCustodyPackages($this->db);
        foreach($rows as $row){
            $qty=(int)$row['quantity'];$ref=$row['carrier_reference'];
            $ship=$packages->evidence($tenant,$order,$item,$qty,$ref);
            if($ship['kind']!==$row['shipment_kind']||(int)$ship['id']!==(int)$row['shipment_id']||(int)$ship['connection_id']!==(int)$row['carrier_connection_id']||!in_array($ship['status'],['delivered','returned'],true))throw new HttpError(409,'Tüm taşıyıcı paketleri teslim veya dönüş durumunda olmalıdır.');
            $parts[]=['reference'=>$ref,'quantity'=>$qty];
        }
        usort($parts,static fn($a,$b)=>strcmp($a['reference'],$b['reference']));
        if($parts!==self::normalize($data['carrier_packages'],$quantity))throw new HttpError(409,'Paket dağılımı değişmiş.');
        if($completed&&!$this->db->one("SELECT id FROM return_requests WHERE tenant_id=? AND id=? AND status='completed'",[$tenant,$request]))throw new HttpError(409,'Fiziksel iade tamamlanmamış.');
        return true;
    }
}
