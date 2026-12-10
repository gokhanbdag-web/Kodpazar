<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Reconcile a confirmed return document with the existing refund, never create another refund. */
final class ProviderReturnInvoice
{
    public function __construct(private Database $db) {}

    public function reconcile(array $exchange,array $job,array $result): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Return reconciliation requires transaction.');
        $tenant=(int)$exchange['tenant_id'];$return=(int)$exchange['target_id'];
        $row=$this->db->one('SELECT id,order_id,refund_amount FROM order_returns WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$return]);
        if(!$row)throw new \RuntimeException('Return reconciliation target missing.');
        $originals=$this->db->all("SELECT external_id FROM documents WHERE tenant_id=? AND order_id=? AND connection_id=? AND kind IN ('e_invoice','e_archive') AND status='completed' AND external_id IS NOT NULL",[$tenant,$row['order_id'],$exchange['connection_id']]);
        if(count($originals)!==1)throw new \RuntimeException('Original invoice is ambiguous.');
        $data=$result['return_document']??null;
        if(!is_array($data)||array_diff(array_keys($data),['document_number','original_document_number','original_reference','issued_on','gross_amount','currency'])||
            ($data['currency']??null)!=='TRY'||!is_string($data['gross_amount']??null))throw new \RuntimeException('Verified return document metadata required.');
        $invoice=IncomingDocuments::reference($data['document_number']??null);
        $original=IncomingDocuments::reference($data['original_document_number']??null);
        if(IncomingDocuments::reference($data['original_reference']??null)!==$originals[0]['external_id']||
            Money::minor($data['gross_amount'])!==Money::minor((string)$row['refund_amount']))throw new \RuntimeException('Return invoice amount or original reference mismatch.');
        $date=Settlements::date((string)($data['issued_on']??''));
        if($date>date('Y-m-d'))throw new \RuntimeException('Future return invoice date.');
        $auth=$this->db->one('SELECT actor_id FROM module_job_authorizations WHERE tenant_id=? AND job_id=?',[$tenant,$job['id']]);
        if(!$auth||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND role='owner' AND active=1",[$tenant,$auth['actor_id']]))throw new \RuntimeException('Return reconciliation actor missing.');
        if($this->db->one('SELECT return_id FROM return_invoice_refs WHERE return_id=?',[$return]))throw new \RuntimeException('Existing return reference requires review.');
        $this->db->execute('INSERT INTO return_invoice_refs(return_id,invoice_number,original_invoice_number,issued_on,recorded_by) VALUES(?,?,?,?,?)',[$return,$invoice,$original,$date,$auth['actor_id']]);
        (new OrderOperations($this->db))->history($tenant,(int)$row['order_id'],(int)$auth['actor_id'],'return.invoice_reference','İade #'.$return.' için doğrulanmış sağlayıcı belge referansı kaydedildi.');
    }
}
