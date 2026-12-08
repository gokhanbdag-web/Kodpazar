<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** The account row serializes module dispatch and permission changes. */
final class ModuleActorRevision
{
    public function __construct(private Database $db) {}

    public function lock(int $tenant,int $user): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Account lock requires transaction.');
        $row=$this->db->one("SELECT id,tenant_id,role,active FROM account_identities WHERE tenant_id=? AND id=? AND role IN ('owner','staff') FOR UPDATE",[$tenant,$user]);
        if(!$row)throw new HttpError(403,'İşlem kullanıcısı bulunamadı.');
        return $row;
    }

    public function current(int $user): string
    {
        $sql='SELECT revision FROM module_actor_revisions WHERE user_id=?';
        if($this->db->pdo->inTransaction())$sql.=' FOR UPDATE';
        return (string)($this->db->one($sql,[$user])['revision']??'0');
    }

    public function bump(int $tenant,int $user): void
    {
        $this->lock($tenant,$user);
        $this->db->execute('INSERT INTO module_actor_revisions(user_id,revision) VALUES(?,1) ON DUPLICATE KEY UPDATE revision=revision+1',[$user]);
    }
}
