<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class PublicSitePageEditor
{
    public function __construct(private Database $db,private PublicSite $site,private array $actor) {}

    private function payload(array $input,array $row=[]): array
    {
        $slug=PublicSiteInput::slug(PublicSiteInput::text($input+['slug'=>$row['slug']??''],'slug',80),$this->site->config());
        $layout=(new PublicSiteLayout($this->db,$this->site))->validate(PublicSiteInput::text($input+['layout'=>json_encode($row['layout']??[])],'layout',180000));
        return ['slug'=>$slug,'title'=>PublicSiteInput::text($input,'title',180),'summary'=>PublicSiteInput::text($input,'summary',320,false),'body'=>DescriptionMarkup::sanitize(PublicSiteInput::text($input,'body',60000,false)),'seo_title'=>PublicSiteInput::text($input,'seo_title',180,false),'seo_description'=>PublicSiteInput::text($input,'seo_description',320,false),'published'=>PublicSiteInput::flag($input,'published'),'layout'=>$layout];
    }

    private function snapshot(array $row): array
    {
        return array_intersect_key($row,array_flip(['slug','title','summary','body','seo_title','seo_description','published','layout']));
    }

    private function history(int $id,int $revision,string $kind,array $payload): void
    {
        $this->db->execute('INSERT INTO public_site_page_history(page_id,revision,kind,payload,actor_id) VALUES(?,?,?,?,?)',[$id,$revision,$kind,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$this->actor['id']]);
    }

    private function checkPath(string $slug,int $id): void
    {
        $audience=$this->site->audience();
        if($this->db->one('SELECT id FROM public_site_pages WHERE audience=? AND slug=? AND id<>?',[$audience,$slug,$id])||$this->db->one('SELECT page_id FROM public_site_page_routes WHERE audience=? AND slug=? AND page_id<>?',[$audience,$slug,$id]))throw new HttpError(409,'Sayfa adresi veya eski adres yönlendirmesi kullanılıyor.');
    }

    /** The outer editor holds the audience and active administrator locks. */
    public function save(array $input,string $action): void
    {
        $audience=$this->site->audience();$id=PublicSiteInput::integer($input,'id');$row=null;
        if($id){
            $row=$this->db->one('SELECT * FROM public_site_pages WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]);
            if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
            if((int)$row['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Sayfa değişti.');
            $design=$this->db->one('SELECT layout FROM public_site_page_design WHERE page_id=?',[$id]);
            $row['layout']=$design?json_decode($design['layout'],true,32,JSON_THROW_ON_ERROR):[];
        }
        $isHome=$row&&(int)$this->site->navigation()['homepage_id']===$id;
        if($action==='page-delete'){
            if(!$row||$isHome)throw new HttpError(409,'Ana sayfa silinemez. Önce başka bir yayımlanmış sayfayı ana sayfa seçin.');
            $ids=array_column($this->db->all('SELECT id FROM public_site_links WHERE audience=? AND (page_id=? OR target=?)',[$audience,$id,'page:'.$row['slug']]),'id');
            (new PublicSiteMenuEditor($this->db,$this->site))->removeLinks($ids);
            $this->db->execute('DELETE FROM public_site_pages WHERE audience=? AND id=?',[$audience,$id]);return;
        }
        if($row&&!$this->db->one('SELECT id FROM public_site_page_history WHERE page_id=? AND revision=?',[$id,$row['revision']]))$this->history($id,(int)$row['revision'],'baseline',$this->snapshot($row));
        if($action==='page-restore'){
            if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
            $version=$this->db->one('SELECT payload FROM public_site_page_history WHERE page_id=? AND id=?',[$id,PublicSiteInput::integer($input,'history_id',1)]);
            if(!$version)throw new HttpError(404,'Sürüm bulunamadı.');
            $raw=json_decode($version['payload'],true,32,JSON_THROW_ON_ERROR);
            $raw['layout']=json_encode($raw['layout']??[],JSON_THROW_ON_ERROR);
            $payload=$this->payload($raw,$row);
        }else $payload=$this->payload($input,$row??[]);
        $this->checkPath($payload['slug'],$id);
        $draft=in_array($action,['page-draft','page-restore'],true);
        if(!$draft&&$isHome&&!$payload['published'])throw new HttpError(422,'Ana sayfa yayında olmalıdır.');
        if(!$row){
            if(count($this->site->pages())>=100)throw new HttpError(409,'En fazla 100 sayfa.');
            $this->db->execute('INSERT INTO public_site_pages(audience,slug,title,summary,body,seo_title,seo_description,published) VALUES(?,?,?,?,?,?,?,?)',[$audience,$payload['slug'],$payload['title'],$payload['summary'],$payload['body'],$payload['seo_title'],$payload['seo_description'],$draft?0:$payload['published']]);
            $id=$this->db->id();$revision=1;
        }else $revision=(int)$row['revision']+1;
        if($draft){
            $this->db->execute('INSERT INTO public_site_page_drafts(page_id,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',[$id,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $this->db->execute('UPDATE public_site_pages SET revision=? WHERE id=?',[$revision,$id]);
        }else{
            if($row&&$row['slug']!==$payload['slug']){
                $redirect=PublicSiteInput::flag($input+['redirect_old'=>'1'],'redirect_old');
                if($redirect)$this->db->execute('INSERT INTO public_site_page_routes(audience,slug,page_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE page_id=VALUES(page_id)',[$audience,$row['slug'],$id]);
            }
            $this->db->execute('DELETE FROM public_site_page_routes WHERE audience=? AND slug=?',[$audience,$payload['slug']]);
            $this->db->execute('UPDATE public_site_pages SET slug=?,title=?,summary=?,body=?,seo_title=?,seo_description=?,published=?,revision=? WHERE id=?',[$payload['slug'],$payload['title'],$payload['summary'],$payload['body'],$payload['seo_title'],$payload['seo_description'],$payload['published'],$revision,$id]);
            (new PublicSiteLayout($this->db,$this->site))->publish($id,$payload['layout']);
            $this->db->execute('DELETE FROM public_site_page_drafts WHERE page_id=?',[$id]);
        }
        $this->history($id,$revision,$action==='page-restore'?'restore':($draft?'draft':'save'),$payload);
    }
}
