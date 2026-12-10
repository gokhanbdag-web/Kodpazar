<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class PublicSiteMediaRefresh
{
    private const HISTORICAL_PREVIEWS=[
        'dashboard'=>'4d1f1b6d20fff48b23f6d1560195a9b9bc3b967373c9a19cf0dff1a4741669e5',
        'catalog'=>'9228d28ac8b0e3335b86b0d672b27df5643e2f3446123e627cd7d3f9eb12261f',
        'orders'=>'8e1069deb0efb425c4fa7eed3c1262e2c70af164a9e9aba6cf3ad6fca00df517',
    ];
    private const SHIPPING=[
        'Yurtiçi Kargo' => 'yurtici',
        'Aras Kargo' => 'aras',
        'DHL eCommerce' => 'dhlecommerce',
        'Sürat Kargo' => 'surat',
        'PTT Kargo' => 'ptt',
        'hepsiJET' => 'hepsijet',
        'Kolay Gelsin' => 'kolaygelsin',
        'Scotty' => 'scotty',
        'Horoz Lojistik' => 'horoz',
        'UPS Türkiye' => 'ups',
    ];

    public function __construct(private Database $db) {}

    private static function image(string $relative,string $mime,int $limit): string
    {
        $path=KP_ROOT.'/db/seed-media/'.$relative;
        $data=file_get_contents($path,false,null,0,$limit+1);
        if($data===false||strlen($data)>$limit)throw new \RuntimeException('Default media unavailable or oversized.');
        $info=@getimagesizefromstring($data);
        if(!$info||$info['mime']!==$mime||$info[0]<1||$info[1]<1||$info[0]*$info[1]>8000000)throw new \RuntimeException('Invalid default media.');
        return $data;
    }

    public function apply(): void
    {
        $this->db->transaction(function(){
            foreach(self::HISTORICAL_PREVIEWS as $key=>$digest){
                $image=self::image('preview-'.$key.'.jpg','image/jpeg',1024*1024);
                // Replace only exact historical fixture bytes, never an administrator's edit.
                $this->db->execute("UPDATE public_site_sections SET image_data=? WHERE section_key=? AND revision=1 AND image_mime='image/jpeg' AND SHA2(image_data,256)=?",[$image,'preview-'.$key,$digest]);
            }
            foreach(self::SHIPPING as $name=>$key){
                $image=self::image('brands/'.$key.'.png','image/png',128*1024);
                $this->db->execute("UPDATE public_site_brands SET image_mime='image/png',image_data=? WHERE category='shipping' AND name=? AND revision=1 AND image_mime='' AND image_data IS NULL",[$image,$name]);
            }
        });
    }
}
