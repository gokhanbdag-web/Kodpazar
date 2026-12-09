<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class AccountPrivacy
{
    public function __construct(private Database $db) {}

    /** Export only the authenticated account, never passwords, MFA secrets or token hashes. */
    public function export(array $actor): array
    {
        $id=(int)$actor['id'];
        return $this->db->transaction(function()use($id,$actor){
            if($actor['tenant_id']!==null&&!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$actor['tenant_id']]))throw new HttpError(403,'Etkin firma gerekli.');
            $row=$this->db->one('SELECT id,tenant_id,email,role,active FROM account_identities WHERE id=? AND active=1 FOR UPDATE',[$id]);
            if(!$row||$row['role']!==$actor['role']||($row['tenant_id']===null?null:(int)$row['tenant_id'])!==($actor['tenant_id']===null?null:(int)$actor['tenant_id']))throw new HttpError(403,'Etkin hesap gerekli.');
            $store=new AccountCredentials($this->db);
            $sessions=$this->db->all('SELECT id,device,created_at,last_seen,revoked_at FROM '.$store->securityTable($id,'sessions').' WHERE user_id=? ORDER BY id DESC LIMIT 5001',[$id]);
            if(count($sessions)>5000)throw new HttpError(409,'Kayıt sınırı aşıldı; kontrollü veri talebi gerekli.');
            $profile=(new UserProfile($this->db))->read($id);
            $mfa=$this->db->one('SELECT user_id FROM '.$store->securityTable($id,'mfa').' WHERE user_id=?',[$id])!==null;
            Audit::record($this->db,$row,'privacy.account_export',(string)$id);
            return ['format'=>1,'account'=>$row,'profile'=>$profile,'sessions'=>$sessions,'mfa_enabled'=>$mfa,'scope'=>'Account identity, profile and session metadata; authentication secrets are excluded. Business and financial records require separate review.'];
        });
    }
}
