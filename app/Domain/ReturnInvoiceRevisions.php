<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class ReturnInvoiceRevisions
{
    public const REASONS=['entry_error'=>'Kayıt hatası','replacement'=>'Belge değişikliği','external_cancel'=>'Dış belge iptali','other'=>'Diğer muhasebe düzeltmesi'];

    public function __construct(private Database $db) {}

    public function record(int $tenant,int $return,int $actor,int $expected,string $action,string $reason,array $input): void
    {
        if(!in_array($action,['correct','void'],true)||!isset(self::REASONS[$reason])||$expected<0)throw new \InvalidArgumentException('Geçersiz referans işlemi.');
        $this->db->transaction(function()use($tenant,$return,$actor,$expected,$action,$reason,$input){
            $row=$this->db->one('SELECT id,order_id FROM order_returns WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$return]);
            if(!$row)throw new HttpError(404,'Doğrulanmış iade bulunamadı.');
            $user=$this->db->one("SELECT id,role FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role IN ('owner','staff')",[$tenant,$actor]);
            if(!$user)throw new HttpError(403,'Referans düzeltme yetkisi yok.');
            if($user['role']==='staff'){
                $user['permissions']=(new \KodPazar\Core\Roles($this->db))->grants($tenant,$actor)??[];
                if(!\KodPazar\Core\Permissions::invoice($user,true))throw new HttpError(403,'Referans düzeltme yetkisi yok.');
            }
            $initial=$this->db->one('SELECT * FROM return_invoice_refs WHERE return_id=?',[$return]);
            if(!$initial)throw new HttpError(404,'İade fatura referansı bulunamadı.');
            $latest=$this->db->one('SELECT * FROM return_invoice_ref_revisions WHERE return_id=? ORDER BY id DESC LIMIT 1',[$return]);
            if((int)($latest['id']??0)!==$expected)throw new HttpError(409,'Referans değişti; sayfayı yenileyin.');
            $current=$latest??$initial;
            $invoice=$current['invoice_number'];$original=$current['original_invoice_number'];$issued=$current['issued_on'];
            if($action==='void'){
                if(($latest['action']??'')==='void')return;
            }else{
                $invoice=trim((string)($input['invoice_number']??''));
                $original=trim((string)($input['original_invoice_number']??''));
                $issued=Settlements::date((string)($input['issued_on']??''));
                if($invoice===''||$original===''||strlen($invoice)>190||strlen($original)>190||$issued>date('Y-m-d')||
                    preg_match('/[\x00-\x1f\x7f]/',$invoice.$original))throw new \InvalidArgumentException('Geçerli fatura numaraları ve tarih gerekli.');
                if(($latest['action']??'')!=='void'&&$invoice===$current['invoice_number']&&$original===$current['original_invoice_number']&&$issued===$current['issued_on'])return;
            }
            $this->db->execute('INSERT INTO return_invoice_ref_revisions(return_id,action,reason,invoice_number,original_invoice_number,issued_on,recorded_by) VALUES(?,?,?,?,?,?,?)',
                [$return,$action,$reason,$invoice,$original,$issued,$actor]);
            (new OrderOperations($this->db))->history($tenant,(int)$row['order_id'],$actor,'return.invoice_reference.'.$action,'İade #'.$return.' · '.self::REASONS[$reason]);
        });
    }

    public function history(int $tenant,int $return): array
    {
        if(!$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND id=?',[$tenant,$return]))throw new HttpError(404,'İade bulunamadı.');
        $initial=$this->db->one("SELECT 0 id,'link' action,'' reason,invoice_number,original_invoice_number,issued_on,recorded_by,recorded_at FROM return_invoice_refs WHERE return_id=?",[$return]);
        if(!$initial)return [];
        return array_merge($this->db->all('SELECT id,action,reason,invoice_number,original_invoice_number,issued_on,recorded_by,recorded_at FROM return_invoice_ref_revisions WHERE return_id=? ORDER BY id DESC LIMIT 200',[$return]),[$initial]);
    }
}
