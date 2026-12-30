<?php
declare(strict_types=1);
namespace KodPazar\Modules;
final class Manifest {
    public static function validate(array $data): array {
        foreach (['id','name','type','version','core_min','php_min','entrypoint'] as $k) if(!isset($data[$k])||!is_string($data[$k])) throw new \InvalidArgumentException('Eksik modül alanı: '.$k);
        if(!preg_match('/^[a-z][a-z0-9-]{1,79}$/D',$data['id'])||strlen($data['version'])>30||!preg_match('/^\d+\.\d+\.\d+$/D',$data['version'])||strlen($data['name'])>180) throw new \InvalidArgumentException('Geçersiz modül kimliği veya sürümü.');
        if(!in_array($data['type'],['marketplace','invoice','shipping'],true)||$data['entrypoint']!=='adapter.php') throw new \InvalidArgumentException('Geçersiz modül türü veya giriş dosyası.');
        // version_compare treats empty or nonnumeric labels as older releases.
        foreach(['core_min','php_min'] as $field){
            if(!preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,6}){0,2}$/D',$data[$field]))throw new \InvalidArgumentException('Geçersiz asgari sürüm: '.$field);
        }
        if(version_compare(\KodPazar\Core\CoreVersion::current(),$data['core_min'],'<')||version_compare(PHP_VERSION,$data['php_min'],'<')) throw new \InvalidArgumentException('Modül sistemle uyumlu değil.');
        $data['dependencies']=Dependencies::validate($data['id'],$data['dependencies']??[]);
        $data['capabilities']=$data['capabilities']??[]; $data['fields']=$data['fields']??[];
        if(!is_array($data['capabilities'])||!is_array($data['fields'])) throw new \InvalidArgumentException('Geçersiz modül şeması.');
        foreach($data['capabilities'] as $cap) if(!is_string($cap)||!preg_match('/^[a-z][a-z0-9_]{1,59}$/D',$cap)) throw new \InvalidArgumentException('Geçersiz modül yeteneği.');
        if(in_array('shipping_quote',$data['capabilities'],true)&&$data['type']!=='shipping')throw new \InvalidArgumentException('Kargo fiyat sorgusu yalnız kargo modüllerinde kullanılabilir.');
        if(isset($data['auto_pagination'])){
            if(!is_array($data['auto_pagination']))throw new \InvalidArgumentException('Geçersiz sayfalama sözleşmesi.');
            foreach($data['auto_pagination'] as $operation){
                if(!is_string($operation)||!in_array($operation,ImportPagination::OPERATIONS,true)||!in_array($operation,$data['capabilities'],true)||
                    $data['type']!==($operation==='import_documents'?'invoice':'marketplace'))throw new \InvalidArgumentException('Geçersiz sayfalama yeteneği.');
            }
            $data['auto_pagination']=array_values(array_unique($data['auto_pagination']));
        }
        foreach($data['fields'] as $key=>$field) if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{1,39}$/D',$key)||!is_array($field)||!is_string($field['label']??null)) throw new \InvalidArgumentException('Geçersiz bağlantı alanı.');
        $data['events']=$data['events']??[];
        if(!is_array($data['events'])||array_diff($data['events'],\KodPazar\Domain\Events::TYPES)||($data['events']&&!in_array('domain_event',$data['capabilities'],true)))throw new \InvalidArgumentException('Geçersiz olay aboneliği.');
        $data['events']=array_values(array_unique($data['events']));
        $data['state_version']=$data['state_version']??0;
        if(!is_int($data['state_version'])||$data['state_version']<0||$data['state_version']>1000000)throw new \InvalidArgumentException('Geçersiz modül veri sürümü.');
        foreach(['public_product_images','webhook_order_refresh','provider_context','category_schemas','central_catalog'] as $flag){
            if(isset($data[$flag])&&!is_bool($data[$flag]))throw new \InvalidArgumentException('Geçersiz modül sözleşmesi seçeneği.');
        }
        if(($data['public_product_images']??false)&&($data['type']!=='marketplace'||!in_array('publish_product',$data['capabilities'],true)))throw new \InvalidArgumentException('Görsel yayınlama yeteneği gerekli.');
        if(($data['webhook_order_refresh']??false)&&($data['type']!=='marketplace'||array_diff(['webhook_event','import_orders'],$data['capabilities'])))throw new \InvalidArgumentException('Webhook sipariş aktarım yeteneği gerekli.');
        if(($data['category_schemas']??false)&&($data['type']!=='marketplace'||array_diff(['discover_categories','publish_product'],$data['capabilities'])))throw new \InvalidArgumentException('Category discovery and publication capabilities required.');
        if(($data['central_catalog']??false)&&($data['type']!=='marketplace'||!in_array('publish_product',$data['capabilities'],true)))throw new \InvalidArgumentException('Central catalog publication capability required.');
        foreach(['product_fields','variant_fields'] as $fieldType){
            if(!isset($data[$fieldType]))continue;
            if(!is_array($data[$fieldType])||$data['type']!=='marketplace'||!in_array('publish_product',$data['capabilities'],true))throw new \InvalidArgumentException('Invalid provider product field declaration.');
            \KodPazar\Domain\ProviderProductFields::validate($data[$fieldType]);
        }
        $data['reports']=MetricRegistry::validate($data['reports']??[]);
        $data['actions']=Actions::validate($data['actions']??[],$data['capabilities']);
        $data['pages']=Pages::validate($data['pages']??[],$data['actions'],$data['reports']);
        return $data;
    }
    public static function safePath(string $path): bool {
        return $path!=='' && !str_contains($path,'\\') && !str_contains($path,':') && !str_starts_with($path,'/') && !preg_match('/[\x00-\x1f]/',$path) && !in_array('..',explode('/',$path),true) && !in_array('.',explode('/',$path),true);
    }
}
