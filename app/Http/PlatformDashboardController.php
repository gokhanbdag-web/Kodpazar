<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Mode,Auth,HttpError,Audit};
use KodPazar\Domain\{PlatformDashboardPreferences,DashboardPreferences,SaasMetrics};

final class PlatformDashboardController
{
    public static function handle(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        if(!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
        Auth::requireRole($user,['platform_admin']);
        $layout=new PlatformDashboardPreferences($db);$id=(int)$user['id'];
        $paid=Mode::packages($config);
        if($post){
            $action=$_POST['action']??'';
            if($action==='dashboard-reset')$layout->save($id,[],[],[]);
            elseif($action==='dashboard-layout'){
                foreach(['order','hidden','widths'] as $key)if(isset($_POST[$key])&&!is_array($_POST[$key]))throw new HttpError(422,'Geçersiz dashboard düzeni.');
                $layout->save($id,$_POST['order']??[],$_POST['hidden']??[],$_POST['widths']??[]);
            }else throw new HttpError(405,'Geçersiz yöntem.');
            Audit::record($db,$user,'platform.dashboard_layout');View::redirect('platform');
        }
        $preferences=$layout->read($id);
        $items=(new DashboardPreferences($db))->arrange(PlatformDashboardPreferences::items($paid),$preferences);
        $data=['title'=>'Platform genel bakış','items'=>$items,'preferences'=>$preferences,'paid'=>$paid,
            'installedModules'=>$db->one('SELECT COUNT(*) n FROM modules WHERE installed=1')['n']];
        if($paid){
            $metrics=new SaasMetrics($db,$config);
            $data+=['overview'=>$metrics->overview(),'collections'=>$metrics->collections(),'firms'=>$metrics->firms(ApiInput::integer($_GET['after']??0,'after',0))];
        }else $data['overview']=$db->one('SELECT COUNT(*) firms,COALESCE(SUM(active=1),0) active_firms FROM tenants');
        View::render('platform_dashboard',$data,$menu,$user);
    }
}
