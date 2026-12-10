<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class FinancePayments
{
    public function __construct(private Database $db) {}

    public function record(int $tenant,int $obligation,string $reference,string $amount,string $date,string $method): int
    {
        $reference=trim($reference);$minor=Money::minor($amount);$date=Settlements::date($date);
        if($reference===''||strlen($reference)>190||$minor<1||!in_array($method,['cash','bank','other'],true)||$date>date('Y-m-d'))throw new \InvalidArgumentException('Geçersiz doğrulanmış ödeme kaydı.');
        return $this->db->transaction(function()use($tenant,$obligation,$reference,$minor,$date,$method){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $row=$this->db->one('SELECT * FROM finance_obligations WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$obligation]);
            if(!$row)throw new HttpError(404,'Alacak/borç kaydı bulunamadı.');
            $old=$this->db->one('SELECT * FROM finance_payments WHERE tenant_id=? AND reference=?',[$tenant,$reference]);
            if($old){
                if((int)$old['obligation_id']!==$obligation||Money::minor($old['amount'])!==$minor||$old['paid_on']!==$date||$old['method']!==$method)throw new HttpError(409,'Ödeme referansı farklı bir işleme ait.');
                return (int)$old['id'];
            }
            $paid=Money::minor($this->db->one('SELECT COALESCE(SUM(amount),0) total FROM finance_payments WHERE tenant_id=? AND obligation_id=?',[$tenant,$obligation])['total']);
            if($minor>Money::minor($row['amount'])-$paid)throw new HttpError(409,'Ödeme kalan tutarı aşamaz.');
            $this->db->execute('INSERT INTO finance_payments(tenant_id,obligation_id,reference,amount,paid_on,method) VALUES(?,?,?,?,?,?)',[$tenant,$obligation,$reference,Money::decimal($minor),$date,$method]);
            return $this->db->id();
        });
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT p.*,o.direction,o.reference obligation_reference,o.counterparty FROM finance_payments p JOIN finance_obligations o ON o.tenant_id=p.tenant_id AND o.id=p.obligation_id WHERE p.tenant_id=? ORDER BY p.paid_on DESC,p.id DESC LIMIT 200',[$tenant]);
    }
}
