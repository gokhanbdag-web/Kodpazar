<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Database,HttpError,Mode};
use KodPazar\Domain\{CoreApplicationRegistry,CoreApplicationBindings,CoreApplicationConnections,CoreApplicationProvisioning,HubServiceIdentity,HubCapabilities,HubDelegation,HubStockAuthority,HubProjectionPolicy};

final class HubAdminController
{
    private static function id(array $p,string $name): int
    {
        return ApiInput::integer($p[$name]??null,$name);
    }

    private static function value(array $p,string $name,int $max=190): string
    {
        return HubManagementInput::string($p[$name]??null,$max);
    }

    public static function handle(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        if(($_GET['catalog']??null)==='1'){HubCatalogAdminController::handle($db,$user,$menu,$post);return;}
        $registry=new CoreApplicationRegistry($db);
        $data=$db->transaction(function()use($db,$registry,$user,$config,$post){
            $actor=$registry->operator($user);
            if($post){
                $p=$_POST;
                HubManagementInput::confirm($p['confirmed']??null);
                $action=self::value($p,'action',40);
                if($action==='register')$registry->register($actor,self::value($p,'app_key',80),self::value($p,'name',720),self::value($p,'version',32),self::value($p,'source_kind',32));
                elseif($action==='sector')$registry->sector($actor,self::value($p,'namespace',80),self::value($p,'schema_version',32));
                else{
                    $app=self::id($p,'app_id');
                    if($actor['tenant_id']!==null&&$db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? FOR SHARE',[$app,$actor['tenant_id']]))throw new HttpError(403,'Uygulama kapsamı yok.');
                    switch($action){
                        case 'status':
                            $registry->status($actor,$app,self::id($p,'revision'),self::value($p,'status',16));break;
                        case 'grant':
                            if(!in_array($p['enabled']??null,['0','1'],true))throw new HttpError(422,'Yetki durumu gerekli.');
                            $registry->grant($actor,$app,self::id($p,'sector_id'),$p['enabled']==='1');break;
                        case 'bind':
                            (new CoreApplicationBindings($db))->bind($actor,$app,self::id($p,'sector_id'),self::value($p,'external_id'),self::id($p,'owner_id'),self::value($p,'request_id'));break;
                        case 'suspend':
                            (new CoreApplicationBindings($db))->suspend($actor,$app,self::id($p,'binding_id'),self::id($p,'revision'));break;
                        case 'connection':
                            (new CoreApplicationConnections($db))->create($actor,$app,self::id($p,'binding_id'),self::id($p,'sector_id'),self::value($p,'module',80),self::value($p,'name',720));break;
                        case 'auto':
                            if(!in_array($p['enabled']??null,['0','1'],true))throw new HttpError(422,'Yetki durumu gerekli.');
                            (new CoreApplicationProvisioning($db))->approve($actor,$app,$p['enabled']==='1');break;
                        case 'source-review':
                            $identity=new HubServiceIdentity($db,$config['hub_audience']??'local-management');
                            (new HubStockAuthority($db,new HubCapabilities($db,new HubDelegation($db,$identity))))->review($actor,$app,self::id($p,'binding_id'),self::id($p,'sector_id'),self::id($p,'connection_id'),self::value($p,'pool_ref'),true);break;
                        case 'source-recovery-review':
                            $identity=new HubServiceIdentity($db,$config['hub_audience']??'local-management');
                            $ref=(new HubStockAuthority($db,new HubCapabilities($db,new HubDelegation($db,$identity))))->reviewRecovery($actor,$app,self::id($p,'binding_id'),self::id($p,'sector_id'),self::id($p,'connection_id'),self::value($p,'pool_ref'),true);return ['review_ref'=>$ref];
                        case 'projection-target':
                            (new HubProjectionPolicy($db))->registerTarget($actor,$app,self::value($p,'module',80),true);break;
                        case 'projection-prepare-recovery':
                            (new HubProjectionPolicy($db))->prepareRecovery($actor,$app,self::id($p,'revision'),true);break;
                        case 'projection-recover':
                            (new HubProjectionPolicy($db))->recoverTarget($actor,$app,self::id($p,'revision'),true);break;
                        case 'projection-category':
                            if(!in_array($p['enabled']??null,['0','1'],true))throw new HttpError(422,'Kategori hedef durumu gerekli.');
                            (new HubProjectionPolicy($db))->selectCategory($actor,$app,self::id($p,'category_id'),$p['enabled']==='1',true);break;
                        case 'projection-tariff':
                            if(!in_array($p['inherit']??null,['0','1'],true))throw new HttpError(422,'Alt kategori devri gerekli.');
                            $effective=($p['effective']??'')===''?null:self::value($p,'effective',19);
                            (new HubProjectionPolicy($db))->approveTariff($actor,$app,self::id($p,'category_id'),ApiInput::integer($p['expected_revision']??null,'expected_revision',0,2147483646),ApiInput::integer($p['commission_bps']??null,'commission_bps',0,10000),ApiInput::integer($p['vat_bps']??null,'vat_bps',0,10000),$p['inherit']==='1',true,$effective);break;
                        case 'key':
                            $encoded=self::value($p,'public_key',44);
                            $key=base64_decode($encoded,true);
                            if($key===false||strlen($key)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||base64_encode($key)!==$encoded)throw new HttpError(422,'Geçerli Ed25519 açık anahtarı gerekli.');
                            (new HubServiceIdentity($db,$config['hub_audience']??'local-management'))->rotate($actor,$app,$key);break;
                        case 'key-revoke':
                            (new HubServiceIdentity($db,$config['hub_audience']??'local-management'))->revoke($actor,$app);break;
                        default:throw new HttpError(405,'Hub yönetim işlemi bulunamadı.');
                    }
                }
                return [];
            }
            $tenantFilter=$actor['tenant_id']===null?'':' AND tenant_id=?';
            $params=$actor['tenant_id']===null?[]:[$actor['tenant_id']];
            $apps=$db->all('SELECT id,app_key,name,source_kind,status,revision FROM hub_applications a WHERE 1=1'.($actor['tenant_id']===null?'':' AND NOT EXISTS (SELECT 1 FROM hub_tenant_bindings b WHERE b.app_id=a.id AND b.tenant_id<>?)').' ORDER BY id DESC LIMIT 200',$params);
            foreach($apps as &$app){$app['service_key']=$db->one('SELECT key_id,expires_at FROM hub_service_keys WHERE app_id=? AND active=1 AND expires_at>UTC_TIMESTAMP()',[$app['id']]);}
            unset($app);
            $bindings=$db->all('SELECT id,app_id,external_tenant_id,tenant_id,status,revision FROM hub_tenant_bindings WHERE 1=1'.$tenantFilter.' ORDER BY id DESC LIMIT 200',$params);
            $owners=$db->all("SELECT id,CONCAT('Firma #',tenant_id,' / hesap #',id) name FROM account_identities WHERE role='owner' AND active=1".$tenantFilter.' ORDER BY id DESC LIMIT 200',$params);
            $targetApps=[];foreach($apps as $a){if($a['source_kind']==='web_panel'&&$a['status']==='active')$targetApps[]=$a;}
            $targetModules=$db->all("SELECT id,name FROM modules WHERE installed=1 AND active=1 AND type='marketplace' ORDER BY name LIMIT 200");
            $targetOptions=[];$recoveryTargets=[];foreach($targetApps as $a){$target=$db->one('SELECT target_app_id,active FROM hub_projection_targets WHERE target_app_id=?',[$a['id']]);if($target){$recoveryTargets[]=$a+['target_active'=>(int)$target['active']===1,'recovery'=>$db->one('SELECT barrier_revision,state FROM hub_target_recovery_state WHERE target_app_id=?',[$a['id']])];if((int)$target['active']===1)$targetOptions[]=$a;}}
            $boundConnections=$db->all("SELECT h.connection_id id,CONCAT('#',h.connection_id,' · bağ ',h.binding_id,' · sektör ',h.sector_id,' · ',CONVERT(c.name USING utf8mb4) COLLATE utf8mb4_unicode_ci) name FROM hub_connection_bindings h JOIN connections c ON c.id=h.connection_id AND c.tenant_id=h.tenant_id WHERE h.active=1 AND c.active=1".($actor['tenant_id']===null?'':' AND h.tenant_id=?').' ORDER BY h.connection_id DESC LIMIT 200',$params);
            return ['recoveryTargets'=>$recoveryTargets,'targetApps'=>$targetApps,'targetModules'=>$targetModules,'targetOptions'=>$targetOptions,'boundConnections'=>$boundConnections,'apps'=>$apps,'bindings'=>$bindings,'owners'=>$owners,'sectors'=>$db->all('SELECT id,namespace name,schema_version FROM hub_sector_profiles WHERE active=1 ORDER BY namespace LIMIT 200'),'modules'=>$db->all('SELECT id,name FROM modules WHERE installed=1 AND active=1 ORDER BY name LIMIT 200'),'autoAllowed'=>Mode::saas($config)&&!Mode::packages($config)];
        });
        if($post){$_SESSION['flash']=isset($data['review_ref'])?'Kurtarma inceleme referansı: '.$data['review_ref']:'Hub yönetim işlemi kaydedildi.';View::redirect('hub-admin');}
        View::render('hub_admin',['title'=>'Universal Hub yönetimi']+$data,$menu,$user);
    }
}
