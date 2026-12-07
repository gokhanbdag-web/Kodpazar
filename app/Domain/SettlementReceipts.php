<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class SettlementReceipts
{
    public function __construct(private Database $db,private Registry $registry) {}

    private function locked(int $tenant,int $id): array
    {
        $row=$this->db->one('SELECT * FROM settlement_records WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$id]);
        $allowed=array_map('intval',array_column($this->registry->connections($tenant,'marketplace'),'id'));
        if(!$row||!in_array((int)$row['connection_id'],$allowed,true))throw new HttpError(404,'Etkin mağaza hakedişi bulunamadı.');
        return $row;
    }

    public function add(int $tenant,int $id,string $reference,string $amount,string $date): int
    {
        $reference=trim($reference);$minor=Money::minor($amount);$date=Settlements::date($date);
        if($reference===''||strlen($reference)>190||$minor<1)throw new \InvalidArgumentException('Pozitif tahsilat ve benzersiz referans gerekli.');
        return $this->db->transaction(function()use($tenant,$id,$reference,$minor,$date){
            $row=$this->locked($tenant,$id);
            $previous=$this->db->one('SELECT * FROM settlement_receipts WHERE tenant_id=? AND reference=?',[$tenant,$reference]);
            if($previous){
                if((int)$previous['settlement_id']!==$id||Money::minor($previous['amount'])!==$minor||$previous['paid_on']!==$date)throw new HttpError(409,'Tahsilat referansı başka işlemde kullanılmış.');
                return (int)$previous['id'];
            }
            if($row['paid_amount']!==null)throw new HttpError(409,'Kapatılmış hakedişe tahsilat eklenemez.');
            $sum=$this->sum($tenant,$id);
            Money::decimal(Money::minor($sum['total'])+$minor);
            $this->db->execute('INSERT INTO settlement_receipts(tenant_id,settlement_id,reference,amount,paid_on) VALUES(?,?,?,?,?)',[$tenant,$id,$reference,Money::decimal($minor),$date]);
            return $this->db->id();
        });
    }

    public function sum(int $tenant,int $id): array
    {
        return $this->db->one('SELECT COUNT(*) count,COALESCE(SUM(amount),0) total,MAX(paid_on) last_date FROM settlement_receipts WHERE tenant_id=? AND settlement_id=?',[$tenant,$id]);
    }

    public function close(int $tenant,int $id): void
    {
        $this->db->transaction(function()use($tenant,$id){
            $row=$this->locked($tenant,$id);
            if($row['paid_amount']!==null)return;
            $sum=$this->sum($tenant,$id);
            if(!(int)$sum['count'])throw new HttpError(409,'Önce tahsilat kaydı oluşturun.');
            $this->db->execute('UPDATE settlement_records SET paid_amount=?,paid_date=? WHERE tenant_id=? AND id=?',[$sum['total'],$sum['last_date'],$tenant,$id]);
        });
    }

    public function rows(int $tenant): array
    {
        $allowed=array_column($this->registry->connections($tenant,'marketplace'),'id');
        if(!$allowed)return [];
        $marks=implode(',',array_fill(0,count($allowed),'?'));
        return $this->db->all("SELECT r.*,s.external_reference FROM settlement_receipts r JOIN settlement_records s ON s.tenant_id=r.tenant_id AND s.id=r.settlement_id WHERE r.tenant_id=? AND s.connection_id IN ($marks) ORDER BY r.id DESC LIMIT 200",[$tenant,...$allowed]);
    }
}
