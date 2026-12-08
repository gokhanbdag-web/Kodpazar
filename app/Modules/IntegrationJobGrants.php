<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,ModuleActorRevision};

/** Persist the principal and exact authorization revision for a panel-initiated integration job. */
final class IntegrationJobGrants
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function owner(int $tenant,array $actor): string
    {
        if(!$this->db->pdo->inTransaction()||($actor['role']??null)!=='owner'||(int)($actor['tenant_id']??0)!==$tenant)throw new HttpError(403,'Firma sahibi gerekli.');
        $epochs=new ModuleActorRevision($this->db);
        $identity=$epochs->lock($tenant,(int)$actor['id']);
        if(!$identity['active']||$identity['role']!=='owner')throw new HttpError(403,'Etkin firma sahibi gerekli.');
        return $epochs->current((int)$actor['id']);
    }

    public function attach(int $tenant,string $module,int $job,array $actor,string $revision): void
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Authorization must be atomic with job creation.');
        $manifest=json_decode($this->registry->require($tenant,$module)['manifest'],true,512,JSON_THROW_ON_ERROR);
        $this->db->execute('INSERT INTO module_job_authorizations(job_id,tenant_id,actor_id,module_id,page_id,module_version) VALUES(?,?,?,?,?,?)',[$job,$tenant,(int)$actor['id'],$module,'@integration',$manifest['version']]);
        $this->db->execute('INSERT INTO module_job_grants(job_id,actor_revision) VALUES(?,?)',[$job,$revision]);
    }
}
