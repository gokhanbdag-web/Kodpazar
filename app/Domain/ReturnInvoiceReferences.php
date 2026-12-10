<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ReturnInvoiceReferences
{
    public function __construct(private Database $db) {}

    public function link(int $tenant,int $return,int $actor,string $invoice,string $original,string $issued): void
    {
        $invoice=trim($invoice);
        $original=trim($original);
        $issued=Settlements::date($issued);
        if($invoice===''||$original===''||strlen($invoice)>190||strlen($original)>190||$issued>date('Y-m-d')||
            preg_match('/[\x00-\x1f\x7f]/',$invoice.$original))throw new \InvalidArgumentException('Geçerli iade ve asıl fatura numarası ile belge tarihi gerekli.');
        $this->db->transaction(function()use($tenant,$return,$actor,$invoice,$original,$issued){
            $row=$this->db->one('SELECT id,order_id FROM order_returns WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$return]);
            if(!$row)throw new HttpError(404,'Doğrulanmış iade bulunamadı.');
            if(!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role IN ('owner','staff')",[$tenant,$actor]))throw new HttpError(403,'İşlem yetkisi bulunamadı.');
            if($this->db->one("SELECT id FROM document_exchanges WHERE tenant_id=? AND target_id=? AND operation='create_return_document' AND state IN ('queued','pending','completed') FOR UPDATE",[$tenant,$return]))throw new HttpError(409,'Sağlayıcı iade belgesi işlemi mevcut; önce mutabakat gerekli.');
            $existing=$this->db->one('SELECT * FROM return_invoice_refs WHERE return_id=?',[$return]);
            if($existing){
                if($this->db->one('SELECT id FROM return_invoice_ref_revisions WHERE return_id=? LIMIT 1',[$return]))throw new HttpError(409,'Referans geçmişi mevcut; düzeltme işlemini kullanın.');
                if($existing['invoice_number']===$invoice&&$existing['original_invoice_number']===$original&&$existing['issued_on']===$issued)return;
                throw new HttpError(409,'İade fatura referansı zaten kayıtlı. Farklı belge için muhasebe incelemesi gerekir.');
            }
            $this->db->execute('INSERT INTO return_invoice_refs(return_id,invoice_number,original_invoice_number,issued_on,recorded_by) VALUES(?,?,?,?,?)',[$return,$invoice,$original,$issued,$actor]);
            (new OrderOperations($this->db))->history($tenant,(int)$row['order_id'],$actor,'return.invoice_reference','İade #'.$return.' için dışarıda düzenlenmiş belge referansı kaydedildi.');
        });
    }
}
