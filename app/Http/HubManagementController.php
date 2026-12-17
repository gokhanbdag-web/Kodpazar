<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Database,HttpError};
use KodPazar\Domain\{HubCapabilities,HubDelegation,HubManagement,HubServiceIdentity};

final class HubManagementController
{
    public static function handle(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        Auth::requireRole($user,['owner']);
        $identity=new HubServiceIdentity($db,$config['hub_audience']??'local-management');
        $delegation=new HubDelegation($db,$identity);
        $hub=new HubManagement($db,new HubCapabilities($db,$delegation));
        $preview=null;
        $connection=ApiInput::integer(($post?$_POST:$_GET)['connection_id']??0,'connection_id',0);
        if($post){
            if(!$connection)throw new HttpError(422,'Bağlantı seçin.');
            $action=HubManagementInput::string($_POST['action']??null,32);
            if($action==='delegate'){
                $scope=HubManagementInput::string($_POST['scope']??null,32);
                if(!in_array($scope,['connection.read','category.manage','credential.write'],true))throw new HttpError(403,'Delegasyon kapsamı geçersiz.');
                $meta=(new HubCapabilities($db,$delegation))->manageLocal($connection,'1',static fn(array $row,array $metadata)=>$metadata);
                if(($scope==='category.manage'&&!($meta['operations']['category_map']['ui']??false))||($scope==='credential.write'&&$meta['auth']==='none'))throw new HttpError(403,'Delegasyon kapsamı yetkili değil.');
                HubManagementInput::confirm($_POST['confirmed']??null);
                $c=$db->one('SELECT b.app_id,h.binding_id,h.sector_id FROM hub_connection_bindings h JOIN hub_tenant_bindings b ON b.id=h.binding_id AND b.tenant_id=h.tenant_id WHERE h.connection_id=? AND h.tenant_id=? AND h.active=1',[$connection,$user['tenant_id']]);
                if(!$c)throw new HttpError(403,'Hub bağlantısı yetkili değil.');
                // H02 rechecks owner, scope, current app/binding/connection and session.
                $grant=$delegation->approve((int)$c['app_id'],(int)$c['binding_id'],(int)$c['sector_id'],$connection,HubManagementInput::string($_POST['subject']??null),$scope,300);
                View::render('hub_delegation',['title'=>'Hub delegasyonu','grant'=>$grant,'connection'=>$connection],$menu,$user);
                return;
            }
            if($action==='delegate-revoke'){
                HubManagementInput::confirm($_POST['confirmed']??null);
                $delegation->revoke(HubManagementInput::string($_POST['grant']??null,32));
                View::redirect('hub-management',['connection_id'=>$connection]);
            }
            $args=$_POST;unset($args['_csrf'],$args['action'],$args['connection_id']);
            $args=HubManagementInput::arguments($action,$args);
            $result=$hub->local($connection,$action,$args);
            if($action==='preview')$preview=$result;
            else{$_SESSION['flash']='Kategori hedefi güncellendi.';View::redirect('hub-management',['connection_id'=>$connection]);}
        }
        $connections=$hub->localConnections();
        $selected=null;
        foreach($connections as $item)if((int)$item['id']===$connection)$selected=$item;
        if($connection&&!$selected)throw new HttpError(403,'Hub bağlantısı yetkili değil.');
        $targets=[];
        if($selected&&$selected['metadata']['type']==='marketplace'&&($selected['metadata']['operations']['category_map']['ui']??false)){
            $targets=$hub->local($connection,'targets',['after'=>ApiInput::integer($_GET['after']??0,'after',0)])['targets'];
        }
        View::render('hub_management',['title'=>'Universal Hub bağlantıları','connections'=>$connections,'selected'=>$selected,'targets'=>$targets,'preview'=>$preview,'connection'=>$connection],$menu,$user);
    }
}
