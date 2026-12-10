<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class StaffPrivacy
{
    public function __construct(private Database $db) {}

    private function authorize(int $tenant,int $actor,int $staff): array
    {
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant])
            ||!$this->db->one("SELECT id FROM account_identities WHERE tenant_id=? AND id=? AND active=1 AND role='owner' FOR UPDATE",[$tenant,$actor]))throw new HttpError(403,'Firma sahibi yetkisi gerekli.');
        $row=$this->db->one("SELECT id,tenant_id,email,role,active FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$tenant,$staff]);
        if(!$row)throw new HttpError(404,'Personel bulunamadı.');
        return $row;
    }

    public function export(int $tenant,int $actor,int $staff): array
    {
        return $this->db->transaction(function()use($tenant,$actor,$staff){
            $row=$this->authorize($tenant,$actor,$staff);
            $sessions=$this->db->all('SELECT id,device,created_at,last_seen,revoked_at FROM personnel_sessions WHERE user_id=? ORDER BY id LIMIT 5001',[$staff]);
            if(count($sessions)>5000)throw new HttpError(409,'Kayıt sınırı aşıldı; kontrollü veri talebi gerekli.');
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.staff_export',(string)$staff);
            return ['format'=>1,'account'=>$row,'profile'=>(new UserProfile($this->db))->read($staff),'sessions'=>$sessions,'erased_at'=>$this->db->one('SELECT erased_at FROM staff_privacy_erasure WHERE tenant_id=? AND user_id=?',[$tenant,$staff])['erased_at']??null,'scope'=>'Staff identity, profile and session metadata; no authentication secrets.'];
        });
    }

    public function erase(int $tenant,int $actor,int $staff): bool
    {
        return $this->db->transaction(function()use($tenant,$actor,$staff){
            $row=$this->authorize($tenant,$actor,$staff);
            if($row['active'])throw new HttpError(409,'Önce personeli pasifleştirin.');
            if($this->db->one('SELECT user_id FROM staff_privacy_erasure WHERE tenant_id=? AND user_id=?',[$tenant,$staff]))return true;
            $credentials=new AccountCredentials($this->db);
            $credentials->set($staff,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT));
            foreach(['sessions','recovery','mfa','reset'] as $kind)$this->db->execute('DELETE FROM '.$credentials->securityTable($staff,$kind).' WHERE user_id=?',[$staff]);
            $this->db->execute('DELETE FROM staff_invitations WHERE user_id=?',[$staff]);
            $this->db->execute('DELETE FROM user_profiles WHERE user_id=?',[$staff]);
            $this->db->execute('UPDATE account_identities SET email=? WHERE tenant_id=? AND id=? AND role=?',['erased-'.bin2hex(random_bytes(20)).'@example.invalid',$tenant,$staff,'staff']);
            $this->db->execute('INSERT INTO staff_privacy_erasure(user_id,tenant_id) VALUES(?,?)',[$staff,$tenant]);
            Audit::record($this->db,['tenant_id'=>$tenant,'id'=>$actor],'privacy.staff_erasure',(string)$staff);
            return true;
        });
    }
}
