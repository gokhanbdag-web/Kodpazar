<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class TenantAdminController extends TenantContext
{
    public function read(string $route): void
    {
        $t=$this->tenant;$db=$this->db;
        switch($route){
            case 'system-health':$this->render('system_health',['title'=>'Sistem durumu','health'=>(new \KodPazar\Core\SystemHealth($db,$this->config))->snapshot($t)]);return;
            case 'notifications':
                $service=new \KodPazar\Domain\Notifications($db);
                $filter=$_GET['state']??'all';$type=$_GET['type']??'all';
                if(!is_string($filter)||!is_string($type))throw new HttpError(422,'Geçersiz bildirim filtresi.');
                $page=$service->page($t,$this->user,$filter,$type,ApiInput::integer($_GET['before']??0,'before',0));
                $this->render('notifications',['title'=>'Bildirimler','preferences'=>(new \KodPazar\Domain\NotificationPreferences($db))->rows($this->user),'deliveries'=>$service->deliveryHistory($t,$this->user)]+$page);return;
            case 'finance':
                $ledger=(new \KodPazar\Domain\FinanceLedger($db))->read($t,$_GET);
                if(in_array($_GET['ledger_export']??'',['csv','xlsx'],true)){
                    \KodPazar\Domain\FinanceLedger::download($ledger,(string)$_GET['ledger_export']);return;
                }
                $settlements=new \KodPazar\Domain\Settlements($db,$this->registry);
                $this->render('settlements',['title'=>'Finans ve hakediş','settlements'=>$settlements->rows($t),'receipts'=>(new \KodPazar\Domain\SettlementReceipts($db,$this->registry))->rows($t),'candidates'=>$settlements->candidates($t),'expenses'=>(new \KodPazar\Domain\Expenses($db))->rows($t),'obligations'=>$ledger['obligations'],'obligationTotals'=>(new \KodPazar\Domain\FinanceObligations($db))->totals($t),'financePayments'=>$ledger['payments'],'ledgerFilters'=>$ledger['filters'],'ledgerTruncated'=>$ledger['truncated']]);return;
            case 'modules':$this->render('modules',['title'=>'Entegrasyon yönetimi','modules'=>$this->registry->available($t,false)]);return;
            case 'staff':$this->render('staff',['title'=>'Personel','rows'=>$db->all('SELECT u.id,u.email,u.role,u.active,sr.role_id,EXISTS(SELECT 1 FROM staff_invitations i WHERE i.user_id=u.id) invited FROM account_identities u LEFT JOIN staff_roles sr ON sr.tenant_id=u.tenant_id AND sr.user_id=u.id WHERE u.tenant_id=? ORDER BY u.id',[$t]),'roles'=>(new \KodPazar\Core\Roles($db))->rows($t),'staffModules'=>(new \KodPazar\Core\StaffModulePages($db,$this->registry))->eligible($t),'moduleAccess'=>new \KodPazar\Core\StaffModulePages($db,$this->registry),'moduleScope'=>new \KodPazar\Core\ModulePageScope($db,$this->registry),'resourceScope'=>new \KodPazar\Core\StaffResourceScope($db,$this->registry),'resourceChoices'=>(new \KodPazar\Core\StaffResourceScope($db,$this->registry))->choices($t)]);return;
            case 'company':$this->render('company',['title'=>'Firma bilgileri','company'=>(new \KodPazar\Domain\CompanyProfile($db))->read($t)]);return;
            case 'api-keys':
                $token=$_SESSION['issued_api_token']??null;unset($_SESSION['issued_api_token']);
                $secret=$_SESSION['issued_webhook_secret']??null;unset($_SESSION['issued_webhook_secret']);
                $webhooks=new \KodPazar\Domain\OutboundWebhooks($db,$this->config);
                $this->render('api_keys',['title'=>'API erişimi','rows'=>(new \KodPazar\Core\ApiTokens($db))->rows($t),'issued'=>$token,'webhookSecret'=>$secret,'webhooks'=>$webhooks->rows($t),'deliveries'=>$webhooks->deliveries($t)]);return;
            case 'audit':$this->render('audit',['title'=>'İşlem kayıtları','rows'=>Audit::search($db,$t,$_GET)]);return;
            case 'subscription':$this->render('subscription',['title'=>'Aboneliğim','subscription'=>(new \KodPazar\Domain\SaasMetrics($db,$this->config))->usage($t),'policy'=>(new \KodPazar\Domain\SubscriptionLifecycle($db))->policy($t)]);return;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
    }

    public function mutate(string $route): array
    {
        $p=$_POST;$t=$this->tenant;$db=$this->db;$action=(string)($p['action']??'');
        if($route==='notifications'&&$action==='preferences'){
            (new \KodPazar\Domain\NotificationPreferences($db))->save($t,$this->user,$p['panel']??[],$p['email']??[]);
            return [];
        }
        if($route==='notifications'&&$action==='read-all'){(new \KodPazar\Domain\Notifications($db))->readAll($t,$this->user);return [];}
        if($route==='notifications'&&$action==='read'){(new \KodPazar\Domain\Notifications($db))->read($t,$this->user,(int)$p['id']);return [];}
        if($route==='finance'){
            $settlements=new \KodPazar\Domain\Settlements($db,$this->registry);
            if($action==='settlement-add')$settlements->create($t,(int)$p['order_id'],(string)$p['reference'],(string)$p['amount'],(string)$p['date'],(string)($p['description']??''));
            elseif($action==='settlement-confirm')$settlements->confirm($t,(int)$p['id'],(string)$p['amount'],(string)$p['date']);
            elseif($action==='settlement-receipt')(new \KodPazar\Domain\SettlementReceipts($db,$this->registry))->add($t,(int)$p['id'],(string)$p['receipt_reference'],(string)$p['amount'],(string)$p['date']);
            elseif($action==='settlement-close')(new \KodPazar\Domain\SettlementReceipts($db,$this->registry))->close($t,(int)$p['id']);
            elseif($action==='obligation-add')(new \KodPazar\Domain\FinanceObligations($db))->create($t,(string)$p['direction'],(string)$p['reference'],(string)$p['counterparty'],(string)$p['amount'],(string)$p['date'],(string)($p['description']??''));
            elseif($action==='obligation-payment')(new \KodPazar\Domain\FinancePayments($db))->record($t,(int)$p['id'],(string)$p['reference'],(string)$p['amount'],(string)$p['date'],(string)$p['method']);
            elseif($action==='expense-add')(new \KodPazar\Domain\Expenses($db))->add($t,(string)$p['category'],(string)$p['amount'],(string)$p['date'],(string)$p['description']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='modules'){$this->registry->toggle($t,(string)$p['module_id'],$action==='activate');return [];}
        if($route==='api-keys'){
            $webhooks=new \KodPazar\Domain\OutboundWebhooks($db,$this->config);
            if($action==='webhook-create'){$_SESSION['issued_webhook_secret']=$webhooks->create($t,(string)$p['name'],(string)$p['endpoint'],$p['events']??[],(int)$this->user['id']);return [];}
            if($action==='webhook-disable'){$webhooks->disable($t,(int)$p['id'],(int)$this->user['id']);return [];}
            $tokens=new \KodPazar\Core\ApiTokens($db);
            if($action==='issue')$_SESSION['issued_api_token']=$tokens->issue($t,(string)$p['name'],$p['scopes']??[],(int)$this->user['id']);
            elseif($action==='revoke')$tokens->revoke($t,(int)$p['id'],(int)$this->user['id']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        if($route==='company'){(new \KodPazar\Domain\CompanyProfile($db))->save($t,$p,(int)$this->user['id']);return [];}
        if($route==='staff'){
            if($action==='resource-scope'){(new \KodPazar\Core\StaffResourceScope($db,$this->registry))->save($this->user,(int)$p['user_id'],(string)$p['scope_mode'],in_array($p['scope_mode']??'',['warehouse','combined'],true)?($p['warehouse_ids']??[]):($p['store_ids']??[]),$p['stock_operations']??[],$p['store_ids']??[],($p['local_orders']??'')==='1',($p['store_operations']??'')==='1');return [];}
            if($action==='password-reset'){
                if(($_POST['new_password']??'')!==($_POST['confirmation']??''))throw new \InvalidArgumentException('Parolalar eşleşmiyor.');
                (new \KodPazar\Core\StaffPasswordReset($db,$this->config['key']))->reset($this->user,(int)$p['id'],(string)$p['current_password'],(string)($p['mfa_code']??''),(string)$p['new_password']);
                return [];
            }
            $roles=new \KodPazar\Core\Roles($db);
            if($action==='module-page-scope'){(new \KodPazar\Core\ModulePageScope($db,$this->registry))->save($this->user,(int)$p['user_id'],(string)$p['module_id'],($p['restricted']??'')==='1',$p['connections']??[],$p['operations']??[],($p['restrict_pages']??'')==='1'?($p['pages']??[]):null);return [];}
            if($action==='module-page-access'){(new \KodPazar\Core\StaffModulePages($db,$this->registry))->save($this->user,(int)$p['user_id'],(string)$p['module_id'],(string)$p['access']);return [];}
            if($action==='role-save'){$roles->save($t,(int)($p['role_id']??0),(string)$p['name'],$p['permissions']??[],(int)$this->user['id']);return [];}
            if($action==='role-assign'){$roles->assign($t,(int)$p['user_id'],(int)$p['role_id'],(int)$this->user['id']);return [];}
            if($action==='toggle'){$db->transaction(function()use($db,$t,$p){$db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$t]);$id=(int)$p['id'];if(!$before=$db->one("SELECT id,active FROM account_identities WHERE tenant_id=? AND id=? AND role='staff' FOR UPDATE",[$t,$id]))throw new HttpError(404,'Personel bulunamadı.');if($db->one('SELECT user_id FROM staff_privacy_erasure WHERE user_id=?',[$id]))throw new HttpError(409,'Kimlik bilgileri temizlenmiş personel etkinleştirilemez.');if($db->one('SELECT user_id FROM staff_invitations WHERE user_id=?',[$id]))throw new HttpError(409,'Önce personel daveti doğrulanmalı.');$db->execute('UPDATE account_identities SET active=1-active WHERE id=?',[$id]);(new \KodPazar\Core\ModuleActorRevision($db))->bump($t,$id);(new \KodPazar\Core\SessionStore($db))->revokeAll($id);\KodPazar\Core\AuditChanges::record($db,$t,(int)$this->user['id'],'staff_account',$id,['active'=>(int)$before['active']],['active'=>1-(int)$before['active']]);});return [];}
            if($action==='invite-revoke'){(new \KodPazar\Core\StaffInvitations($db))->revoke($this->user,(int)$p['id']);return [];}
            if($action!=='invite')throw new HttpError(405,'İşlem desteklenmiyor.');
            if(!\KodPazar\Core\AccountMail::enabled())throw new HttpError(503,'Personel daveti için e-posta sunucusu yapılandırılmalı.');
            $email=strtolower(trim((string)($p['email']??'')));
            $token=(new \KodPazar\Core\StaffInvitations($db))->invite($this->user,$email);
            if(!\KodPazar\Core\AccountMail::send($email,'KodPazar personnel invitation',"KodPazar personel girişinde Daveti etkinleştir seçeneğini kullanın.\nDavet kodunuz: ".$token."\n24 saat geçerlidir."))throw new HttpError(503,'Davet kaydedildi ancak e-posta gönderilemedi. Aynı adrese tekrar davet gönderebilirsiniz.');
            return [];
        }
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
}
