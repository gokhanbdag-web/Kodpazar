<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class FinanceObligations
{
    public function __construct(private Database $db) {}

    public function create(int $tenant,string $direction,string $reference,string $counterparty,string $amount,string $due,string $description): int
    {
        $reference=trim($reference);$counterparty=trim($counterparty);$description=trim($description);
        $amount=Money::decimal(Money::minor($amount));$due=Settlements::date($due);
        if(!in_array($direction,['receivable','payable'],true)||$reference===''||strlen($reference)>190||$counterparty===''||strlen($counterparty)>180||strlen($description)>1000||Money::minor($amount)<1)throw new \InvalidArgumentException('Geçersiz alacak/borç kaydı.');
        return $this->db->transaction(function()use($tenant,$direction,$reference,$counterparty,$amount,$due,$description){
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $old=$this->db->one('SELECT * FROM finance_obligations WHERE tenant_id=? AND reference=?',[$tenant,$reference]);
            if($old){
                if($old['direction']!==$direction||$old['counterparty']!==$counterparty||$old['amount']!==$amount||$old['due_on']!==$due||$old['description']!==$description)throw new HttpError(409,'Finans referansı farklı bir kayda ait.');
                return (int)$old['id'];
            }
            $this->db->execute('INSERT INTO finance_obligations(tenant_id,direction,reference,counterparty,amount,due_on,description) VALUES(?,?,?,?,?,?,?)',[$tenant,$direction,$reference,$counterparty,$amount,$due,$description]);
            return $this->db->id();
        });
    }

    public function rows(int $tenant): array
    {
        return $this->db->all('SELECT o.*,COALESCE(p.total,0) paid,o.amount-COALESCE(p.total,0) remaining FROM finance_obligations o LEFT JOIN (SELECT obligation_id,SUM(amount) total FROM finance_payments WHERE tenant_id=? GROUP BY obligation_id) p ON p.obligation_id=o.id WHERE o.tenant_id=? ORDER BY (o.amount-COALESCE(p.total,0)>0) DESC,o.due_on,o.id LIMIT 200',[$tenant,$tenant]);
    }

    public function totals(int $tenant): array
    {
        return $this->db->all('SELECT o.direction,SUM(o.amount) total,SUM(COALESCE(p.total,0)) paid,SUM(o.amount-COALESCE(p.total,0)) remaining,SUM(CASE WHEN o.due_on<CURDATE() THEN o.amount-COALESCE(p.total,0) ELSE 0 END) overdue FROM finance_obligations o LEFT JOIN (SELECT obligation_id,SUM(amount) total FROM finance_payments WHERE tenant_id=? GROUP BY obligation_id) p ON p.obligation_id=o.id WHERE o.tenant_id=? GROUP BY o.direction',[$tenant,$tenant]);
    }
}
