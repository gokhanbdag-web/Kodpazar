<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class Settlements
{
    public function __construct(private Database $db,private Registry $registry) {}

    public static function date(string $value): string
    {
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if(!$d||$d->format('Y-m-d')!==$value)throw new \InvalidArgumentException('Geçersiz tarih.');
        return $value;
    }

    private function accounts(int $tenant): array
    {
        return array_map('intval',array_column($this->registry->connections($tenant,'marketplace'),'id'));
    }

    public function candidates(int $tenant): array
    {
        $accounts=$this->accounts($tenant);
        if(!$accounts)return [];
        $sources=array_map(static fn($id)=>'connection:'.$id,$accounts);
        $marks=implode(',',array_fill(0,count($sources),'?'));
        return $this->db->all("SELECT o.id,CONCAT(o.external_id,' · ',c.name) name,c.id connection_id,o.total,d.commission,d.shipping_cost,d.other_cost FROM orders o JOIN connections c ON c.tenant_id=o.tenant_id AND o.source=CONCAT('connection:',c.id) LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.status='paid' AND o.source IN ($marks) AND NOT EXISTS(SELECT 1 FROM settlement_records s WHERE s.tenant_id=o.tenant_id AND s.order_id=o.id AND s.connection_id=c.id) ORDER BY o.id DESC LIMIT 200",[$tenant,...$sources]);
    }

    public function create(int $tenant,int $order,string $reference,string $expected,string $date,string $description): int
    {
        $reference=trim($reference);
        if($reference===''||strlen($reference)>190||strlen($description)>1000)throw new \InvalidArgumentException('Hakediş referansı veya açıklaması geçersiz.');
        $expected=Catalog::money($expected);$date=self::date($date);
        return $this->db->transaction(function()use($tenant,$order,$reference,$expected,$date,$description){
            $row=$this->db->one("SELECT source FROM orders WHERE tenant_id=? AND id=? AND status='paid' FOR UPDATE",[$tenant,$order]);
            if(!$row||!preg_match('/^connection:(\d+)$/D',$row['source'],$match)||!in_array((int)$match[1],$this->accounts($tenant),true))throw new HttpError(404,'Etkin mağazanın ödenmiş siparişi bulunamadı.');
            $this->db->execute('INSERT INTO settlement_records(tenant_id,connection_id,order_id,external_reference,expected_amount,due_date,description) VALUES(?,?,?,?,?,?,?)',[$tenant,(int)$match[1],$order,$reference,$expected,$date,$description]);
            return $this->db->id();
        });
    }

    public function confirm(int $tenant,int $id,string $amount,string $date): void
    {
        $amount=Catalog::money($amount);$date=self::date($date);
        $this->db->transaction(function()use($tenant,$id,$amount,$date){
            $row=$this->db->one('SELECT * FROM settlement_records WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
            if(!$row||!in_array((int)$row['connection_id'],$this->accounts($tenant),true))throw new HttpError(404,'Hakediş bulunamadı.');
            if($row['paid_amount']!==null){
                if(Money::minor($row['paid_amount'])===Money::minor($amount)&&$row['paid_date']===$date)return;
                throw new HttpError(409,'Doğrulanmış ödeme üzerine yazılamaz.');
            }
            if((new SettlementReceipts($this->db,$this->registry))->sum($tenant,$id)['count']>0)throw new HttpError(409,'Parçalı tahsilatları kapatma işlemini kullanın.');
            $this->db->execute('UPDATE settlement_records SET paid_amount=?,paid_date=? WHERE tenant_id=? AND id=?',[$amount,$date,$tenant,$id]);
        });
    }

    public function rows(int $tenant): array
    {
        $accounts=$this->accounts($tenant);
        if(!$accounts)return [];
        $marks=implode(',',array_fill(0,count($accounts),'?'));
        return $this->db->all("SELECT s.*,o.external_id,c.name account,COALESCE(s.paid_amount,(SELECT SUM(r.amount) FROM settlement_receipts r WHERE r.tenant_id=s.tenant_id AND r.settlement_id=s.id)) received_amount,COALESCE(s.paid_amount,(SELECT SUM(r.amount) FROM settlement_receipts r WHERE r.tenant_id=s.tenant_id AND r.settlement_id=s.id))-s.expected_amount difference FROM settlement_records s JOIN orders o ON o.tenant_id=s.tenant_id AND o.id=s.order_id JOIN connections c ON c.tenant_id=s.tenant_id AND c.id=s.connection_id WHERE s.tenant_id=? AND s.connection_id IN ($marks) ORDER BY s.due_date,s.id LIMIT 200",[$tenant,...$accounts]);
    }
}
