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
        $items=array_values(array_unique(array_map(static fn($id)=>ApiInput::integer($id,'category_id'),$items),SORT_REGULAR));
        if(count($items)>200)throw new HttpError(422,'Kategori kökü sınırı aşıldı.');
        sort($items,SORT_NUMERIC);return $items;
    }

    public static function handle(Database $db,array $user,array $menu,bool $post): void
    {
        $bulk=new HubCatalogBulk($db);
        $query=self::text($_GET['q']??'',180);
        $page=ApiInput::integer($_GET['page']??1,'page',1,1000);
        $parent=ApiInput::integer($_GET['parent']??0,'parent',0);
        $preview=null;$draft=[];
        if($post){
            $p=$_POST;$action=self::text($p['action']??'',32);
            if($action==='cancel-profile'||$action==='export-profile'){
                $key=self::text($p['profile_key']??'',64);
                HubManagementInput::confirm($p['confirmed']??null);
                if($action==='cancel-profile'){
                    $expected=ApiInput::integer($p['expected_revision']??null,'expected_revision',1,2147483647);
                    $count=$bulk->cancelProfile($user,$key,$expected,true);
                    $_SESSION['flash']='Profilin '.$count.' sürümü iptal edildi; geçmiş kayıtlar korundu.';
                    View::redirect('hub-admin',['catalog'=>'1']);
                }
                $revision=ApiInput::integer($p['profile_revision']??null,'profile_revision',1,2147483647);
                $document=$bulk->exportProfile($user,$key,$revision);
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="kodpazar-category-profile-'.$key.'-v'.$revision.'.json"');
                header('Cache-Control: no-store, private');
                header('X-Content-Type-Options: nosniff');
                echo json_encode($document,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
                exit;
            }
            $app=ApiInput::integer($p['app_id']??null,'app_id');
            $roots=self::ids($p,'root_ids','roots_text');$exclude=self::ids($p,'exclude_ids','exclude_text');$singles=self::ids($p,'single_ids','singles_text');$profile=self::text($p['profile']??'',80);
            $all=($p['include_all']??'0');
            if(!in_array($all,['0','1'],true))throw new HttpError(422,'Geçersiz tüm kapsam seçimi.');
            $all=$all==='1';
            $query=self::text($p['search']??$query,180);
            $page=ApiInput::integer($p['category_page']??$page,'page',1,1000);
            $parent=ApiInput::integer($p['category_parent']??$parent,'parent',0);
            $browse=$p['browse']??null;
            if($browse!==null){
                if($action!=='preview')throw new HttpError(422,'Geçersiz kategori gezinme işlemi.');
                switch($browse){
                    case 'search':$page=1;$parent=0;break;
                    case 'next':$page=min(1000,$page+1);break;
                    case 'previous':$page=max(1,$page-1);break;
                    case 'open':$parent=ApiInput::integer($p['branch_id']??null,'branch_id');$query='';$page=1;break;
                    case 'root':$query='';$parent=0;$page=1;break;
                    case 'clear':$roots=[];$exclude=[];$singles=[];$profile='';$all=false;break;
                    default:throw new HttpError(422,'Geçersiz kategori gezinme işlemi.');
                }
            }elseif($action==='preview')$preview=$bulk->preview($user,$app,$roots,$exclude,$profile,$singles,$all);
            elseif($action==='preview-page')$preview=$bulk->preview($user,$app,$roots,$exclude,$profile,$singles,$all,ApiInput::integer($p['preview_page']??null,'preview_page',1,1001),self::text($p['digest']??'',64));
            elseif($action==='approve'){
                HubManagementInput::confirm($p['confirmed']??null);
                $done=$bulk->approve($user,$app,$roots,$exclude,$profile,self::text($p['digest']??'',64),true,$singles,$all);
                $_SESSION['flash']='Kategori kapsamı kaydedildi: '.count($done['add']).' eklendi, '.count($done['remove']).' kaldırıldı.';
                View::redirect('hub-admin',['catalog'=>'1']);
            }elseif($action==='save-profile'){
                HubManagementInput::confirm($p['confirmed']??null);
                $revision=$bulk->saveProfile($user,$app,$roots,$exclude,$profile,self::text($p['digest']??'',64),self::text($p['profile_key']??'',64),self::text($p['profile_name']??'',720),ApiInput::integer($p['expected_revision']??null,'expected_revision',0,2147483646),true,$singles,$all);
                $_SESSION['flash']='Profil sürümü '.$revision.' kaydedildi. Hedef kapsamı değiştirilmedi.';
                View::redirect('hub-admin',['catalog'=>'1']);
            }else throw new HttpError(405,'Katalog yönetim işlemi bulunamadı.');
            $draft=['app_id'=>$app,'roots'=>$roots,'exclusions'=>$exclude,'singles'=>$singles,'profile'=>$profile,'include_all'=>$all];
        }
        View::render('hub_catalog_admin',['title'=>'Merkezi katalog seçim sihirbazı','preview'=>$preview,'draft'=>$draft,'query'=>$query]+$bulk->options($user,$query,$page,$parent),$menu,$user);
    }
}
