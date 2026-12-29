<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class HubCatalogProfileHistory
{
    public static function status(Database $db,int $scope,string $key,int $revision,string $json): array
    {
        $events=$db->all('SELECT event_no,event_type,content_sha256 FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=? AND revision=? ORDER BY event_no FOR SHARE',[$scope,$key,$revision]);
        if(!$events)throw new HttpError(409,'Profil geçmişi doğrulanamadı.');
        $digest=hash('sha256',$json);$expected=1;$state=null;
        foreach($events as $event){
            if((int)$event['event_no']!==$expected++||!hash_equals($event['content_sha256'],$digest))throw new HttpError(409,'Profil geçmişi doğrulanamadı.');
            $next=$event['event_type'];
            if($state===null){
                if($next!=='created')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='created'){
                if(!in_array($next,['cancelled','restore_quarantine'],true))throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='cancelled'){
                if($next!=='restore_quarantine')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }elseif($state==='restore_quarantine'){
                if($next!=='restore_quarantine')throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            }else throw new HttpError(409,'Profil geçmişi geçişi geçersiz.');
            $state=$next;
        }
        return ['event_type'=>$state,'content_sha256'=>$digest];
    }

    public static function append(Database $db,int $scope,string $key,int $revision,string $type,string $json): void
    {
        if(!in_array($type,['created','cancelled','restore_quarantine'],true))throw new \\LogicException('Invalid profile history event.');
        $last=$db->one('SELECT event_no FROM hub_catalog_selection_profile_events WHERE owner_scope=? AND profile_key=? AND revision=? ORDER BY event_no DESC LIMIT 1 FOR UPDATE',[$scope,$key,$revision]);
        $sequence=(int)($last['event_no']??0)+1;
        if($sequence>2147483647)throw new HttpError(409,'Profil geçmişi sınırı aşıldı.');
        $db->execute('INSERT INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())',[$scope,$key,$revision,$sequence,$type,hash('sha256',$json)]);
    }
}
