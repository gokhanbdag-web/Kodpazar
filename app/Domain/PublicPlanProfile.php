<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

final class PublicPlanProfile
{
    public function __construct(private Database $db) {}

    public function rows(): array
    {
        BillingGuard::paidMode();
        return $this->db->all("SELECT p.id,p.name,p.active,p.monthly_price,y.annual_price,COALESCE(s.description,'') description,COALESCE(s.position,100) position,COALESCE(s.featured,0) featured,COALESCE(s.listed,1) listed,COALESCE(s.revision,0) revision FROM plans p LEFT JOIN public_plan_profiles s ON s.plan_id=p.id LEFT JOIN plan_yearly_prices y ON y.plan_id=p.id ORDER BY position,p.id");
    }

    public function save(array $actor,array $input): void
    {
        BillingGuard::paidMode();
        $id=OrderCreation::integer($input['plan_id']??null,1,PHP_INT_MAX);
        $revision=OrderCreation::integer($input['revision']??null,0,PHP_INT_MAX);
        $position=OrderCreation::integer($input['position']??null,0,999);
        $description=$input['description']??'';
        if(!is_string($description)||strlen($description)>320||!in_array($input['listed']??null,['0','1'],true)||!in_array($input['featured']??null,['0','1'],true))throw new HttpError(422,'Geçersiz paket sunumu.');
        $listed=(int)$input['listed'];$featured=(int)$input['featured'];
        $this->db->transaction(function()use($actor,$id,$revision,$position,$description,$listed,$featured){
            if(!$this->db->one("SELECT id FROM account_identities WHERE id=? AND role='platform_admin' AND tenant_id IS NULL AND active=1 FOR UPDATE",[$actor['id']??0]))throw new HttpError(403,'Platform yönetici yetkisi gerekli.');
            BillingGuard::lock($this->db);
            if(!$this->db->one('SELECT id FROM plans WHERE id=? FOR UPDATE',[$id]))throw new HttpError(404,'Paket bulunamadı.');
            $row=$this->db->one('SELECT revision FROM public_plan_profiles WHERE plan_id=? FOR UPDATE',[$id]);
            if((int)($row['revision']??0)!==$revision)throw new HttpError(409,'Paket sunumu değişti.');
            if($row)$this->db->execute('UPDATE public_plan_profiles SET description=?,position=?,featured=?,listed=?,revision=revision+1 WHERE plan_id=?',[trim($description),$position,$featured,$listed,$id]);
            else $this->db->execute('INSERT INTO public_plan_profiles(plan_id,description,position,featured,listed) VALUES(?,?,?,?,?)',[$id,trim($description),$position,$featured,$listed]);
            Audit::record($this->db,$actor,'platform.site.plan_presentation',(string)$id);
        });
    }

    /** Affects new public purchase intents only, not renewals or already-paid activation. */
    public function requireListed(int $plan): void
    {
        BillingGuard::paidMode();
        $row=$this->db->one('SELECT listed FROM public_plan_profiles WHERE plan_id=? FOR SHARE',[$plan]);
        if($row&&!(int)$row['listed'])throw new HttpError(404,'Paket satışa açık değil.');
    }
}
