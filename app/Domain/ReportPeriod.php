<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class ReportPeriod
{
    public function __construct(public string $start,public string $end,public int $days,public string $from='',public string $to='') {}

    public static function fromQuery(array $query): self
    {
        $from=(string)($query['from']??'');$to=(string)($query['to']??'');
        if($from!==''||$to!==''){
            $start=new \DateTimeImmutable(Settlements::date($from));
            $last=new \DateTimeImmutable(Settlements::date($to));
            $end=$last->modify('+1 day');
            $days=(int)$start->diff($end)->format('%r%a');
            if($days<1||$days>366||$last>new \DateTimeImmutable('today'))throw new \InvalidArgumentException('Geçerli ve en fazla 366 günlük tarih aralığı seçiniz.');
            return new self($start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$days,$from,$to);
        }
        $days=(int)($query['days']??30);
        if(!in_array($days,[7,30,90],true))$days=30;
        $end=(new \DateTimeImmutable('now'))->modify('+1 second');
        return new self($end->modify('-'.$days.' days')->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$days);
    }

    public function query(): array
    {
        return $this->from!==''?['from'=>$this->from,'to'=>$this->to]:['days'=>$this->days];
    }

    public function previousStart(): string
    {
        return (new \DateTimeImmutable($this->start))->modify('-'.$this->days.' days')->format('Y-m-d H:i:s');
    }
}
