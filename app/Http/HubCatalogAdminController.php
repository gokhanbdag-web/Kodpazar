<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Domain\HubCatalogBulk;

final class HubCatalogAdminController
{
    private static function text($v,int $max): string
    {
        if(!is_string($v)||strlen($v)>$max||!preg_match('//u',$v)||preg_match('/[\x00-\x1f\x7f]/',$v))throw new HttpError(422,'Geçersiz seçim alanı.');
        return trim($v);
    }

    private static function ids(array $p,string $list,string $text): array
    {
        $items=$p[$list]??[];
        if(!is_array($items)||count($items)>200)throw new HttpError(422,'Kategori seçimi geçersiz.');
        $value=self::text($p[$text]??'',4000);
        if($value!=='')$items=array_merge($items,preg_split('/[ ,]+/D',$value));
        if(count($items)>200)throw new HttpError(422,'Kategori kökü sınırı aşıldı.');
        return array_map(static fn($id)=>ApiInput::integer($id,'category_id'),$items);
    }

    public static function handle(Database $db,array $user,array $menu,bool $post): void
    {
        $bulk=new HubCatalogBulk($db);
        $query=self::text($_GET['q']??'',180);
        $preview=null;
        if($post){
            $p=$_POST;$action=self::text($p['action']??'',32);
            $app=ApiInput::integer($p['app_id']??null,'app_id');
            $roots=self::ids($p,'root_ids','roots_text');$exclude=self::ids($p,'exclude_ids','exclude_text');$profile=self::text($p['profile']??'',80);
            if($action==='preview')$preview=$bulk->preview($user,$app,$roots,$exclude,$profile);
            elseif($action==='approve'){
                HubManagementInput::confirm($p['confirmed']??null);
                $done=$bulk->approve($user,$app,$roots,$exclude,$profile,self::text($p['digest']??'',64),true);
                $_SESSION['flash']='Kategori kapsamı kaydedildi: '.count($done['add']).' eklendi, '.count($done['remove']).' kaldırıldı.';
                View::redirect('hub-admin',['catalog'=>'1']);
            }elseif($action==='save-profile'){
                HubManagementInput::confirm($p['confirmed']??null);
                $revision=$bulk->saveProfile($user,$app,$roots,$exclude,$profile,self::text($p['digest']??'',64),self::text($p['profile_key']??'',64),self::text($p['profile_name']??'',720),ApiInput::integer($p['expected_revision']??null,'expected_revision',0,2147483646),true);
                $_SESSION['flash']='Profil sürümü '.$revision.' kaydedildi. Hedef kapsamı değiştirilmedi.';
                View::redirect('hub-admin',['catalog'=>'1']);
            }else throw new HttpError(405,'Katalog yönetim işlemi bulunamadı.');
        }
        View::render('hub_catalog_admin',['title'=>'Merkezi katalog seçim sihirbazı','preview'=>$preview,'query'=>$query]+$bulk->options($user,$query),$menu,$user);
    }
}
