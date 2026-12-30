<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Database,HttpError};
use KodPazar\Domain\{HubCapabilities,HubDelegation,HubManagement,HubServiceIdentity,HubStockAuthority};

final class HubManagementController
{
    public static function handle(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        Auth::requireRole($user,['owner']);
        $identity=new HubServiceIdentity($db,$config['hub_audience']??'local-management');
        $delegation=new HubDelegation($db,$identity);
        $capabilities=new HubCapabilities($db,$delegation);$hub=new HubManagement($db,$capabilities);
        $preview=null;
        $connection=ApiInput::integer(($post?$_POST:$_GET)['connection_id']??0,'connection_id',0);
        if($post){
            if(!$connection)throw new HttpError(422,'Bağlantı seçin.');
            $action=HubManagementInput::string($_POST['action']??null,32);
            if($action==='stock-recover'){
                HubManagementInput::confirm($_POST['confirmed']??null);
                (new HubStockAuthority($db,$capabilities))->recoverLocal($connection,'1',HubManagementInput::string($_POST['review_ref']??null,32),true);
                View::redirect('hub-management',['connection_id'=>$connection]);
            }
            if($action==='stock-register'){
                HubManagementInput::confirm($_POST['confirmed']??null);
                $meta=$capabilities->manageLocal($connection,'1',static fn(array $row,array $metadata)=>$metadata);
                if(!($meta['operations']['sync_stock']['ui']??false))throw new HttpError(403,'Kaynak stok yetkisi yok.');
                (new HubStockAuthority($db,$capabilities))->registerLocal($connection,'1',HubManagementInput::string($_POST['pool_ref']??null));
                View::redirect('hub-management',['connection_id'=>$connection]);
            }
            if($action==='delegate'){
                $scope=HubManagementInput::string($_POST['scope']??null,32);
                if(!in_array($scope,['connection.read','category.manage','credential.write','stock.write','projection.write'],true))throw new HttpError(403,'Delegasyon kapsamı geçersiz.');
                $meta=(new HubCapabilities($db,$delegation))->manageLocal($connection,'1',static fn(array $row,array $metadata)=>$metadata);
                if(($scope==='category.manage'&&!($meta['operations']['category_map']['ui']??false))||($scope==='credential.write'&&$meta['auth']==='none'))throw new HttpError(403,'Delegasyon kapsamı yetkili değil.');
                if(in_array($scope,['stock.write','projection.write'],true)&&(!($meta['operations']['sync_stock']['ui']??false)||!self::source($db,(int)$user['tenant_id'],$connection)['registered']))throw new HttpError(403,'Onaylı stok kaynağı gerekli.');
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
        View::render('hub_management',['title'=>'Universal Hub bağlantıları','connections'=>$connections,'selected'=>$selected,'targets'=>$targets,'preview'=>$preview,'connection'=>$connection,'stockSource'=>$selected?self::source($db,(int)$user['tenant_id'],$connection):null],$menu,$user);
    }

    private static function source(Database $db,int $tenant,int $connection): array
    {
        $r=$db->one('SELECT r.pool_ref,a.connection_id registered_connection,k.tenant_id cutoff_tenant FROM hub_source_pool_reviews r LEFT JOIN hub_stock_authorities a ON a.tenant_id=r.tenant_id AND a.pool_ref=r.pool_ref AND a.connection_id=r.connection_id LEFT JOIN hub_stock_cutoffs k ON k.tenant_id=a.tenant_id AND k.pool_ref=a.pool_ref WHERE r.tenant_id=? AND r.connection_id=?',[$tenant,$connection]);
        return ['review_ref'=>$r&&$r['cutoff_tenant']!==null?($db->one('SELECT review_ref FROM hub_stock_recovery_reviews WHERE tenant_id=? AND pool_ref=? AND active=1 ORDER BY reviewed_at DESC,review_ref DESC LIMIT 1',[$tenant,$r['pool_ref']])['review_ref']??null):null,'pool'=>$r['pool_ref']??null,'registered'=>$r&&$r['registered_connection']!==null&&$r['cutoff_tenant']===null,'cutoff'=>$r&&$r['cutoff_tenant']!==null];
    }
}
