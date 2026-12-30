<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class PublicSiteMenuEditor
{
    public function __construct(private Database $db,private PublicSite $site) {}

    private function menu(int $id): array
    {
        $row=$this->db->one('SELECT * FROM public_site_menus WHERE audience=? AND id=? FOR UPDATE',[$this->site->audience(),$id]);
        if(!$row)throw new HttpError(404,'Menü bulunamadı.');
        return $row;
    }

    public function navigation(array $input): void
    {
        $audience=$this->site->audience();$nav=$this->site->navigation();
        if((int)$nav['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Site yerleşimi değişti.');
        $home=PublicSiteInput::integer($input,'homepage_id',1);
        if(!$this->db->one('SELECT id FROM public_site_pages WHERE audience=? AND id=? AND published=1',[$audience,$home]))throw new HttpError(422,'Ana sayfa bu siteye ait yayımlanmış bir sayfa olmalıdır.');
        $ids=[];
        foreach(['header_menu_id','footer_menu_id'] as $field){$id=PublicSiteInput::integer($input,$field);if($id)$this->menu($id);$ids[]=$id?:null;}
        $logo=PublicSiteInput::integer($input+['logo_media_id'=>0],'logo_media_id');
        if($logo&&!$this->db->one('SELECT id FROM public_site_media WHERE audience=? AND id=?',[$audience,$logo]))throw new HttpError(422,'Site logosu bu siteye ait olmalıdır.');
        $this->db->execute('UPDATE public_site_navigation SET homepage_id=?,header_menu_id=?,footer_menu_id=?,logo_media_id=?,revision=revision+1 WHERE audience=?',[$home,...$ids,$logo?:null,$audience]);
    }

    public function save(array $input,string $action): void
    {
        $id=PublicSiteInput::integer($input,'id');$row=$id?$this->menu($id):null;$audience=$this->site->audience();
        if($row&&(int)$row['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Menü değişti.');
        if($action==='menu-delete'){
            if(!$row)throw new HttpError(404,'Menü bulunamadı.');
            $nav=$this->site->navigation();
            if(in_array($id,[(int)$nav['header_menu_id'],(int)$nav['footer_menu_id']],true))throw new HttpError(409,'Önce üst ve alt menü atamasını değiştirin.');
            $this->db->execute('DELETE FROM public_site_links WHERE audience=? AND menu_id=?',[$audience,$id]);
            $this->db->execute('DELETE FROM public_site_menus WHERE audience=? AND id=?',[$audience,$id]);return;
        }
        $name=PublicSiteInput::text($input,'name',80);
        if($this->db->one('SELECT id FROM public_site_menus WHERE audience=? AND name=? AND id<>?',[$audience,$name,$action==='menu-duplicate'?0:$id]))throw new HttpError(409,'Menü adı kullanılıyor.');
        if($action==='menu-duplicate'||!$row){
            if(count($this->site->menus())>=20)throw new HttpError(422,'En fazla 20 menü oluşturulabilir.');
            if($action==='menu-duplicate'&&!$row)throw new HttpError(404,'Menü bulunamadı.');
            $this->db->execute('INSERT INTO public_site_menus(audience,name,enabled) VALUES(?,?,?)',[$audience,$name,$action==='menu-duplicate'?0:PublicSiteInput::flag($input,'enabled')]);
            $newId=$this->db->id();
            if($row){
                $copies=[];$links=array_values(array_filter($this->site->links(),fn($link)=>(int)$link['menu_id']===$id));
                foreach($links as $link){
                    $this->db->execute('INSERT INTO public_site_links(audience,menu_id,placement,label,target,position,enabled,page_id,custom_url,new_tab) VALUES(?,?,?,?,?,?,?,?,?,?)',[$audience,$newId,$link['placement'],$link['label'],$link['target'],$link['position'],$link['enabled'],$link['page_id'],$link['custom_url'],$link['new_tab']]);
                    $copies[(int)$link['id']]=$this->db->id();
                }
                foreach($links as $link)if($link['parent_id'])$this->db->execute('UPDATE public_site_links SET parent_id=? WHERE id=?',[$copies[(int)$link['parent_id']],$copies[(int)$link['id']]]);
            }
        }else $this->db->execute('UPDATE public_site_menus SET name=?,enabled=?,revision=revision+1 WHERE audience=? AND id=?',[$name,PublicSiteInput::flag($input,'enabled'),$audience,$id]);
    }

    private function hierarchy(array $parents): void
    {
        foreach($parents as $id=>$parent){
            $seen=[$id=>true];$depth=1;
            while($parent){
                if(!array_key_exists($parent,$parents)||isset($seen[$parent])||++$depth>4)throw new HttpError(422,'Menü ilişkisi geçersiz. En fazla dört seviye kullanılabilir.');
                $seen[$parent]=true;$parent=$parents[$parent];
            }
        }
    }

    public function order(array $input): void
    {
        $id=PublicSiteInput::integer($input,'menu_id',1);$menu=$this->menu($id);
        if((int)$menu['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Menü değişti.');
        try{$order=json_decode(PublicSiteInput::text($input,'order',12000),true,8,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new HttpError(422,'Geçersiz menü sırası.');}
        $rows=array_values(array_filter($this->site->links(),fn($link)=>(int)$link['menu_id']===$id));
        if(!is_array($order)||count($order)!==count($rows))throw new HttpError(422,'Menünün bütün bağlantıları gönderilmelidir.');
        $current=array_fill_keys(array_column($rows,'id'),true);$parents=[];$positions=[];
        foreach($order as $item){
            if(!is_array($item))throw new HttpError(422,'Geçersiz menü sırası.');
            $link=PublicSiteInput::integer($item,'id',1);
            if(!isset($current[$link])||isset($parents[$link]))throw new HttpError(422,'Geçersiz veya yinelenen bağlantı.');
            $parents[$link]=PublicSiteInput::integer($item,'parent_id');$positions[$link]=PublicSiteInput::integer($item,'position',0,999);
        }
        $this->hierarchy($parents);
        foreach($parents as $link=>$parent)$this->db->execute('UPDATE public_site_links SET parent_id=?,position=?,revision=revision+1 WHERE audience=? AND id=?',[$parent?:null,$positions[$link],$this->site->audience(),$link]);
        $this->db->execute('UPDATE public_site_menus SET revision=revision+1 WHERE id=?',[$id]);
    }

    public function link(array $input,string $action): void
    {
        $id=PublicSiteInput::integer($input,'id');$audience=$this->site->audience();
        $row=$id?$this->db->one('SELECT * FROM public_site_links WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]):null;
        if($id&&!$row)throw new HttpError(404,'Menü kaydı bulunamadı.');
        if($row&&(int)$row['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Menü değişti.');
        if($action==='link-delete'){if(!$row)throw new HttpError(404,'Menü kaydı bulunamadı.');$this->removeLinks([$id]);return;}
        $placement=PublicSiteInput::text($input+['placement'=>'header'],'placement',10);
        if(!in_array($placement,['header','footer'],true))throw new HttpError(422,'Geçersiz menü konumu.');
        $menuId=PublicSiteInput::integer($input+['menu_id'=>$this->site->navigation()[$placement.'_menu_id']??0],'menu_id',1);
        $this->menu($menuId);$parent=PublicSiteInput::integer($input+['parent_id'=>0],'parent_id');
        $target=PublicSiteInput::text($input,'target',100);$page=null;$custom='';
        if($target==='custom'||str_starts_with($target,'url:')){$custom=$this->site->safeUrl(PublicSiteInput::text($input,'custom_url',1000));$target='url:'.hash('sha256',$custom);}
        elseif(str_starts_with($target,'page:')||str_starts_with($target,'page-id:')){
            $field=str_starts_with($target,'page-id:')?'id':'slug';$value=substr($target,$field==='id'?8:5);
            if($field==='id'&&!preg_match('/^[1-9][0-9]{0,18}$/D',$value))throw new HttpError(422,'Geçersiz sayfa.');
            $page=$this->db->one('SELECT id FROM public_site_pages WHERE audience=? AND '.$field.'=?',[$audience,$value]);
            if(!$page)throw new HttpError(422,'Sayfa bu siteye ait değil.');$page=(int)$page['id'];$target='page-id:'.$page;
        }elseif(!isset($this->site->targets()[$target]))throw new HttpError(422,'Bu mod için geçersiz menü hedefi.');
        $links=array_values(array_filter($this->site->links(),fn($link)=>(int)$link['menu_id']===$menuId));$parents=[];
        foreach($links as $link){$parents[(int)$link['id']]=(int)$link['parent_id'];if((int)$link['id']!==$id&&$link['target']===$target)throw new HttpError(409,'Menü hedefi zaten mevcut.');}
        if($row&&(int)$row['menu_id']!==$menuId&&$this->db->one('SELECT id FROM public_site_links WHERE audience=? AND parent_id=? LIMIT 1',[$audience,$id]))throw new HttpError(409,'Alt bağlantıları olan kayıt başka menüye taşınamaz. Önce alt bağlantıları düzenleyin.');
        $parents[$id?:-1]=$parent;$this->hierarchy($parents);
        $values=[$menuId,$parent?:null,$page,$custom,PublicSiteInput::flag($input+['new_tab'=>'0'],'new_tab'),$placement,PublicSiteInput::text($input,'label',80),$target,PublicSiteInput::integer($input,'position',0,999),PublicSiteInput::flag($input,'enabled')];
        if($row)$this->db->execute('UPDATE public_site_links SET menu_id=?,parent_id=?,page_id=?,custom_url=?,new_tab=?,placement=?,label=?,target=?,position=?,enabled=?,revision=revision+1 WHERE audience=? AND id=?',[...$values,$audience,$id]);
        else{if(count($links)>=40)throw new HttpError(409,'Bir menüde en fazla 40 bağlantı.');$this->db->execute('INSERT INTO public_site_links(menu_id,parent_id,page_id,custom_url,new_tab,placement,label,target,position,enabled,audience) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[...$values,$audience]);}
        foreach(array_unique([$menuId,(int)($row['menu_id']??$menuId)]) as $changed)$this->db->execute('UPDATE public_site_menus SET revision=revision+1 WHERE id=? AND audience=?',[$changed,$audience]);
    }

    public function removeLinks(array $ids): void
    {
        if(!$ids)return;
        $remove=array_fill_keys(array_map('intval',$ids),true);$links=$this->site->links();$changed=true;
        while($changed){$changed=false;foreach($links as $link)if(isset($remove[(int)$link['parent_id']])&&!isset($remove[(int)$link['id']])){$remove[(int)$link['id']]=true;$changed=true;}}
        $menus=[];
        foreach($links as $link)if(isset($remove[(int)$link['id']])){$menus[(int)$link['menu_id']]=true;$this->db->execute('DELETE FROM public_site_links WHERE audience=? AND id=?',[$this->site->audience(),$link['id']]);}
        foreach(array_keys($menus) as $id)$this->db->execute('UPDATE public_site_menus SET revision=revision+1 WHERE id=? AND audience=?',[$id,$this->site->audience()]);
    }
}
