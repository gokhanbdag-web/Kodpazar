<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\{Auth,Database,HttpError,Mode,Audit};
use KodPazar\Domain\{SaasFinanceRange,SaasFinanceReport,SaasFinanceExport};

final class SaasFinanceController
{
    public static function handle(Database $db,array $config,array $user,array $menu,bool $post): void
    {
        if(!Mode::packages($config))throw new HttpError(404,'Sayfa bulunamadı.');
        Auth::requireRole($user,['platform_admin']);
        if($post)throw new HttpError(405,'Finans raporu salt okunurdur.');
        $range=SaasFinanceRange::read($db,$_GET);
        $format=$_GET['export']??'';
        if(!in_array($format,['','csv','xlsx','pdf'],true))throw new HttpError(422,'Geçersiz dışa aktarma biçimi.');
        $data=(new SaasFinanceReport($db))->read($range,$format!=='');
        if($format!==''){
            Audit::record($db,$user,'platform.saas_finance_export',$format);
            if($format==='pdf'){\KodPazar\Domain\ReportPdf::download('KodPazar - SaaS finans raporu','kodpazar-saas-finans',SaasFinanceExport::rows($range,$data));return;}
            SaasFinanceExport::download($format,$range,$data);return;
        }
        View::render('saas_finance',['title'=>'SaaS finans ve gelir analizleri','range'=>$range,'report'=>$data],$menu,$user);
    }
}
