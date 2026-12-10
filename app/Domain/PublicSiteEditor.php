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
            }elseif(in_array($action,['page-save','page-delete'],true)){
                $this->page($input,$audience,$action);
            }elseif(in_array($action,['link-save','link-delete'],true)){
                $this->link($input,$audience,$action);
            }elseif(in_array($action,['section-save','brand-save','brand-delete'],true)){
                (new PublicSiteMarketingEditor($this->db,$this->site))->save($input,$uploads,$action);
            }else throw new HttpError(405,'İşlem desteklenmiyor.');
            Audit::record($this->db,$this->actor,'platform.site.'.$action,$audience);
        });
    }

    private function page(array $input,string $audience,string $action): void
    {
        $id=self::integer($input,'id');$row=null;
        if($id){
            $row=$this->db->one('SELECT * FROM public_site_pages WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]);
            if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
            if((int)$row['revision']!==self::integer($input,'revision',1))throw new HttpError(409,'Sayfa değişti.');
        }
        if($action==='page-delete'){
            if(!$row||$row['slug']==='home')throw new HttpError(409,'Ana sayfa silinemez.');
            $this->db->execute('DELETE FROM public_site_links WHERE audience=? AND target=?',[$audience,'page:'.$row['slug']]);
            $this->db->execute('DELETE FROM public_site_pages WHERE audience=? AND id=?',[$audience,$id]);return;
        }
        $slug=$row['slug']??self::text($input,'slug',80);
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug))throw new HttpError(422,'Geçersiz sayfa adresi.');
        $published=self::flag($input,'published');
        if($slug==='home'&&!$published)throw new HttpError(422,'Ana sayfa yayında olmalıdır.');
        $values=[self::text($input,'title',180),self::text($input,'summary',320,false),DescriptionMarkup::sanitize(self::text($input,'body',60000,false)),self::text($input,'seo_title',180,false),self::text($input,'seo_description',320,false),$published];
        if($row){
            $this->db->execute('UPDATE public_site_pages SET title=?,summary=?,body=?,seo_title=?,seo_description=?,published=?,revision=revision+1 WHERE audience=? AND id=?',[...$values,$audience,$id]);
        }else{
            if(count($this->site->pages())>=100)throw new HttpError(409,'En fazla 100 sayfa.');
            if($this->db->one('SELECT id FROM public_site_pages WHERE audience=? AND slug=?',[$audience,$slug]))throw new HttpError(409,'Sayfa adresi kullanılıyor.');
            $this->db->execute('INSERT INTO public_site_pages(audience,slug,title,summary,body,seo_title,seo_description,published) VALUES(?,?,?,?,?,?,?,?)',[$audience,$slug,...$values]);
        }
    }

    private function link(array $input,string $audience,string $action): void
    {
        $id=self::integer($input,'id');$row=null;
        if($id){
            $row=$this->db->one('SELECT * FROM public_site_links WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]);
            if(!$row)throw new HttpError(404,'Menü kaydı bulunamadı.');
            if((int)$row['revision']!==self::integer($input,'revision',1))throw new HttpError(409,'Menü değişti.');
        }
        if($action==='link-delete'){
            if(!$row)throw new HttpError(404,'Menü kaydı bulunamadı.');
            $this->db->execute('DELETE FROM public_site_links WHERE audience=? AND id=?',[$audience,$id]);return;
        }
        $placement=self::text($input,'placement',10);$target=self::text($input,'target',100);
        if(!in_array($placement,['header','footer'],true)||!isset($this->site->targets()[$target]))throw new HttpError(422,'Bu mod için geçersiz menü hedefi.');
        if($this->db->one('SELECT id FROM public_site_links WHERE audience=? AND placement=? AND target=? AND id<>?',[$audience,$placement,$target,$id]))throw new HttpError(409,'Menü hedefi zaten mevcut.');
        $values=[$placement,self::text($input,'label',80),$target,self::integer($input,'position',0,999),self::flag($input,'enabled')];
        if($row)$this->db->execute('UPDATE public_site_links SET placement=?,label=?,target=?,position=?,enabled=?,revision=revision+1 WHERE audience=? AND id=?',[...$values,$audience,$id]);
        else{
            if(count($this->site->links())>=40)throw new HttpError(409,'En fazla 40 menü kaydı.');
            $this->db->execute('INSERT INTO public_site_links(audience,placement,label,target,position,enabled) VALUES(?,?,?,?,?,?)',[$audience,...$values]);
        }
    }
}
