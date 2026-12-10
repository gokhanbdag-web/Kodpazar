<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class PublicSiteMarketingEditor
{
    public function __construct(private Database $db,private PublicSite $site) {}

    private static function text(array $input,string $key,int $max,bool $required=true): string
    {
        $value=$input[$key]??'';
        if(!is_string($value))throw new HttpError(422,'Geçersiz alan: '.$key);
        $value=trim($value);
        if(($required&&$value==='')||strlen($value)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz alan: '.$key);
        return $value;
    }

    private static function flag(array $input,string $key): int
    {
        if(!in_array($input[$key]??null,['0','1'],true))throw new HttpError(422,'Geçersiz durum.');
        return (int)$input[$key];
    }

    private static function image(array $input,array $uploads,int $limit): ?array
    {
        $remove=self::flag($input,'remove_image');
        $file=$uploads['marketing_image']??null;
        if($file===null||(is_array($file)&&($file['error']??null)===UPLOAD_ERR_NO_FILE))return $remove?['',null]:null;
        if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||$remove)throw new HttpError(422,'Geçersiz görsel yüklemesi.');
        $bytes=file_get_contents($file['tmp_name'],false,null,0,$limit+1);
        if($bytes===false||strlen($bytes)>$limit)throw new HttpError(422,'Görsel boyutu sınırı aşıldı.');
        $info=@getimagesizefromstring($bytes);
        if(!$info||!in_array($info['mime'],['image/png','image/jpeg','image/webp'],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>8000000)throw new HttpError(422,'JPEG, PNG veya WebP görseli gerekli.');
        return [$info['mime'],$bytes];
    }

    /** Called inside the existing site editor transaction, after administrator and audience locks. */
    public function save(array $input,array $uploads,string $action): void
    {
        $audience=$this->site->audience();
        $revision=OrderCreation::integer($input['revision']??null,0,PHP_INT_MAX);
        if($action==='section-save'){
            $key=self::text($input,'section_key',32);
            $row=$this->db->one('SELECT revision FROM public_site_sections WHERE audience=? AND section_key=? FOR UPDATE',[$audience,$key]);
            if(!$row)throw new HttpError(404,'Tanıtım bölümü bulunamadı.');
            if((int)$row['revision']!==$revision)throw new HttpError(409,'Tanıtım bölümü değişti.');
            $image=self::image($input,$uploads,1024*1024);
            $values=[self::text($input,'title',180),DescriptionMarkup::sanitize(self::text($input,'body',12000,false)),OrderCreation::integer($input['position']??null,0,999),self::flag($input,'visible')];
            $this->db->execute('UPDATE public_site_sections SET title=?,body=?,position=?,visible=?,revision=revision+1'.($image!==null?',image_mime=?,image_data=?':'').' WHERE audience=? AND section_key=?',[...$values,...($image??[]),$audience,$key]);
            return;
        }
        $id=OrderCreation::integer($input['id']??null,0,PHP_INT_MAX);
        $row=$id?$this->db->one('SELECT id,revision,module_id,category FROM public_site_brands WHERE audience=? AND id=? FOR UPDATE',[$audience,$id]):null;
        if($id&&!$row)throw new HttpError(404,'Marka bulunamadı.');
        if((int)($row['revision']??0)!==$revision)throw new HttpError(409,'Marka kaydı değişti.');
        if($action==='brand-delete'){
            if(!$row)throw new HttpError(404,'Marka bulunamadı.');
            $this->db->execute('DELETE FROM public_site_brands WHERE audience=? AND id=?',[$audience,$id]);return;
        }
        $type=self::text($input,'category',20);
        $name=self::text($input,'name',100);
        $module=self::text($input,'module_id',80,false);
        if(!isset(PublicSiteMarketing::TYPES[$type]))throw new HttpError(422,'Geçersiz entegrasyon türü.');
        if($module!==''&&!($row&&$row['module_id']===$module&&$row['category']===$type)&&!$this->db->one('SELECT id FROM modules WHERE id=? AND type=? AND installed=1',[$module,$type]))throw new HttpError(422,'Kurulu modül ve tür eşleşmiyor.');
        if($this->db->one('SELECT id FROM public_site_brands WHERE audience=? AND category=? AND name=? AND id<>?',[$audience,$type,$name,$id]))throw new HttpError(409,'Marka zaten kayıtlı.');
        if(!$row&&(int)$this->db->one('SELECT COUNT(*) n FROM public_site_brands WHERE audience=?',[$audience])['n']>=60)throw new HttpError(422,'En fazla 60 marka.');
        $image=self::image($input,$uploads,128*1024);
        $values=[$type,$name,$module,OrderCreation::integer($input['position']??null,0,999),self::flag($input,'visible')];
        if($row)$this->db->execute('UPDATE public_site_brands SET category=?,name=?,module_id=?,position=?,visible=?,revision=revision+1'.($image!==null?',image_mime=?,image_data=?':'').' WHERE audience=? AND id=?',[...$values,...($image??[]),$audience,$id]);
        else $this->db->execute('INSERT INTO public_site_brands(audience,category,name,module_id,position,visible,image_mime,image_data) VALUES(?,?,?,?,?,?,?,?)',[$audience,...$values,...($image??['',null])]);
    }
}
