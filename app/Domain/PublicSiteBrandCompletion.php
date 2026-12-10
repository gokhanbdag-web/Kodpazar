<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class PublicSiteBrandCompletion
{
    private const ASSETS=[
        ['invoice','Nilvera','nilvera.png','f99874c79cc8f7b408e72876d07e7bf5ecc772084b95100071440157a0d637b0',null],
        ['invoice','NES e-Dönüşüm','nes.png','3918b7ab14a8e840499206fa80aac656f4a135760c7b0aa8438befed311db237',null],
        ['invoice','Trendyol e-Faturam','trendyol-efaturam.png','6002a42d202c73127aac41db9cb43b83d8abca9ae8cb9c4283c852c6414ea51d',null],
        ['marketplace','idefix','idefix-wordmark.png','b77bd91b8a0e2fb4353ef6be46fdb5c930454118807159458e11ed56aa4927f7','9a118c11f4c0f301ab9bf0ad02dd31c40472b562'],
        ['invoice','Turkcell e-Şirket','turkcell-esirket-wordmark.png','0fb42a92963e46efb3da91b6748f322fbc675dd9dc0fe0c0663f7909727223d6','f9671549d4a03e4fd86e019ed98bdf42c716577c'],
    ];

    public function __construct(private Database $db) {}

    public function apply(): void
    {
        $this->db->transaction(function(){
            foreach(self::ASSETS as [$category,$name,$file,$digest,$old]){
                $data=file_get_contents(KP_ROOT.'/db/seed-media/brands/'.$file,false,null,0,128*1024+1);
                if($data===false||strlen($data)>128*1024||hash('sha256',$data)!==$digest)throw new \RuntimeException('Default brand image integrity failure.');
                $info=@getimagesizefromstring($data);
                if(!$info||$info['mime']!=='image/png'||$info[0]<1||$info[1]<1||$info[0]*$info[1]>8000000)throw new \RuntimeException('Invalid default brand image.');
                if($old===null){
                    $this->db->execute("UPDATE public_site_brands SET image_mime='image/png',image_data=? WHERE category=? AND name=? AND revision=1 AND image_mime='' AND image_data IS NULL",[$data,$category,$name]);
                    continue;
                }
                $rows=$this->db->all("SELECT id,image_data FROM public_site_brands WHERE category=? AND name=? AND revision=1 AND image_mime='image/png' FOR UPDATE",[$category,$name]);
                foreach($rows as $row){
                    $prior=$row['image_data'];
                    if(!is_string($prior)||sha1('blob '.strlen($prior)."\0".$prior)!==$old)continue;
                    $this->db->execute("UPDATE public_site_brands SET image_data=? WHERE id=? AND revision=1",[$data,$row['id']]);
                }
            }
        });
    }
}
