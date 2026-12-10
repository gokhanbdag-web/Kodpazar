<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class PublicSiteBrandSeed
{
    private const ASSETS=[
        ['marketplace','Trendyol','trendyol.png','image/png'],
        ['marketplace','Hepsiburada','hepsiburada.png','image/png'],
        ['marketplace','N11','n11.png','image/png'],
        ['marketplace','Pazarama','pazarama.png','image/png'],
        ['marketplace','ÇiçekSepeti','ciceksepeti.png','image/png'],
        ['marketplace','idefix','idefix.png','image/png'],
        ['marketplace','Koçtaş','koctas.png','image/png'],
        ['marketplace','PTTAVM','pttavm.png','image/png'],
        ['invoice','İzibiz','izibiz.png','image/png'],
        ['invoice','QNB eSolutions','qnb-esolutions.png','image/png'],
        ['invoice','Uyumsoft','uyumsoft.png','image/png'],
        ['invoice','Sovos Foriba','sovos.png','image/png'],
        ['invoice','EDM Bilişim','edm-bilisim.webp','image/webp'],
        ['invoice','Turkcell e-Şirket','turkcell-esirket.png','image/png'],
        ['invoice','BirFatura','birfatura.jpg','image/jpeg'],
    ];

    public function __construct(private Database $db) {}

    public function apply(): void
    {
        $this->db->transaction(function(){
            foreach(self::ASSETS as [$category,$name,$file,$mime]){
                $data=file_get_contents(KP_ROOT.'/db/seed-media/brands/'.$file,false,null,0,128*1024+1);
                if($data===false||strlen($data)>128*1024)throw new \RuntimeException('Default brand image unavailable or oversized.');
                $info=@getimagesizefromstring($data);
                if(!$info||$info['mime']!==$mime||$info[0]<1||$info[1]<1||$info[0]*$info[1]>8000000)throw new \RuntimeException('Invalid default brand image.');
                // Preserve uploaded, deleted, hidden or otherwise edited records in both audiences.
                $this->db->execute("UPDATE public_site_brands SET image_mime=?,image_data=? WHERE category=? AND name=? AND revision=1 AND image_mime='' AND image_data IS NULL",[$mime,$data,$category,$name]);
            }
        });
    }
}
