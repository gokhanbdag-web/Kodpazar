<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class SaasFinanceReport
{
    private SaasContractMetrics $contracts;
    private SaasCashLedger $cash;
    public function __construct(private Database $db)
    {
        BillingGuard::paidMode();
        $this->contracts=new SaasContractMetrics($db);$this->cash=new SaasCashLedger($db);
    }

    private function summary(string $start,string $end,SaasFinanceRange $r): array
    {
        return $this->contracts->movement($start,$end,$r->plan,$r->tenant)
            +$this->contracts->renewals($start,$end,$r->plan,$r->tenant)
            +$this->cash->totals($start,$end,$r->plan,$r->tenant);
    }

    public function read(SaasFinanceRange $r,bool $export=false): array
    {
        return $this->db->transaction(function()use($r,$export){
            $current=$this->summary($r->start,$r->end,$r);
            $previous=$this->summary($r->previous,$r->start,$r);
            $monthly=[];
            foreach($r->months() as $month)$monthly[]=$month+$this->summary($month['start'],$month['end'],$r);
            $contracts=array_column($this->contracts->byPlan($r->start,$r->end,$r->plan,$r->tenant),null,'plan_id');
            $cash=array_column($this->cash->byPlan($r->start,$r->end,$r->plan,$r->tenant),null,'plan_id');
            $plans=$this->db->all('SELECT id,name FROM plans ORDER BY name,id');
            $byPlan=[];
            foreach($plans as $plan){
                $id=$plan['id'];
                if(!isset($contracts[$id])&&!isset($cash[$id]))continue;
                $byPlan[]=['plan_id'=>$id,'plan'=>$plan['name']]+($contracts[$id]??['customers'=>0,'mrr'=>'0.00','arr'=>'0.00'])+($cash[$id]??['payments'=>0,'amount'=>'0.00']);
            }
            $limit=$export?10001:51;$offset=$export?0:($r->page-1)*50;
            $payments=$this->cash->history($r,$limit,$offset);
            $changes=$this->contracts->history($r,$limit,$offset);
            if($export&&count($payments)+count($changes)>9500)throw new HttpError(422,'Dışa aktarma sınırı aşıldı; tarih veya firma filtresini daraltın.');
            $more=count($payments)>50||count($changes)>50;
            if(!$export){$payments=array_slice($payments,0,50);$changes=array_slice($changes,0,50);}
            $legacy=$this->contracts->legacyCount($r->plan,$r->tenant);
            $tenants=$export?[]:$this->db->all('SELECT id,name FROM tenants ORDER BY id DESC LIMIT 200');
            return compact('current','previous','monthly','byPlan','payments','changes','legacy','more','plans','tenants');
        });
    }
}
