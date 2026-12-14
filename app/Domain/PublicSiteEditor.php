<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

final class PublicSiteEditor
{
    public function __construct(private Database $db,private PublicSite $site,private array $actor) {}

    private static function text(array $input,string $key,int $max,bool $required=true): string
    {
        $value=$input[$key]??'';
        if(!is_string($value))throw new HttpError(422,'Geçersiz alan: '.$key);
        $value=trim($value);
        if(($required&&$value==='')||strlen($value)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz alan: '.$key);
        return $value;
    }

    private static function integer(array $input,string $key,int $min=0,int $max=PHP_INT_MAX): int
    {
        return OrderCreation::integer($input[$key]??null,$min,$max);
    }

    private static function flag(array $input,string $key): int
    {
        if(!in_array($input[$key]??null,['0','1'],true))throw new HttpError(422,'Geçersiz durum.');
        return (int)$input[$key];
    }

    public function save(array $input,array $uploads=[]): void
    {
        $audience=$this->site->audience();
        if(($input['audience']??null)!==$audience)throw new HttpError(409,'Site modu değişti. Sayfayı yenileyin.');
        $action=self::text($input,'action',30);
        $this->db->transaction(function()use($input,$uploads,$audience,$action){
            if(!$this->db->one("SELECT id FROM account_identities WHERE id=? AND role='platform_admin' AND tenant_id IS NULL AND active=1 FOR UPDATE",[$this->actor['id']??0]))throw new HttpError(403,'Platform yönetici yetkisi gerekli.');
            // One revision and row lock per audience protect menu and page relationships.
            $this->db->one('SELECT audience FROM public_site_settings WHERE audience=? FOR UPDATE',[$audience]);
            if($action==='settings'){
                $changed=$this->db->execute('UPDATE public_site_settings SET brand=?,tagline=?,footer_text=?,revision=revision+1 WHERE audience=? AND revision=?',[self::text($input,'brand',80),self::text($input,'tagline',180,false),self::text($input,'footer_text',500,false),$audience,self::integer($input,'revision',1)])->rowCount();
                if($changed!==1)throw new HttpError(409,'Site ayarları değişti.');
                $highlights=self::text($input,'highlights',1200,false);
                $lines=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',$highlights)?:[]),fn($line)=>$line!==''));
                if(count($lines)>6||array_filter($lines,fn($line)=>strlen($line)>180))throw new HttpError(422,'En fazla altı kısa özellik satırı.');
                $this->db->execute('UPDATE public_site_presentation SET highlights_title=?,highlights=?,pricing_title=?,pricing_summary=? WHERE audience=?',[self::text($input,'highlights_title',180,false),implode("\n",$lines),$audience==='paid'?self::text($input,'pricing_title',180):'', $audience==='paid'?self::text($input,'pricing_summary',320,false):'',$audience]);
            }elseif(in_array($action,['page-save','page-draft','page-delete','page-restore'],true)){
                (new PublicSitePageEditor($this->db,$this->site,$this->actor))->save($input,$action);
            }elseif(in_array($action,['link-save','link-delete'],true)){
                (new PublicSiteMenuEditor($this->db,$this->site))->link($input,$action);
            }elseif(in_array($action,['menu-save','menu-delete','menu-duplicate'],true)){
                (new PublicSiteMenuEditor($this->db,$this->site))->save($input,$action);
            }elseif($action==='menu-order'){
                (new PublicSiteMenuEditor($this->db,$this->site))->order($input);
            }elseif($action==='navigation'){
                (new PublicSiteMenuEditor($this->db,$this->site))->navigation($input);
            }elseif(in_array($action,['media-upload','media-save','media-delete'],true)){
                (new PublicSiteMedia($this->db,$this->site))->save($input,$uploads,$action);
            }elseif(in_array($action,['section-save','brand-save','brand-delete'],true)){
                (new PublicSiteMarketingEditor($this->db,$this->site))->save($input,$uploads,$action);
            }else throw new HttpError(405,'İşlem desteklenmiyor.');
            Audit::record($this->db,$this->actor,'platform.site.'.$action,$audience);
        });
    }

}
