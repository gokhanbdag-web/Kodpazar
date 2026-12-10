<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class PublicSitePreviewSeed
{
    public function __construct(private Database $db) {}

    public function apply(): void
    {
        $this->db->transaction(function(){
            foreach(['dashboard','catalog','orders'] as $key){
                $path=KP_ROOT.'/db/seed-media/preview-'.$key.'.jpg';
                $size=filesize($path);
                if($size===false||$size<1||$size>1024*1024)throw new \RuntimeException('Preview image size invalid.');
                $image=file_get_contents($path);
                if($image===false)throw new \RuntimeException('Preview image unavailable.');
                $info=@getimagesizefromstring($image);
                if(!$info||$info['mime']!=='image/jpeg'||$info[0]*$info[1]>8000000)throw new \RuntimeException('Preview image format invalid.');
                // Do not overwrite uploaded, removed, hidden or otherwise edited sections.
                $this->db->execute("UPDATE public_site_sections SET image_mime='image/jpeg',image_data=? WHERE section_key=? AND revision=1 AND image_mime='' AND image_data IS NULL",[$image,'preview-'.$key]);
            }
        });
    }
}
