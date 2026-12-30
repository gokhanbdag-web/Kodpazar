<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class PublicSiteMedia
{
    public function __construct(private Database $db,private PublicSite $site) {}

    public function rows(): array
    {
        return $this->db->all('SELECT id,name,image_mime,revision FROM public_site_media WHERE audience=? ORDER BY id DESC',[$this->site->audience()]);
    }

    public function save(array $input,array $uploads,string $action): void
    {
        $audience=$this->site->audience();
        if($action==='media-upload'){
            if(count($this->rows())>=100)throw new HttpError(422,'En fazla 100 içerik görseli saklanabilir.');
            $file=$uploads['site_image']??null;
            if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new HttpError(422,'Geçersiz görsel yüklemesi.');
            $bytes=file_get_contents($file['tmp_name'],false,null,0,1048577);
            $info=is_string($bytes)?@getimagesizefromstring($bytes):false;
            if(!$info||strlen($bytes)>1048576||!in_array($info['mime'],['image/png','image/jpeg','image/webp'],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>8000000)throw new HttpError(422,'En fazla 1 MB JPEG, PNG veya WebP görseli gerekli.');
            $this->db->execute('INSERT INTO public_site_media(audience,name,image_mime,image_data) VALUES(?,?,?,?)',[$audience,PublicSiteInput::text($input,'name',120),$info['mime'],$bytes]);return;
        }
        $id=PublicSiteInput::integer($input,'id',1);
        $row=$this->db->one('SELECT id,revision FROM public_site_media WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]);
        if(!$row)throw new HttpError(404,'Görsel bulunamadı.');
        if((int)$row['revision']!==PublicSiteInput::integer($input,'revision',1))throw new HttpError(409,'Görsel değişti.');
        if($action==='media-save'){$this->db->execute('UPDATE public_site_media SET name=?,revision=revision+1 WHERE id=?',[PublicSiteInput::text($input,'name',120),$id]);return;}
        if($this->db->one('SELECT page_id FROM public_site_media_uses WHERE media_id=? LIMIT 1',[$id])||$this->db->one('SELECT audience FROM public_site_navigation WHERE logo_media_id=?',[$id]))throw new HttpError(409,'Görsel bir sayfada veya site logosunda kullanılıyor.');
        foreach($this->db->all('SELECT d.payload FROM public_site_page_drafts d JOIN public_site_pages p ON p.id=d.page_id WHERE p.audience=? UNION ALL SELECT h.payload FROM public_site_page_history h JOIN public_site_pages p ON p.id=h.page_id WHERE p.audience=?',[$audience,$audience]) as $draft){
            $data=json_decode($draft['payload'],true,32,JSON_THROW_ON_ERROR);
            if(in_array($id,PublicSiteLayout::mediaIds($data['layout']??[]),true))throw new HttpError(409,'Görsel bir sayfa taslağında veya geri alınabilir sürümde kullanılıyor.');
        }
        $this->db->execute('DELETE FROM public_site_media WHERE id=?',[$id]);
    }

    public function send(int $id,bool $preview=false): void
    {
        $sql='SELECT m.image_mime,m.image_data FROM public_site_media m WHERE m.audience=? AND m.id=?';
        if(!$preview)$sql.=' AND (EXISTS(SELECT 1 FROM public_site_media_uses u JOIN public_site_pages p ON p.id=u.page_id WHERE u.media_id=m.id AND p.audience=m.audience AND p.published=1) OR EXISTS(SELECT 1 FROM public_site_navigation n WHERE n.audience=m.audience AND n.logo_media_id=m.id))';
        $row=$this->db->one($sql,[$this->site->audience(),$id]);
        if(!$row)throw new HttpError(404,'Görsel bulunamadı.');
        header('Content-Type: '.$row['image_mime']);header('Content-Disposition: inline');header('Content-Length: '.strlen($row['image_data']));echo $row['image_data'];
    }
}
