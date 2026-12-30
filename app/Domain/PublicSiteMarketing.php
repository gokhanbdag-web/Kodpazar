<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Dependencies;

final class PublicSiteMarketing
{
    public const TYPES=['marketplace'=>'Pazaryeri','shipping'=>'Kargo','invoice'=>'E-Fatura'];
    public function __construct(private Database $db,private PublicSite $site) {}

    public function sections(bool $public=true): array
    {
        $rows=$this->db->all('SELECT section_key,title,body,position,visible,revision,image_mime FROM public_site_sections WHERE audience=?'.($public?' AND visible=1':'').' ORDER BY position,section_key',[$this->site->audience()]);
        foreach($rows as &$row)$row['body']=DescriptionMarkup::sanitize($row['body']);
        unset($row);
        return $rows;
    }

    public function modules(): array
    {
        return $this->db->all('SELECT id,name,type,version,manifest,active FROM modules WHERE installed=1 ORDER BY type,name,id');
    }

    public function brands(bool $public=true): array
    {
        $rows=$this->db->all('SELECT id,category,name,module_id,position,visible,revision,image_mime FROM public_site_brands WHERE audience=?'.($public?' AND visible=1':'').' ORDER BY position,name,id',[$this->site->audience()]);
        $modules=$this->modules();
        $byId=array_column($modules,null,'id');
        $ready=array_column(Dependencies::filter(array_values(array_filter($modules,fn($m)=>(bool)$m['active']))),null,'id');
        foreach($rows as &$row){
            $module=$byId[$row['module_id']]??null;
            if($module&&$module['type']!==$row['category'])$module=null;
            $row['state']=!$module?'uninstalled':(!$module['active']?'inactive':(isset($ready[$module['id']])?'installed-active':'dependency-blocked'));
        }
        unset($row);
        return $rows;
    }

    public function data(): array
    {
        $sections=$this->sections();$visible=array_fill_keys(array_column($sections,'section_key'),true);
        $brands=array_values(array_filter($this->brands(),fn($brand)=>isset($visible[$brand['category']])));
        return ['sections'=>$sections,'brands'=>$brands,'plans'=>$this->site->audience()==='paid'?(new PublicPlans($this->db))->rows():[]];
    }

    public function send(string $kind,string $id,bool $preview=false): void
    {
        if($kind==='content'&&preg_match('/^[1-9][0-9]{0,18}$/D',$id)){(new PublicSiteMedia($this->db,$this->site))->send((int)$id,$preview);return;}
        if($kind==='section'&&preg_match('/^[a-z0-9-]{1,32}$/D',$id)){
            $row=$this->db->one('SELECT image_mime,image_data FROM public_site_sections WHERE audience=? AND section_key=? AND visible=1',[$this->site->audience(),$id]);
        }elseif($kind==='brand'&&preg_match('/^[1-9][0-9]{0,18}$/D',$id)){
            $row=$this->db->one('SELECT b.image_mime,b.image_data FROM public_site_brands b JOIN public_site_sections s ON s.audience=b.audience AND s.section_key=b.category AND s.visible=1 WHERE b.audience=? AND b.id=? AND b.visible=1',[$this->site->audience(),$id]);
        }else throw new HttpError(404,'Görsel bulunamadı.');
        if(!$row||!in_array($row['image_mime'],['image/png','image/jpeg','image/webp'],true)||!is_string($row['image_data'])||$row['image_data']==='')throw new HttpError(404,'Görsel bulunamadı.');
        header('Content-Type: '.$row['image_mime']);
        header('Content-Disposition: inline');
        header('Content-Length: '.strlen($row['image_data']));
        echo $row['image_data'];
    }
}
