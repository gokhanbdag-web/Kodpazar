<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,ModuleActorRevision};

final class AuthorizedDispatch
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function run(array $job,array $connection,array $manifest,array $payload,callable $execute): array
    {
        $auth=$this->db->one('SELECT actor_id FROM module_job_authorizations WHERE job_id=?',[$job['id']]);
        // Hold entitlement locks for system and user-initiated jobs; lock the principal when present.
        // System jobs must not dispatch after a connection, package or module has been disabled.
        // Never automatically repeat an ambiguous call if commit or execution fails.
        return $this->db->transaction(function()use($auth,$job,$connection,$manifest,$payload,$execute){
            $tenant=(int)$job['tenant_id'];
            try{
                if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR SHARE',[$tenant]))throw new HttpError(403,'Firma etkin değil.');
                if($auth){
                    $identity=(new ModuleActorRevision($this->db))->lock($tenant,(int)$auth['actor_id']);
                    if(!$identity['active'])throw new HttpError(403,'İşlem kullanıcısı etkin değil.');
                }
                $current=$this->db->one('SELECT * FROM connections WHERE tenant_id=? AND id=? AND active=1 FOR SHARE',[$tenant,$job['connection_id']]);
                $module=$this->db->one('SELECT manifest FROM modules WHERE id=? AND installed=1 AND active=1 FOR SHARE',[$connection['module_id']]);
                if($this->db->one('SELECT connection_id FROM hub_connection_bindings WHERE connection_id=? FOR SHARE',[$job['connection_id']]))throw new HttpError(403,'Hub bağlantısı eski Core kuyruğundan çalıştırılamaz.');
                if($job['operation']==='category_map')throw new HttpError(403,'Kategori hedefi yalnız Hub yönetim işlemidir.');
                if(!$current||!$module||$current['module_id']!==$connection['module_id']||$current['credentials']!==$connection['credentials']||!self::sameManifest(json_decode($module['manifest'],true,512,JSON_THROW_ON_ERROR),$manifest))throw new HttpError(403,'Bağlantı veya modül değişti.');
                if(!$this->db->one("SELECT id FROM jobs WHERE id=? AND tenant_id=? AND connection_id=? AND operation=? AND dedupe_key=? AND status='running' AND attempts=? FOR UPDATE",[$job['id'],$tenant,$job['connection_id'],$job['operation'],$job['dedupe_key'],(int)$job['attempts']+1]))throw new HttpError(403,'İş artık çalıştırılabilir değil.');
                // The module and connection are locked before taking a consistent entitlement snapshot.
                $this->registry->lockEntitlements($tenant,$connection['module_id']);
                $this->authorize($job,$connection['module_id'],$manifest,$payload);
                $locked=(new \KodPazar\Domain\GlobalCatalogPolicy($this->db))->locked();
                if(\KodPazar\Domain\GlobalCatalogPayload::required($job['operation'],$manifest,$locked)){
                    \KodPazar\Domain\GlobalCatalogPayload::assertIsolated($payload,$job['operation']);
                    if(in_array($job['operation'],['sync_stock','sync_price'],true)){
                        $listing=$this->db->one("SELECT external_id FROM listings WHERE tenant_id=? AND connection_id=? AND product_id=? AND status='published' FOR SHARE",[$tenant,$connection['id'],$payload['product_id']]);
                        if(!$listing||$listing['external_id']!==($payload['external_id']??null))throw new HttpError(409,'Uzak listeleme kimliği gönderim öncesinde değişti.');
                    }
                }
                if(in_array($job['operation'],['publish_product','update_product','republish_product'],true)&&(($manifest['central_catalog']??false)||$locked)){
                    $snapshot=(new \KodPazar\Domain\GlobalCatalogPublication($this->db))->snapshot($tenant,(int)$payload['product_id'],(int)$connection['id'],$manifest);
                    if($snapshot!==($payload['central_catalog']??null))throw new HttpError(409,'Merkezi katalog yayına gönderilmeden önce değişti.');
                }
            }catch(HttpError $e){throw new DispatchDenied('Authorization rejected before dispatch.',0,$e);}
            return $execute();
        });
    }

    /** Object member order is immaterial; array order and scalar types remain significant. */
    public static function sameManifest(array $left,array $right): bool
    {
        return self::canonical($left)===self::canonical($right);
    }

    private static function canonical(array $value): array
    {
        if($value!==[]&&array_keys($value)!==range(0,count($value)-1))ksort($value,SORT_STRING);
        foreach($value as &$entry)if(is_array($entry))$entry=self::canonical($entry);
        unset($entry);
        return $value;
    }

    private function authorize(array $job,string $module,array $manifest,array $payload): void
    {
        try{(new JobAuthorization($this->db,$this->registry))->enforce($job,$module,$manifest,$payload);}
        catch(HttpError $e){throw new DispatchDenied('Authorization rejected before dispatch.',0,$e);}
    }
}
