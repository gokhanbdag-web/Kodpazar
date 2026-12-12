<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

final class GlobalCatalogRequests
{
    public const KINDS=['category'=>'Kategori','brand'=>'Marka','attribute'=>'Nitelik','attribute_value'=>'Nitelik değeri','mapping'=>'Sağlayıcı eşleştirmesi'];
    public function __construct(private Database $db){}

    private function owner(array $actor,bool $lock=false): int
    {
        $tenant=(int)($actor['tenant_id']??0);
        if(($actor['role']??'')!=='owner'||$tenant<1||!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1'.($lock?' FOR UPDATE':''),[$tenant])||
            !$this->db->one("SELECT id FROM account_identities WHERE id=? AND tenant_id=? AND role='owner' AND active=1".($lock?' FOR UPDATE':''),[(int)($actor['id']??0),$tenant]))throw new HttpError(403,'Etkin firma sahibi gerekli.');
        return $tenant;
    }

    private function admin(array $actor,bool $lock=false): void
    {
        if(($actor['role']??'')!=='platform_admin'||($actor['tenant_id']??null)!==null||
            !$this->db->one("SELECT id FROM account_identities WHERE id=? AND tenant_id IS NULL AND role='platform_admin' AND active=1".($lock?' FOR UPDATE':''),[(int)($actor['id']??0)]))throw new HttpError(403,'Platform yönetici yetkisi gerekli.');
    }

    private static function plain($value,int $max): string
    {
        if(!is_string($value))throw new HttpError(422,'Geçersiz katalog talebi.');
        $value=trim($value);
        if(!preg_match('/^.{1,'.$max.'}$/usD',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz katalog talebi metni.');
        return $value;
    }

    public function submit(array $actor,$kind,$label,$context): int
    {
        if(!is_string($kind)||!isset(self::KINDS[$kind]))throw new HttpError(422,'Talep türü geçersiz.');
        $label=self::plain($label,180);$context=self::plain($context,255);
        $fingerprint=hash('sha256',json_encode([$kind,$label,$context],JSON_THROW_ON_ERROR));
        return $this->db->transaction(function()use($actor,$kind,$label,$context,$fingerprint){
            $tenant=$this->owner($actor,true);
            $prior=$this->db->one("SELECT id FROM global_catalog_requests WHERE tenant_id=? AND status='pending' AND fingerprint=?",[$tenant,$fingerprint]);
            if($prior)return (int)$prior['id'];
            if((int)$this->db->one('SELECT COUNT(*) n FROM global_catalog_requests WHERE tenant_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 DAY)',[$tenant])['n']>=20)throw new HttpError(429,'Günlük katalog talebi sınırına ulaşıldı.');
            $this->db->execute('INSERT INTO global_catalog_requests(tenant_id,kind,label,catalog_context,fingerprint) VALUES(?,?,?,?,?)',[$tenant,$kind,$label,$context,$fingerprint]);
            $id=$this->db->id();
            Audit::record($this->db,$actor,'global_catalog.request','id='.$id);
            return $id;
        });
    }

    public function rows(array $actor,int $before=0): array
    {
        $params=[];$conditions=[];
        if(($actor['role']??'')==='platform_admin')$this->admin($actor);
        else{$conditions[]='tenant_id=?';$params[]=$this->owner($actor);}
        if($before>0){$conditions[]='id<?';$params[]=$before;}
        $rows=$this->db->all('SELECT id,tenant_id,kind,label,catalog_context,status,review_note,created_at,reviewed_at FROM global_catalog_requests'.($conditions?' WHERE '.implode(' AND ',$conditions):'').' ORDER BY id DESC LIMIT 101',$params);
        return ['rows'=>array_slice($rows,0,100),'next'=>count($rows)>100?(int)$rows[99]['id']:null];
    }

    public function review(array $actor,int $id,$status,$note): void
    {
        if(!in_array($status,['reviewed','rejected'],true))throw new HttpError(422,'Geçersiz inceleme sonucu.');
        $note=self::plain($note,255);
        $this->db->transaction(function()use($actor,$id,$status,$note){
            $this->admin($actor,true);
            if($this->db->execute("UPDATE global_catalog_requests SET status=?,review_note=?,reviewed_at=NOW() WHERE id=? AND status='pending'",[$status,$note,$id])->rowCount()!==1)throw new HttpError(409,'Bekleyen katalog talebi bulunamadı.');
            Audit::record($this->db,$actor,'global_catalog.request_review','id='.$id.'; status='.$status);
        });
    }
}
