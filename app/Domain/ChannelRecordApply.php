<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class ChannelRecordApply
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function apply(int $tenant,string $module,int $id,int $local=0,string $evidence='',string $snapshotHash='',?array $actor=null): int
    {
        return $this->db->transaction(function()use($tenant,$module,$id,$local,$evidence,$snapshotHash,$actor){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=(new ChannelRecords($this->db,$this->registry))->locked($tenant,$module,$id);
            $data=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            $connection=(int)$row['connection_id'];
            if(in_array($row['kind'],['category','brand'],true)){
                if($local<1)throw new HttpError(422,'Yerel kayıt seçin.');
                (new Mappings($this->db,$this->registry))->save($tenant,$module,$connection,$row['kind'],$local,$row['external_id']);
            }elseif($row['kind']==='return'){
                $local=$this->linkReturn($tenant,$row,$data,$local,$evidence,$snapshotHash,$actor);
                $packages=new ProviderReturnPackages($this->db);
                if(isset($data['carrier_packages'])){
                    $order=$this->order($tenant,$connection,$data['order_external_id']);
                    $request=$this->db->one('SELECT status FROM return_requests WHERE tenant_id=? AND id=?',[$tenant,$local]);
                    if($request&&$request['status']==='completed'&&!$packages->bound($tenant,$local))$this->ownerEvidence($tenant,$row,$evidence,$snapshotHash,$actor);
                    $legacy=$this->db->one("SELECT h.*,l.quantity held_quantity,l.refund_amount,l.return_request_id FROM provider_cancellation_shipment_holds h JOIN provider_custody_return_links l ON l.tenant_id=h.tenant_id AND l.connection_id=h.connection_id AND l.external_id=h.external_id AND l.claim_id=h.claim_id WHERE h.tenant_id=? AND h.connection_id=? AND h.external_id=? AND l.refund_reference=? FOR UPDATE",[$tenant,$connection,$data['order_external_id'],$data['refund_reference']]);
                    if($legacy){
                        $q=$this->db->one('SELECT item_id,quantity,status FROM return_requests WHERE tenant_id=? AND id=? AND order_id=? FOR UPDATE',[$tenant,$local,$order]);
                        if(!$q||(int)$legacy['held_quantity']!==$data['quantity']||(int)$q['quantity']!==$data['quantity']||Money::minor($legacy['refund_amount'])!==Money::minor($data['refund_amount'])||($legacy['return_request_id']!==null&&(int)$legacy['return_request_id']!==$local)||$packages->bound($tenant,$local)||(new ProviderCustodyPackages($this->db))->validate($legacy,$order,(int)$q['item_id'],$data['quantity'],$q['status']==='completed')!==ProviderReturnPackages::normalize($data['carrier_packages'],$data['quantity']))throw new HttpError(409,'Eski taşıyıcı dağılımı yeni kanıtla eşleşmiyor.');
                    }else $packages->bind($tenant,$connection,$order,$local,$data);
                }elseif($packages->bound($tenant,$local))throw new HttpError(409,'Paket iade kanıtı kaldırılamaz.');
            }
            elseif($row['kind']==='settlement')$local=$this->settlement($tenant,$row,$data,$evidence,$snapshotHash,$actor);
            else throw new HttpError(422,'Bu kayıt için yerel aktarım desteklenmiyor.');
            $this->db->execute('UPDATE channel_records SET local_id=? WHERE tenant_id=? AND id=?',[$local,$tenant,$id]);
            return $local;
        });
    }

    private function order(int $tenant,int $connection,string $external): int
    {
        $row=$this->db->one("SELECT id FROM orders WHERE tenant_id=? AND source=? AND external_id=? AND status='paid' FOR UPDATE",[$tenant,'connection:'.$connection,$external]);
        if(!$row)throw new HttpError(422,'Önce uzak siparişi aktarın ve ödeme durumunu doğrulayın.');
        return (int)$row['id'];
    }

    private function ownerEvidence(int $tenant,array $row,string $evidence,string $snapshotHash,?array $actor): void
    {
        if(($actor['role']??'')!=='owner'||(int)($actor['tenant_id']??0)!==$tenant||trim($evidence)===''||strlen($evidence)>190||preg_match('/[\x00-\x1f\x7f]/',$evidence)||!hash_equals(hash('sha256',$row['payload']),$snapshotHash))throw new HttpError(409,'Güncel sağlayıcı kanıtı ve firma sahibi onayı gerekli.');
        $identity=(new \KodPazar\Core\ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id']);
        if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
    }

    private function linkReturn(int $tenant,array $row,array $data,int $local,string $evidence,string $snapshotHash,?array $actor): int
    {
        $order=$this->order($tenant,(int)$row['connection_id'],$data['order_external_id']);
        $selector=new ProviderReturnLine($this->db);$terms=$data['line_terms']??null;
        if($row['local_id']){
            $request=$this->db->one('SELECT id,item_id,quantity FROM return_requests WHERE tenant_id=? AND order_id=? AND id=? FOR UPDATE',[$tenant,$order,$row['local_id']]);
            if(!$request||(int)$request['quantity']!==$data['quantity']||($local!==0&&$local!==(int)$request['item_id']))throw new HttpError(409,'Uzak iade bağlantısı değiştirilemez.');
            $selector->select($tenant,$order,$data['sku'],$terms,(int)$request['item_id']);
            return (int)$request['id'];
        }
        if(in_array($data['status'],['cancelled','rejected'],true))throw new HttpError(409,'İptal/reddedilmiş uzak iade için yeni yerel talep açılmaz.');
        $existing=($data['refund_reference']??'')!==''?$this->db->one('SELECT * FROM order_returns WHERE tenant_id=? AND reference=? FOR UPDATE',[$tenant,$data['refund_reference']]):null;
        if($existing){
            $this->ownerEvidence($tenant,$row,$evidence,$snapshotHash,$actor);
            if((int)$existing['order_id']!==$order||($local!==0&&$local!==(int)$existing['item_id'])||(int)$existing['quantity']!==$data['quantity']||$data['status']!=='refunded'||!isset($data['refund_amount'])||Money::minor($existing['refund_amount'])!==Money::minor($data['refund_amount']))throw new HttpError(409,'Geçmiş iade tutarı, kalemi veya referansı eşleşmiyor.');
            $selector->select($tenant,$order,$data['sku'],$terms,(int)$existing['item_id']);
            $requests=$this->db->all("SELECT id FROM return_requests WHERE tenant_id=? AND order_id=? AND item_id=? AND resolution_id=? AND status='completed' AND quantity=? FOR UPDATE",[$tenant,$order,$existing['item_id'],$existing['id'],$existing['quantity']]);
            if(count($requests)!==1||$this->db->one("SELECT id FROM channel_records WHERE tenant_id=? AND kind='return' AND local_id=? FOR UPDATE",[$tenant,$requests[0]['id']]))throw new HttpError(409,'Geçmiş iade için tekil bağlantısız tamamlanmış talep gerekli.');
            \KodPazar\Core\Audit::record($this->db,$actor,'provider.return.legacy_link','record='.$row['id'].'; return='.$existing['id'].'; evidence='.hash('sha256',$evidence));
            return (int)$requests[0]['id'];
        }
        $hold=$this->db->one("SELECT h.item_id,l.quantity,l.refund_amount FROM provider_custody_return_links l JOIN provider_cancellation_shipment_holds h ON h.tenant_id=l.tenant_id AND h.connection_id=l.connection_id AND h.external_id=l.external_id AND h.claim_id=l.claim_id WHERE l.tenant_id=? AND l.connection_id=? AND l.external_id=? AND l.refund_reference=? FOR UPDATE",[$tenant,$row['connection_id'],$data['order_external_id'],$data['refund_reference']]);
        if($hold){
            if(($local!==0&&$local!==(int)$hold['item_id'])||(int)$hold['quantity']!==$data['quantity']||!isset($data['refund_amount'])||Money::minor($hold['refund_amount'])!==Money::minor($data['refund_amount']))throw new HttpError(409,'Paket iade kanıtı eşleşmiyor.');
            $local=(int)$hold['item_id'];
        }elseif($local!==0)$this->ownerEvidence($tenant,$row,$evidence,$snapshotHash,$actor);
        $item=$selector->select($tenant,$order,$data['sku'],$terms,$local);
        return (new ReturnRequests($this->db))->create($tenant,$item,$data['quantity'],$data['reason'],'Uzak iade: '.$row['external_id']);
    }

    private function settlement(int $tenant,array $row,array $data,string $evidence,string $snapshotHash,?array $actor): int
    {
        $connection=(int)$row['connection_id'];
        $order=$this->order($tenant,$connection,$data['order_external_id']);
        $check=(new ProviderSettlementReconciliation($this->db))->inspect(['tenant_id'=>$tenant,'connection_id'=>$connection],$data);
        $sum=0;
        foreach($data['receipts'] as $receipt)$sum+=Money::minor($receipt['amount']);
        if($sum>Money::minor($data['expected_amount'])||($data['status']==='settled'&&$sum!==Money::minor($data['expected_amount']))||($data['status']==='expected'&&$sum>0))throw new HttpError(409,'Sağlayıcı tahsilat toplamı tutarsız.');
        if(in_array($check['state'],['review','unmatched'],true)){
            $evidence=trim($evidence);
            if(($actor['role']??'')!=='owner'||(int)($actor['tenant_id']??0)!==$tenant||$evidence===''||strlen($evidence)>190||preg_match('/[\x00-\x1f\x7f]/',$evidence)||!hash_equals(hash('sha256',$row['payload']),$snapshotHash))throw new HttpError(409,'Güncel hakediş farkı için doğrulanmış ödeme belgesi referansı gerekli.');
            $identity=(new \KodPazar\Core\ModuleActorRevision($this->db))->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma sahibi etkin değil.');
            \KodPazar\Core\Audit::record($this->db,$actor,'provider.settlement.review','record='.$row['id'].'; snapshot='.$snapshotHash.'; evidence='.hash('sha256',$evidence));
        }
        $service=new Settlements($this->db,$this->registry);
        $existing=$this->db->one('SELECT * FROM settlement_records WHERE tenant_id=? AND connection_id=? AND order_id=? FOR UPDATE',[$tenant,$connection,$order]);
        if(!$existing)$id=$service->create($tenant,$order,$row['external_id'],$data['expected_amount'],$data['due_date'],'Doğrulanmış sağlayıcı aktarımı');
        else{
            if($existing['external_reference']!==$row['external_id']||Money::minor($existing['expected_amount'])!==Money::minor($data['expected_amount'])||$existing['due_date']!==$data['due_date'])throw new HttpError(409,'Mevcut hakediş farklı; manuel mutabakat gerekli.');
            $id=(int)$existing['id'];
        }
        $prefix='channel-'.$connection.'-';
        $remoteRefs=array_map(static fn($receipt)=>$prefix.hash('sha256',$receipt['reference']),$data['receipts']);
        foreach($this->db->all('SELECT reference FROM settlement_receipts WHERE tenant_id=? AND settlement_id=?',[$tenant,$id]) as $receipt)
            if(!in_array($receipt['reference'],$remoteRefs,true))throw new HttpError(409,'Manuel tahsilat ile sağlayıcı tahsilatı önce uzlaştırılmalı.');
        $receipts=new SettlementReceipts($this->db,$this->registry);
        foreach($data['receipts'] as $receipt)$receipts->add($tenant,$id,$prefix.hash('sha256',$receipt['reference']),$receipt['amount'],$receipt['paid_on']);
        if($data['status']==='settled')$receipts->close($tenant,$id);
        return $id;
    }
}
