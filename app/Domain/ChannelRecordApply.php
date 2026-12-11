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
            }elseif($row['kind']==='return')$local=$this->linkReturn($tenant,$row,$data);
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

    private function linkReturn(int $tenant,array $row,array $data): int
    {
        if($row['local_id'])return (int)$row['local_id'];
        if(($data['refund_reference']??'')!==''&&$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND reference=?',[$tenant,$data['refund_reference']]))throw new HttpError(409,'Bu ödeme iadesi zaten yerel kayıtta mevcut.');
        if(in_array($data['status'],['cancelled','rejected'],true))throw new HttpError(409,'İptal/reddedilmiş uzak iade için yeni yerel talep açılmaz.');
        $order=$this->order($tenant,(int)$row['connection_id'],$data['order_external_id']);
        $lines=$this->db->all('SELECT i.id FROM order_items i JOIN variants v ON v.tenant_id=i.tenant_id AND v.id=i.variant_id WHERE i.tenant_id=? AND i.order_id=? AND v.sku=?',[$tenant,$order,$data['sku']]);
        if(count($lines)!==1)throw new HttpError(422,'Uzak iade SKU bilgisi tek sipariş kalemiyle eşleşmiyor.');
        // Provider state alone never proves physical receipt or authorizes a local refund.
        return (new ReturnRequests($this->db))->create($tenant,(int)$lines[0]['id'],$data['quantity'],$data['reason'],'Uzak iade: '.$row['external_id']);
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
