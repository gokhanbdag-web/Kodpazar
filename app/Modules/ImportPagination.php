<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\Database;

/** A continuation is created in the same transaction as successful staging. */
final class ImportPagination
{
    public const OPERATIONS=['import_products','import_orders','discover_categories','discover_brands','import_questions','import_campaigns','import_returns','import_settlements','import_documents'];
    private const MAX_PAGES=500;

    public function __construct(private Database $db) {}

    public static function cursor($value): string
    {
        if(!is_string($value)||strlen($value)>500||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \RuntimeException('Invalid import cursor.');
        return $value;
    }

    public function advance(array $job,array $result,array $manifest): void
    {
        if(!in_array($job['operation'],self::OPERATIONS,true))return;
        $next=self::cursor($result['next_cursor']??'');
        // Incoming documents have no separate inbound/channel result writer.
        // Persist the confirmed cursor even for manual pagination or the final automatic page.
        if($job['operation']==='import_documents'){
            if(!$this->db->pdo->inTransaction()||($result['status']??null)!=='completed'||!is_array($result['records']??null))throw new \RuntimeException('Unconfirmed document page.');
            $this->db->execute('INSERT INTO job_results(job_id,tenant_id,connection_id,result_json) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE result_json=VALUES(result_json)',[$job['id'],$job['tenant_id'],$job['connection_id'],json_encode(['Kayıt sayısı'=>count($result['records']),'Sonraki sayfa'=>$next],JSON_THROW_ON_ERROR)]);
        }
        // Existing adapters keep their manual pagination unless explicitly opting in.
        if(!in_array($job['operation'],$manifest['auto_pagination']??[],true)||$next==='')return;
        if(!$this->db->pdo->inTransaction()||($result['status']??null)!=='completed')throw new \RuntimeException('Unconfirmed page.');
        $payload=json_decode($job['payload'],true,512,JSON_THROW_ON_ERROR);
        $current=self::cursor($payload['cursor']??'');
        $root=(int)($payload['_core_root']??$job['id']);
        $seen=$payload['_core_seen']??[];
        if(!is_array($seen)||count($seen)>=self::MAX_PAGES)throw new \RuntimeException('Page chain limit reached.');
        $seen[]=hash('sha256',$current);
        $nextHash=hash('sha256',$next);
        if(in_array($nextHash,$seen,true))throw new \RuntimeException('Repeated cursor; review required.');
        // The current page has been staged; retain its next cursor for explicit resumption.
        if(count($seen)>=self::MAX_PAGES)return;
        $key=hash('sha256','page|'.$job['tenant_id'].'|'.$job['connection_id'].'|'.$job['operation'].'|'.$root.'|'.$nextHash);
        if($this->db->one('SELECT id FROM jobs WHERE dedupe_key=?',[$key]))return;
        $auth=$this->db->one('SELECT * FROM module_job_authorizations WHERE job_id=?',[$job['id']]);
        $grant=$this->db->one('SELECT actor_revision FROM module_job_grants WHERE job_id=?',[$job['id']]);
        if(($auth&&!$grant)||(!$auth&&$job['operation']==='import_documents'))throw new \RuntimeException('Page authorization missing.');
        $this->db->execute('INSERT INTO jobs(tenant_id,connection_id,operation,payload,dedupe_key) VALUES(?,?,?,?,?)',[$job['tenant_id'],$job['connection_id'],$job['operation'],json_encode(['cursor'=>$next,'_core_root'=>$root,'_core_seen'=>$seen],JSON_THROW_ON_ERROR),$key]);
        $id=$this->db->id();
        if($auth){
            $this->db->execute('INSERT INTO module_job_authorizations(job_id,tenant_id,actor_id,module_id,page_id,module_version) VALUES(?,?,?,?,?,?)',[$id,$auth['tenant_id'],$auth['actor_id'],$auth['module_id'],$auth['page_id'],$auth['module_version']]);
            $this->db->execute('INSERT INTO module_job_grants(job_id,actor_revision) VALUES(?,?)',[$id,$grant['actor_revision']]);
        }
    }
}
