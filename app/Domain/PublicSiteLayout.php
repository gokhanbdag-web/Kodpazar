<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class PublicSiteLayout
{
    public const TYPES=['hero'=>'Karşılama','text'=>'Metin','image'=>'Görsel','card'=>'Kart','button'=>'Düğme','faq'=>'Soru ve yanıt','plans'=>'Güncel paketler','integrations'=>'Entegrasyonlar'];
    public function __construct(private Database $db,private PublicSite $site) {}

    public function validate(string $json): array
    {
        if(strlen($json)>180000)throw new HttpError(422,'Sayfa düzeni çok büyük.');
        try{$rows=json_decode($json,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new HttpError(422,'Geçersiz sayfa düzeni.');}
        if(!is_array($rows)||array_keys($rows)!==range(0,count($rows)-1)&&$rows!==[]||count($rows)>20)throw new HttpError(422,'En fazla 20 satır kullanılabilir.');
        $clean=[];$total=0;
        foreach($rows as $row){
            if(!is_array($row)||!isset($row['columns'])||!is_array($row['columns'])||count($row['columns'])<1||count($row['columns'])>4)throw new HttpError(422,'Her satır 1–4 sütun içermelidir.');
            $columns=[];
            foreach(array_values($row['columns']) as $column){
                if(!is_array($column)||!isset($column['blocks'])||!is_array($column['blocks'])||count($column['blocks'])>12)throw new HttpError(422,'Bir sütunda en fazla 12 bileşen kullanılabilir.');
                $blocks=[];
                foreach(array_values($column['blocks']) as $block){
                    if(!is_array($block)||++$total>120)throw new HttpError(422,'En fazla 120 bileşen kullanılabilir.');
                    $type=PublicSiteInput::text($block,'type',20);
                    if(!isset(self::TYPES[$type])||($type==='plans'&&$this->site->audience()!=='paid'))throw new HttpError(422,'Bu site modeli için geçersiz bileşen.');
                    $item=['type'=>$type,'title'=>PublicSiteInput::text($block,'title',180,false),'body'=>DescriptionMarkup::sanitize(PublicSiteInput::text($block,'body',12000,false)),'label'=>PublicSiteInput::text($block,'label',80,false),'alt'=>PublicSiteInput::text($block,'alt',180,false),'url'=>'','new_tab'=>PublicSiteInput::flag($block+['new_tab'=>'0'],'new_tab'),'image_id'=>PublicSiteInput::integer($block+['image_id'=>0],'image_id'),'category'=>PublicSiteInput::text($block+['category'=>'marketplace'],'category',20)];
                    if(!isset(PublicSiteMarketing::TYPES[$item['category']]))throw new HttpError(422,'Geçersiz entegrasyon kategorisi.');
                    $url=PublicSiteInput::text($block,'url',1000,false);
                    if($url!=='')$item['url']=$this->site->safeUrl($url);
                    if($type==='button'&&($item['url']===''||$item['label']===''))throw new HttpError(422,'Düğme etiketi ve bağlantısı gerekli.');
                    if(in_array($type,['hero','card','faq'],true)&&$item['title']==='')throw new HttpError(422,'Bileşen başlığı gerekli.');
                    if($type==='image'&&(!$item['image_id']||$item['alt']===''))throw new HttpError(422,'Görsel ve açıklayıcı alternatif metin gerekli.');
                    if($item['image_id']&&!$this->db->one('SELECT id FROM public_site_media WHERE audience=? AND id=?',[$this->site->audience(),$item['image_id']]))throw new HttpError(422,'Görsel bu siteye ait değil.');
                    $blocks[]=$item;
                }
                $columns[]=['blocks'=>$blocks];
            }
            $clean[]=['columns'=>$columns];
        }
        return $clean;
    }

    public static function mediaIds(array $rows): array
    {
        $ids=[];
        foreach($rows as $row)foreach($row['columns'] as $column)foreach($column['blocks'] as $block)if(!empty($block['image_id']))$ids[(int)$block['image_id']]=true;
        return array_keys($ids);
    }

    public function publish(int $pageId,array $rows): void
    {
        $this->db->execute('INSERT INTO public_site_page_design(page_id,layout) VALUES(?,?) ON DUPLICATE KEY UPDATE layout=VALUES(layout)',[$pageId,json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $this->db->execute('DELETE FROM public_site_media_uses WHERE page_id=?',[$pageId]);
        foreach(self::mediaIds($rows) as $id)$this->db->execute('INSERT INTO public_site_media_uses(page_id,media_id) VALUES(?,?)',[$pageId,$id]);
    }
}
