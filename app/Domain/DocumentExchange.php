<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,ModuleActorRevision};
use KodPazar\Modules\Registry;

final class DocumentExchange
{
    public const TYPES=['import_documents'=>'invoice','dispute_document'=>'invoice','create_return_document'=>'invoice','deliver_invoice'=>'marketplace','withdraw_invoice_delivery'=>'marketplace','document_exchange_status'=>'invoice'];
    public function __construct(private Database $db,private Registry $registry) {}

    public function queue(array $actor,string $module,int $connection,string $operation,int $target=0,string $reason='',string $cursor=''): int
    {
        $tenant=(int)($actor['tenant_id']??0);
        if(($actor['role']??'')!=='owner'||!isset(self::TYPES[$operation])||strlen($reason)>500||strlen($cursor)>500)throw new HttpError(403,'Belge işlem yetkisi yok.');
        try{$cursor=\KodPazar\Modules\ImportPagination::cursor($cursor);}
        catch(\RuntimeException $e){throw new HttpError(422,'Geçersiz belge sayfa anahtarı.');}
        $reason=trim($reason);
        return $this->db->transaction(function()use($actor,$tenant,$module,$connection,$operation,$target,$reason,$cursor){
            $epochs=new ModuleActorRevision($this->db);
            $identity=$epochs->lock($tenant,(int)$actor['id']);
            if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Firma yöneticisi etkin değil.');
            $account=null;
            foreach($this->registry->connections($tenant) as $c)if((int)$c['id']===$connection&&$c['module_id']===$module&&in_array($operation,$c['capabilities'],true))$account=$c;
            if(!$account)throw new HttpError(404,'Etkin belge işlemi bulunamadı.');
            $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
            if(($manifest['type']??null)!==self::TYPES[$operation]&& !($operation==='document_exchange_status'&&($manifest['type']??null)==='marketplace'))throw new HttpError(403,'Belge işlem türü uyuşmuyor.');
            $payload=['cursor'=>$cursor];$exchange=null;
            if($operation==='document_exchange_status'){
                $exchange=$this->db->one("SELECT * FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND id=? AND state='pending' FOR UPDATE",[$tenant,$connection,$target]);
                if(!$exchange||!$exchange['provider_reference'])throw new HttpError(409,'Bekleyen doğrulanmış belge referansı yok.');
                $busy=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND id=? AND status IN ('queued','running','review')",[$tenant,$exchange['job_id']]);
                if($busy)throw new HttpError(409,'Önce mevcut işlem sonuçlandırılmalı.');
                $payload=['exchange_id'=>(int)$exchange['id'],'provider_reference'=>$exchange['provider_reference'],'original_operation'=>$exchange['operation']];
            }elseif($operation!=='import_documents'){
                if($operation==='create_return_document'&&!$this->db->one('SELECT id FROM order_returns WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$target]))throw new HttpError(404,'İade bulunamadı.');
                $this->target($tenant,$connection,$operation,$target,$reason);
                if($operation==='create_return_document'&&$this->db->one("SELECT id FROM document_exchanges WHERE tenant_id=? AND operation='create_return_document' AND target_id=? AND state IN ('queued','pending','completed') FOR UPDATE",[$tenant,$target]))throw new HttpError(409,'İade için başka bir sağlayıcı belge işlemi mevcut.');
                $existing=$this->db->one('SELECT id,job_id,state,provider_reference FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND operation=? AND target_id=? FOR UPDATE',[$tenant,$connection,$operation,$target]);
                if($existing){
                    $prior=$this->db->one("SELECT id FROM jobs WHERE tenant_id=? AND id=? AND status='resolved'",[$tenant,$existing['job_id']]);
                    $withdrawn=$operation==='deliver_invoice'&&$existing['state']==='withdrawn';
                    if(!$withdrawn&&($existing['state']!=='rejected'||$existing['provider_reference']!==null||!$prior))throw new HttpError(409,'Belge işlemi zaten kayıtlı; durumunu doğrulayın.');
                    // Only a verified not-applied result authorizes a new explicit request. The old job and audit remain.
                    $this->db->execute("UPDATE document_exchanges SET state='queued',reason=?,provider_reference=NULL,ubl=NULL,pdf=NULL WHERE tenant_id=? AND id=?",[$reason,$tenant,$existing['id']]);
                    $exchange=$existing;
                }else{
                    $this->db->execute('INSERT INTO document_exchanges(tenant_id,connection_id,operation,target_id,reason) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,$target,$reason]);
                    $exchange=['id'=>$this->db->id()];
                }
                $payload=['exchange_id'=>(int)$exchange['id']];
            }
            $key=hash('sha256',$tenant.'|'.$connection.'|'.$operation.'|'.bin2hex(random_bytes(24)));
            $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$tenant,$connection,$operation,json_encode($payload,JSON_THROW_ON_ERROR),$key]);
            $job=$this->db->id();
            if($exchange)$this->db->execute('UPDATE document_exchanges SET job_id=? WHERE tenant_id=? AND id=?',[$job,$tenant,$exchange['id']]);
            $this->db->execute('INSERT INTO module_job_authorizations(job_id,tenant_id,actor_id,module_id,page_id,module_version) VALUES(?,?,?,?,?,?)',[$job,$tenant,(int)$actor['id'],$module,'@integration',$manifest['version']]);
            $this->db->execute('INSERT INTO module_job_grants(job_id,actor_revision) VALUES(?,?)',[$job,$epochs->current((int)$actor['id'])]);
            return $job;
        });
    }

    private function target(int $tenant,int $connection,string $operation,int $target,string $reason): array
    {
        if($operation==='dispute_document'){
            $row=$this->db->one('SELECT id,external_id,document_number FROM incoming_documents WHERE tenant_id=? AND connection_id=? AND id=?',[$tenant,$connection,$target]);
            if(!$row||$reason==='')throw new HttpError(422,'Gelen belge ve itiraz gerekçesi gerekli.');
            return ['document'=>$row,'reason'=>$reason];
        }
        if($operation==='create_return_document'){
            $rows=$this->db->all("SELECT r.id,r.order_id,r.item_id,r.quantity,r.refund_amount,r.vat_adjustment,d.external_id original_document FROM order_returns r JOIN documents d ON d.tenant_id=r.tenant_id AND d.order_id=r.order_id AND d.kind IN ('e_invoice','e_archive') AND d.status='completed' AND d.external_id IS NOT NULL WHERE r.tenant_id=? AND r.id=? AND d.connection_id=?",[$tenant,$target,$connection]);
            $row=count($rows)===1?$rows[0]:null;
            if(!$row)throw new HttpError(409,'Doğrulanmış iade ve aynı hesapta asıl fatura gerekli.');
            if($this->db->one('SELECT return_id FROM return_invoice_refs WHERE return_id=?',[$target]))throw new HttpError(409,'İade için dış belge referansı mevcut; önce mutabakat gerekli.');
            return ['return'=>$row];
        }
        if($operation==='withdraw_invoice_delivery'){
            $row=$this->db->one("SELECT x.id,x.target_id,x.provider_reference FROM document_exchanges x JOIN jobs j ON j.id=x.job_id AND j.tenant_id=x.tenant_id AND j.connection_id=x.connection_id WHERE x.tenant_id=? AND x.connection_id=? AND x.job_id=? AND x.operation='deliver_invoice' AND x.state='completed' AND j.status='done' FOR UPDATE",[$tenant,$connection,$target]);
            if(!$row||!$row['provider_reference']||$reason==='')throw new HttpError(409,'Doğrulanmış fatura iletimi ve geri çekme gerekçesi gerekli.');
            return ['delivery_reference'=>$row['provider_reference'],'document_id'=>(int)$row['target_id'],'reason'=>$reason];
        }
        if($operation==='deliver_invoice'){
            $row=$this->db->one("SELECT d.id,d.order_id,d.external_id,d.kind,o.external_id order_reference FROM documents d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id WHERE d.tenant_id=? AND d.id=? AND d.status='completed' AND d.kind IN ('e_invoice','e_archive') AND d.external_id IS NOT NULL AND o.status='paid' AND o.source=?",[$tenant,$target,'connection:'.$connection]);
            if(!$row)throw new HttpError(409,'Mağazaya ait doğrulanmış fatura bulunamadı.');
            $file=$this->db->one("SELECT content,mime,checksum FROM fulfillment_files WHERE tenant_id=? AND record_type='document' AND record_id=? AND kind IN ('ubl','pdf') ORDER BY kind='pdf' DESC,id DESC LIMIT 1",[$tenant,$target]);
            if(!$file||!hash_equals($file['checksum'],hash('sha256',$file['content'])))throw new HttpError(409,'Doğrulanmış fatura arşivi gerekli.');
            return ['document'=>$row,'artifact'=>['mime'=>$file['mime'],'base64'=>base64_encode($file['content']),'checksum'=>$file['checksum']]];
        }
        throw new HttpError(422,'Geçersiz belge işlemi.');
    }

    public function payload(array $job,array $payload): array
    {
        if(!isset(self::TYPES[$job['operation']])||$job['operation']==='import_documents')return $payload;
        $row=$this->db->one('SELECT * FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND id=? AND job_id=?',[$job['tenant_id'],$job['connection_id'],$payload['exchange_id'],$job['id']]);
        if(!$row)throw new \RuntimeException('Document exchange identity mismatch.');
        if($job['operation']==='document_exchange_status'){
            if($row['state']!=='pending'||$row['provider_reference']!==$payload['provider_reference'])throw new \RuntimeException('Document state changed.');
            return $payload;
        }
        if($row['state']!=='queued'||$row['operation']!==$job['operation'])throw new \RuntimeException('Document exchange changed.');
        return $payload+$this->target((int)$row['tenant_id'],(int)$row['connection_id'],$row['operation'],(int)$row['target_id'],$row['reason']);
    }

    public function apply(array $job,array $payload,array $result): void
    {
        if(!isset(self::TYPES[$job['operation']])||$job['operation']==='import_documents')return;
        $row=$this->db->one('SELECT * FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND id=? AND job_id=? FOR UPDATE',[$job['tenant_id'],$job['connection_id'],$payload['exchange_id'],$job['id']]);
        $state=$result['status']??null;
        if(!$row||!in_array($row['state'],['queued','pending'],true)||!in_array($state,['pending','completed','rejected'],true))throw new \RuntimeException('Unconfirmed document exchange.');
        $reference=IncomingDocuments::reference($result['reference']??null);
        if($row['provider_reference']!==null&&$row['provider_reference']!==$reference)throw new \RuntimeException('Provider reference changed.');
        [$ubl,$pdf]=IncomingDocuments::artifacts($result['artifacts']??null,$row['operation']==='create_return_document'&&$state==='completed');
        if($row['operation']!=='create_return_document'&&($ubl!==null||$pdf!==null))throw new \RuntimeException('Unexpected document artifact.');
        if($row['operation']==='create_return_document'&&$state==='completed'){
            (new ProviderReturnInvoice($this->db))->reconcile($row,$job,$result);
        }
        if($row['operation']==='withdraw_invoice_delivery'&&$state==='completed'){
            $delivery=$this->db->one("SELECT id,provider_reference FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND job_id=? AND operation='deliver_invoice' AND state='completed' FOR UPDATE",[$job['tenant_id'],$job['connection_id'],$row['target_id']]);
            if(!$delivery||($result['withdrawn_reference']??null)!==$delivery['provider_reference'])throw new \RuntimeException('Invoice withdrawal identity not confirmed.');
            $this->db->execute("UPDATE document_exchanges SET state='withdrawn' WHERE tenant_id=? AND id=?",[$job['tenant_id'],$delivery['id']]);
        }
        if(in_array($row['operation'],['deliver_invoice','withdraw_invoice_delivery'],true)){
            $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode(['Durum'=>$state,'Referans'=>$reference],JSON_THROW_ON_ERROR)]);
        }
        $this->db->execute('UPDATE document_exchanges SET state=?,provider_reference=?,ubl=?,pdf=? WHERE id=?',[$state,$reference,$ubl,$pdf,$row['id']]);
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT x.id,x.job_id,x.connection_id,x.operation,x.target_id,x.state,x.provider_reference,x.ubl IS NOT NULL has_ubl,x.pdf IS NOT NULL has_pdf,j.status job_status,c.name account FROM document_exchanges x JOIN connections c ON c.tenant_id=x.tenant_id AND c.id=x.connection_id AND c.active=1 LEFT JOIN jobs j ON j.id=x.job_id WHERE x.tenant_id=? AND c.module_id=? ORDER BY x.id DESC LIMIT 200',[$tenant,$module]);
    }

    public function download(int $tenant,string $module,string $type,int $id,string $kind): void
    {
        $this->registry->require($tenant,$module);
        if(!in_array($kind,['ubl','pdf'],true)||!in_array($type,['incoming','exchange'],true))throw new HttpError(404,'Belge bulunamadı.');
        $table=$type==='incoming'?'incoming_documents':'document_exchanges';
        $row=$this->db->one("SELECT d.$kind content FROM $table d JOIN connections c ON c.tenant_id=d.tenant_id AND c.id=d.connection_id AND c.active=1 WHERE d.tenant_id=? AND c.module_id=? AND d.id=?",[$tenant,$module,$id]);
        if(!$row||$row['content']===null)throw new HttpError(404,'Belge bulunamadı.');
        header('Content-Type: '.($kind==='ubl'?'application/xml':'application/pdf'));
        header('Content-Disposition: attachment; filename="kodpazar-'.$type.'-'.$id.'.'.($kind==='ubl'?'xml':'pdf').'"');
        header('Content-Length: '.strlen($row['content']));echo $row['content'];
    }
}
