<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class SaasFinanceRange
{
    public function __construct(public string $from,public string $to,public string $start,public string $end,
        public string $previous,public int $plan,public int $tenant,public string $paymentState,public int $page) {}

    public static function read(Database $db,array $query): self
    {
        BillingGuard::paidMode();
        $now=new \DateTimeImmutable($db->one('SELECT NOW() stamp')['stamp']);
        $today=$now->format('Y-m-d');
        $from=$query['from']??$now->modify('first day of this month')->format('Y-m-d');
        $to=$query['to']??$today;
        foreach([$from,$to] as $date){
            if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))throw new HttpError(422,'Geçerli tarih seçin.');
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if(!$parsed||$parsed->format('Y-m-d')!==$date||$date<'2000-01-01'||$date>$today)throw new HttpError(422,'Geçerli geçmiş tarih seçin.');
        }
        $start=new \DateTimeImmutable($from.' 00:00:00');
        $end=min(new \DateTimeImmutable($to.' 00:00:00 +1 day'),$now->modify('+1 second'));
        if($start>=$end||(int)$start->diff(new \DateTimeImmutable($to.' 00:00:00 +1 day'))->format('%a')>366)throw new HttpError(422,'En fazla 366 günlük geçerli dönem seçin.');
        $previous=$start->setTimestamp($start->getTimestamp()-($end->getTimestamp()-$start->getTimestamp()));
        $plan=\KodPazar\Http\ApiInput::integer($query['plan_id']??0,'plan_id',0);
        $tenant=\KodPazar\Http\ApiInput::integer($query['tenant_id']??0,'tenant_id',0);
        if($plan&&!$db->one('SELECT id FROM plans WHERE id=?',[$plan]))throw new HttpError(422,'Paket bulunamadı.');
        if($tenant&&!$db->one('SELECT id FROM tenants WHERE id=?',[$tenant]))throw new HttpError(422,'Firma bulunamadı.');
        $state=$query['payment_state']??'all';
        if(!in_array($state,['all','confirmed','paid_unactivated','pending','expired','failed','cancelled'],true))throw new HttpError(422,'Geçersiz ödeme durumu.');
        $page=\KodPazar\Http\ApiInput::integer($query['page']??1,'page',1,2000);
        return new self($from,$to,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$previous->format('Y-m-d H:i:s'),$plan,$tenant,$state,$page);
    }

    public function query(): array
    {
        return ['from'=>$this->from,'to'=>$this->to,'plan_id'=>$this->plan,'tenant_id'=>$this->tenant,'payment_state'=>$this->paymentState];
    }

    public function months(): array
    {
        $rows=[];$start=new \DateTimeImmutable($this->start);$end=new \DateTimeImmutable($this->end);
        while($start<$end){
            $next=min($start->modify('first day of next month')->setTime(0,0),$end);
            $rows[]=['month'=>$start->format('Y-m'),'start'=>$start->format('Y-m-d H:i:s'),'end'=>$next->format('Y-m-d H:i:s')];
            $start=$next;
        }
        return $rows;
    }
}
