<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,Mode};

final class PublicSite
{
    private string $audience;

    public function __construct(private Database $db,private array $config)
    {
        if(!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
        $this->audience=Mode::packages($config)?'paid':'free';
    }

    public function audience(): string { return $this->audience; }
    public function config(): array { return $this->config; }

    public function navigation(): array
    {
        $row=$this->db->one('SELECT * FROM public_site_navigation WHERE audience=?',[$this->audience]);
        if(!$row)throw new HttpError(503,'Site yerleşimi bulunamadı.');
        return $row;
    }

    public function menus(): array
    {
        return $this->db->all('SELECT * FROM public_site_menus WHERE audience=? ORDER BY id',[$this->audience]);
    }

    public function safeUrl(string $url): string
    {
        $url=PublicSiteInput::url($url,$this->config);
        $path=PublicSiteInput::path($url);
        if(($this->audience==='free'&&preg_match('~^/(plans|purchase)(?:/|$)~',$path))||($this->audience==='paid'&&rtrim($path,'/')==='/register'))throw new HttpError(422,'Bağlantı bu site modelinde kullanılamaz.');
        return $url;
    }

    public function settings(): array
    {
        $row=$this->db->one('SELECT s.*,p.highlights_title,p.highlights,p.pricing_title,p.pricing_summary FROM public_site_settings s JOIN public_site_presentation p ON p.audience=s.audience WHERE s.audience=?',[$this->audience]);
        if(!$row)throw new HttpError(503,'Site yapılandırması bulunamadı.');
        return $row;
    }

    public function pages(): array
    {
        $rows=$this->db->all('SELECT p.*,d.layout,f.payload draft FROM public_site_pages p LEFT JOIN public_site_page_design d ON d.page_id=p.id LEFT JOIN public_site_page_drafts f ON f.page_id=p.id WHERE p.audience=? ORDER BY p.slug',[$this->audience]);
        $home=(int)$this->navigation()['homepage_id'];
        foreach($rows as &$row){
            $row['layout']=$row['layout']?json_decode($row['layout'],true,32,JSON_THROW_ON_ERROR):[];
            $row['saved_slug']=$row['slug'];$row['live_published']=$row['published'];$row['has_draft']=$row['draft']!==null;$row['is_home']=(int)$row['id']===$home;
            if($row['draft']!==null)$row=array_replace($row,json_decode($row['draft'],true,32,JSON_THROW_ON_ERROR));
            unset($row['draft']);
        }
        unset($row);return $rows;
    }

    public function page(string $slug,bool $preview=false): array
    {
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)||strlen($slug)>80)throw new HttpError(404,'Sayfa bulunamadı.');
        $row=$this->db->one('SELECT * FROM public_site_pages WHERE audience=? AND slug=?'.($preview?'':' AND published=1'),[$this->audience,$slug]);
        if(!$row&&!$preview){
            $row=$this->db->one('SELECT p.* FROM public_site_page_routes r JOIN public_site_pages p ON p.id=r.page_id AND p.audience=r.audience WHERE r.audience=? AND r.slug=? AND p.published=1',[$this->audience,$slug]);
            if($row)$row['redirect']=true;
        }
        if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
        return $this->decorate($row,$preview);
    }

    public function pageById(int $id,bool $preview=false): array
    {
        $row=$this->db->one('SELECT * FROM public_site_pages WHERE audience=? AND id=?'.($preview?'':' AND published=1'),[$this->audience,$id]);
        if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
        return $this->decorate($row,$preview);
    }

    private function decorate(array $row,bool $preview): array
    {
        $row['live_published']=$row['published'];$row['has_draft']=false;
        $design=$this->db->one('SELECT layout FROM public_site_page_design WHERE page_id=?',[$row['id']]);
        $row['layout']=$design?json_decode($design['layout'],true,32,JSON_THROW_ON_ERROR):[];
        if($preview){$draft=$this->db->one('SELECT payload FROM public_site_page_drafts WHERE page_id=?',[$row['id']]);if($draft){$row=array_replace($row,json_decode($draft['payload'],true,32,JSON_THROW_ON_ERROR));$row['has_draft']=true;}}
        $row['body']=DescriptionMarkup::sanitize($row['body']);return $row;
    }

    public function history(): array
    {
        return $this->db->all('SELECT h.id,h.page_id,h.revision,h.kind,h.created_at FROM public_site_page_history h JOIN public_site_pages p ON p.id=h.page_id WHERE p.audience=? ORDER BY h.revision DESC',[$this->audience]);
    }

    public function links(): array
    {
        $rows=$this->db->all('SELECT * FROM public_site_links WHERE audience=? ORDER BY placement,position,id',[$this->audience]);$nav=$this->navigation();
        foreach($rows as &$row)if($row['menu_id']===null)$row['menu_id']=$nav[$row['placement'].'_menu_id'];
        unset($row);return $rows;
    }

    public function targets(bool $publishedOnly=false): array
    {
        $targets=['home'=>'Ana sayfa','login'=>'Müşteri girişi','personnel-login'=>'Personel girişi'];
        if($this->audience==='paid')$targets+=['plans-public'=>'Paketler','purchase-activate'=>'Ödenmiş paketi etkinleştir'];
        elseif(!$publishedOnly||(new Registration($this->db))->enabled())$targets['register']='Firma başvurusu';
        foreach($this->db->all('SELECT id,slug,title,published FROM public_site_pages WHERE audience=? ORDER BY slug',[$this->audience]) as $page){
            if($publishedOnly&&!$page['published'])continue;
            $targets['page-id:'.$page['id']]=$page['title'];
        }
        return $targets;
    }

    public function publicData(bool $marketing=false): array
    {
        return $this->db->transaction(fn()=>$this->snapshot($marketing));
    }

    private function snapshot(bool $marketing): array
    {
        $settings=$this->settings();
        $targets=$this->targets(true);
        $nav=$this->navigation();$settings['logo_media_id']=$nav['logo_media_id'];
        $menus=array_column($this->menus(),null,'id');$pages=array_column($this->db->all('SELECT id,slug FROM public_site_pages WHERE audience=? AND published=1',[$this->audience]),null,'id');
        $bySlug=array_column($pages,null,'slug');$available=[];
        foreach($this->links() as $row){
            if(!$row['enabled'])continue;
            if($row['custom_url']!==''){
                try{$row['target']=$this->safeUrl($row['custom_url']);}catch(HttpError $e){continue;}
                $row['custom']=true;
            }elseif($row['page_id']||str_starts_with($row['target'],'page:')){
                $page=$row['page_id']?($pages[$row['page_id']]??null):($bySlug[substr($row['target'],5)]??null);
                if(!$page)continue;$row['target']=(int)$page['id']===(int)$nav['homepage_id']?'home':'page:'.$page['slug'];
            }elseif(!isset($targets[$row['target']]))continue;
            $available[(int)$row['menu_id']][(int)$row['parent_id']][]=$row;
        }
        $tree=function(array $rows,int $parent=0,int $depth=0)use(&$tree):array{
            if($depth>=4)return [];$result=[];
            foreach($rows[$parent]??[] as $row){$row['children']=$tree($rows,(int)$row['id'],$depth+1);$result[]=$row;}return $result;
        };
        $menu=[];foreach(['header','footer'] as $placement){$id=(int)$nav[$placement.'_menu_id'];$menu[$placement]=!empty($menus[$id]['enabled'])?$tree($available[$id]??[]):[];}
        return ['settings'=>$settings,'menu'=>$menu,'paid'=>$this->audience==='paid','registrationOpen'=>isset($targets['register']),'marketing'=>$marketing?(new PublicSiteMarketing($this->db,$this))->data():[]];
    }
}
