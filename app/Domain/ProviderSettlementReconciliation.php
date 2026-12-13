<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class ProviderSettlementReconciliation
{
    public function __construct(private Database $db) {}

    public static function compare(array $remote,?array $local): array
    {
        $expected=Money::minor($remote['expected_amount']);
        $received=0;
        foreach($remote['receipts'] as $receipt)$received+=Money::minor($receipt['amount']);
        Money::decimal($received);
        $result=['state'=>'unmatched','local_net'=>null,'remote_expected'=>Money::decimal($expected),'remote_received'=>Money::decimal($received),'difference'=>null];
        if(!$local)return $result;
        $gross=Money::minor($local['total']);
        $fees=Money::minor($local['commission']??'0')+Money::minor($local['shipping_cost']??'0')+Money::minor($local['other_cost']??'0')+Money::minor($local['refund_amount']??'0');
        if($fees>$gross){$result['state']='review';return $result;}
        $net=$gross-$fees;
        $result['local_net']=Money::decimal($net);
        $delta=$expected-$net;
        $result['difference']=($delta<0?'-':'').Money::decimal(abs($delta));
        $breakdownMismatch=false;
        if(isset($remote['breakdown'])){
            foreach(['gross'=>'total','refund'=>'refund_amount','commission'=>'commission','shipping'=>'shipping_cost','other'=>'other_cost'] as $field=>$localField)
                if(Money::minor($remote['breakdown'][$field])!==Money::minor($local[$localField]??'0'))$breakdownMismatch=true;
            if(Money::minor($remote['breakdown']['withholding'])!==0)$breakdownMismatch=true;
        }
        if($breakdownMismatch||$delta!==0||$received>$expected||($remote['status']==='settled'&&$received!==$expected)||($remote['status']==='expected'&&$received>0)){
            $result['state']='review';return $result;
        }
        $result['state']=$remote['status']==='settled'?'matched':($received>0?'partial':'expected');
        return $result;
    }

    public function inspect(array $job,array $data): array
    {
        $local=$this->db->one("SELECT o.id,o.total,d.commission,d.shipping_cost,d.other_cost,COALESCE((SELECT SUM(r.refund_amount) FROM order_returns r WHERE r.tenant_id=o.tenant_id AND r.order_id=o.id),0) refund_amount FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.source=? AND o.external_id=? AND o.status='paid' FOR UPDATE",[$job['tenant_id'],'connection:'.$job['connection_id'],$data['order_external_id']]);
        $check=self::compare($data,$local);
        if($local&&$this->db->one('SELECT r.id FROM return_requests r JOIN order_items i ON i.id=r.item_id AND i.tenant_id=r.tenant_id WHERE r.tenant_id=? AND i.order_id=? AND r.status IN (\'requested\',\'approved\',\'received\') LIMIT 1',[$job['tenant_id'],$local['id']]))$check['state']='review';
        return $check;
    }

    public function record(array $job,array $data): void
    {
        $check=$this->inspect($job,$data);
        // This is an observation, never authority to create a receipt, refund or bank transfer.
        $this->db->execute('INSERT INTO provider_settlement_checks(tenant_id,connection_id,external_id,job_id,state,local_net,remote_expected,remote_received,difference) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE job_id=VALUES(job_id),state=VALUES(state),local_net=VALUES(local_net),remote_expected=VALUES(remote_expected),remote_received=VALUES(remote_received),difference=VALUES(difference),checked_at=NOW()',[$job['tenant_id'],$job['connection_id'],$data['external_id'],$job['id'],$check['state'],$check['local_net'],$check['remote_expected'],$check['remote_received'],$check['difference']]);
    }
}
