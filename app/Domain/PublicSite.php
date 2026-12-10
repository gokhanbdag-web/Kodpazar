<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,Mode};

final class PublicSite
{
    private string $audience;

    public function __construct(private Database $db,array $config)
    {
        if(!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
        $this->audience=Mode::packages($config)?'paid':'free';
    }

    public function audience(): string { return $this->audience; }

    public function settings(): array
    {
        $row=$this->db->one('SELECT s.*,p.highlights_title,p.highlights,p.pricing_title,p.pricing_summary FROM public_site_settings s JOIN public_site_presentation p ON p.audience=s.audience WHERE s.audience=?',[$this->audience]);
        if(!$row)throw new HttpError(503,'Site yapılandırması bulunamadı.');
        return $row;
    }

    public function pages(): array
    {
        return $this->db->all('SELECT * FROM public_site_pages WHERE audience=? ORDER BY slug',[$this->audience]);
    }

    public function page(string $slug,bool $preview=false): array
    {
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)||strlen($slug)>80)throw new HttpError(404,'Sayfa bulunamadı.');
        $row=$this->db->one('SELECT * FROM public_site_pages WHERE audience=? AND slug=?'.($preview?'':' AND published=1'),[$this->audience,$slug]);
        if(!$row)throw new HttpError(404,'Sayfa bulunamadı.');
        $row['body']=DescriptionMarkup::sanitize($row['body']);
        return $row;
    }

    public function links(): array
    {
        return $this->db->all('SELECT * FROM public_site_links WHERE audience=? ORDER BY placement,position,id',[$this->audience]);
    }

    public function targets(bool $publishedOnly=false): array
    {
        $targets=['home'=>'Ana sayfa','login'=>'Müşteri girişi','personnel-login'=>'Personel girişi'];
        if($this->audience==='paid')$targets+=['plans-public'=>'Paketler','purchase-activate'=>'Ödenmiş paketi etkinleştir'];
        elseif(!$publishedOnly||(new Registration($this->db))->enabled())$targets['register']='Firma başvurusu';
        foreach($this->db->all('SELECT slug,title,published FROM public_site_pages WHERE audience=? ORDER BY slug',[$this->audience]) as $page){
            if($page['slug']==='home'||($publishedOnly&&!$page['published']))continue;
            $targets['page:'.$page['slug']]=$page['title'];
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
        $menu=['header'=>[],'footer'=>[]];
        foreach($this->links() as $row){
            if(!$row['enabled']||!isset($targets[$row['target']]))continue;
            $menu[$row['placement']][]=$row;
        }
        return ['settings'=>$settings,'menu'=>$menu,'paid'=>$this->audience==='paid','registrationOpen'=>isset($targets['register']),'marketing'=>$marketing?(new PublicSiteMarketing($this->db,$this))->data():[]];
    }
}
