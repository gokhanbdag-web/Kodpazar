<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,HttpError};
use KodPazar\Domain\{DocumentExchange,IncomingDocuments};

final class DocumentExchangeController extends TenantContext
{
    public function handle(string $module,bool $post): bool
    {
        if(!isset($_GET['document_exchange']))return false;
        Auth::requireRole($this->user,['owner']);
        $tenant=$this->tenant;
        $m=$this->registry->require($tenant,$module);
        $manifest=json_decode($m['manifest'],true,512,JSON_THROW_ON_ERROR);
        if(!in_array($m['type'],['invoice','marketplace'],true)||!array_intersect($manifest['capabilities'],array_keys(DocumentExchange::TYPES)))throw new HttpError(404,'Belge işlemi bulunamadı.');
        $service=new DocumentExchange($this->db,$this->registry);
        if(!$post&&isset($_GET['download'])){$service->download($tenant,$module,(string)($_GET['type']??''),ApiInput::integer($_GET['download'],'download'),(string)($_GET['kind']??''));return true;}
        if($post){
            if(($_POST['confirmed']??'')!=='1')throw new HttpError(422,'İşlemi doğrulayın.');
            $service->queue($this->user,$module,ApiInput::integer($_POST['connection_id']??null,'connection_id'),(string)($_POST['operation']??''),ApiInput::integer($_POST['target_id']??0,'target_id',0),(string)($_POST['reason']??''),(string)($_POST['cursor']??''));
            View::redirect('integration:'.$module,['document_exchange'=>1]);
        }
        $connections=array_values(array_filter($this->registry->connections($tenant),fn($c)=>$c['module_id']===$module));
        $incoming=$m['type']==='invoice'?(new IncomingDocuments($this->db,$this->registry))->rows($tenant,$module):[];
        $targets=$m['type']==='invoice'?$this->db->all("SELECT r.id,r.reference name,d.connection_id FROM order_returns r JOIN documents d ON d.tenant_id=r.tenant_id AND d.order_id=r.order_id AND d.status='completed' AND d.kind IN ('e_invoice','e_archive') JOIN connections c ON c.tenant_id=d.tenant_id AND c.id=d.connection_id AND c.active=1 WHERE r.tenant_id=? AND c.module_id=? AND d.external_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM return_invoice_refs ref WHERE ref.return_id=r.id) AND NOT EXISTS(SELECT 1 FROM document_exchanges x WHERE x.tenant_id=r.tenant_id AND x.target_id=r.id AND x.operation='create_return_document' AND x.state IN ('queued','pending','completed')) ORDER BY r.id DESC LIMIT 200",[$tenant,$module]):$this->db->all("SELECT d.id,d.external_id name,c.id connection_id FROM documents d JOIN orders o ON o.tenant_id=d.tenant_id AND o.id=d.order_id JOIN connections c ON c.tenant_id=o.tenant_id AND CONCAT('connection:',c.id)=o.source WHERE d.tenant_id=? AND c.module_id=? AND d.status='completed' AND d.kind IN ('e_invoice','e_archive') ORDER BY d.id DESC LIMIT 200",[$tenant,$module]);
        $this->render('document_exchange',['title'=>'E-belge arşivi ve işlemleri','moduleId'=>$module,'connections'=>$connections,'incoming'=>$incoming,'targets'=>$targets,'exchanges'=>$service->rows($tenant,$module)]);
        return true;
    }
}
