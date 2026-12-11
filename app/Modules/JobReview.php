<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Audit,Database,HttpError};

final class JobReview
{
    public const READ_ONLY=['test_connection','document_status','shipment_status','import_products','import_orders','partial_shipment_status','discover_categories','discover_brands','import_questions','import_campaigns','import_returns','import_settlements','import_documents','document_exchange_status','return_shipment_status','shipping_quote'];

    public function __construct(private Database $db,private Registry $registry) {}

    public function resolve(int $tenant,string $module,int $jobId,array $user,string $decision,string $reference,string $external=''): void
    {
        $this->registry->require($tenant,$module);
        if((int)($user['tenant_id']??0)!==$tenant||($user['role']??'')!=='owner')throw new HttpError(403,'İnceleme yetkisi bulunamadı.');
        $reference=trim($reference);$external=trim($external);
        if($reference===''||strlen($reference)>200||strlen($external)>190)throw new HttpError(422,'Doğrulama referansı zorunlu.');
        $this->db->transaction(function()use($tenant,$module,$jobId,$user,$decision,$reference,$external){
            $job=$this->db->one("SELECT j.* FROM jobs j JOIN connections c ON c.tenant_id=j.tenant_id AND c.id=j.connection_id WHERE j.tenant_id=? AND j.id=? AND c.module_id=? AND j.status='review' FOR UPDATE",[$tenant,$jobId,$module]);
            if(!$job)throw new HttpError(404,'İncelenecek işlem bulunamadı.');
            $operation=$job['operation'];
            $allowed=array_column($this->registry->connections($tenant),'id');
            if(!in_array((int)$job['connection_id'],array_map('intval',$allowed),true))throw new HttpError(403,'Bağlantı etkin değil.');
            if($decision==='retry'){
                if(str_contains((string)$job['error'],'uzak işlem başlatılmadı'))throw new HttpError(409,'Yetki iptal edilen iş yeniden denenemez; yeni işlem oluşturun.');
                if(!in_array($operation,self::READ_ONLY,true)||(int)$job['attempts']>=5)throw new HttpError(422,'Bu işlem güvenli biçimde yeniden denenemez.');
                $this->db->execute("UPDATE jobs SET status='queued',available_at=NOW(),claimed_at=NULL,error=NULL WHERE id=?",[$jobId]);
            }elseif(in_array($decision,['confirmed','not_applied'],true)){
                $payload=json_decode($job['payload'],true,512,JSON_THROW_ON_ERROR);
                if(in_array($operation,['publish_product','create_document','create_shipment','create_partial_shipment'],true)){
                    if($decision==='confirmed'&&$external==='')throw new HttpError(422,'Doğrulanmış uzak kayıt kimliği zorunlu.');
                    $table=['publish_product'=>'listings','create_document'=>'documents','create_shipment'=>'shipments','create_partial_shipment'=>'partial_shipments'][$operation];
                    $key=$table==='listings'?'product_id':'id';
                    $id=$payload[$table==='listings'?'product_id':'record_id'];
                    $state=$decision==='not_applied'?'rejected':($table==='listings'?'published':'completed');
                    $row=$this->db->one("SELECT status FROM $table WHERE tenant_id=? AND connection_id=? AND $key=? FOR UPDATE",[$tenant,$job['connection_id'],$id]);
                    if(!$row||$row['status']!=='review')throw new HttpError(409,'Kayıt durumu değişmiş; eski iş ile güncellenemez.');
                    $this->db->execute("UPDATE $table SET status=?,external_id=COALESCE(?,external_id) WHERE tenant_id=? AND connection_id=? AND $key=?",[$state,$decision==='confirmed'?$external:null,$tenant,$job['connection_id'],$id]);
                }elseif($decision==='not_applied'&&in_array($operation,['dispute_document','create_return_document','deliver_invoice','withdraw_invoice_delivery'],true)){
                    $exchange=$this->db->one("SELECT id,state,provider_reference FROM document_exchanges WHERE tenant_id=? AND connection_id=? AND id=? AND job_id=? FOR UPDATE",[$tenant,$job['connection_id'],$payload['exchange_id'],$jobId]);
                    if(!$exchange||$exchange['state']!=='queued'||$exchange['provider_reference']!==null)throw new HttpError(409,'Belge işlemi durumu değişmiş; sağlayıcı mutabakatı gerekli.');
                    $this->db->execute("UPDATE document_exchanges SET state='rejected' WHERE tenant_id=? AND id=?",[$tenant,$exchange['id']]);
                }elseif($decision==='confirmed'&&!in_array($operation,self::READ_ONLY,true)){
                    throw new HttpError(422,'Bu işlemin sonucu sağlayıcı sorgusu ile işlenmelidir.');
                }
                if(!Actions::systemOperation($operation)&&isset($payload['_core_action_files']))$this->db->execute("UPDATE jobs SET payload=JSON_REMOVE(payload,'$._core_action_files') WHERE id=?",[$jobId]);
                $this->db->execute("UPDATE jobs SET status='resolved',error=NULL WHERE id=?",[$jobId]);
            }else throw new HttpError(422,'Geçersiz mutabakat kararı.');
            Audit::record($this->db,$user,'job.review.'.$decision,'job='.$jobId.'; reference='.$reference);
        });
    }
}
