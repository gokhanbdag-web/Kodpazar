<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Platform-owned migration boundary. Never controlled by a tenant. */
final class GlobalCatalogPolicy
{
    public function __construct(private Database $db){}

    public function locked(): bool
    {
        $row=$this->db->one('SELECT legacy_locked FROM global_catalog_policy WHERE id=1');
        if(!$row)throw new \RuntimeException('Central catalog policy missing.');
        return (bool)$row['legacy_locked'];
    }

    public function denyLegacyWrite(): void
    {
        if($this->locked())throw new HttpError(403,'Kategori ve nitelik tanımları yalnız merkezi katalogdan yönetilir.');
    }

    public function assertCreate(?int $category,$legacy): void
    {
        if(!$this->locked())return;
        if($category===null)throw new HttpError(422,'Merkezi son kategori seçimi zorunludur.');
        if((int)$legacy!==0)throw new HttpError(422,'Yeni üründe eski firma kategorisi kullanılamaz.');
    }

    public function assertCategoryChange($before,$after): void
    {
        if($this->locked()&&(int)$before!==(int)$after)throw new HttpError(403,'Eski kategori bağlantısı değiştirilemez. Merkezi kategoriyi seçin.');
    }

    public function assertVariantWrite(array $input,array $labels,?array $previous=null): void
    {
        if(!$this->locked())return;
        if(array_key_exists('attribute_values',$input)&&$input['attribute_values']!==[])throw new HttpError(403,'Eski firma nitelikleri değiştirilemez.');
        if($previous===null&&$labels)throw new HttpError(403,'Yeni varyasyon yalnız merkezi nitelik seçebilir.');
        if($previous!==null&&array_key_exists('attributes',$input)&&$labels!==$previous)throw new HttpError(403,'Eski varyasyon nitelikleri değiştirilemez.');
        if($previous===null&&empty($input['global_variant_values']))throw new HttpError(422,'Yeni varyasyon için merkezi nitelik değerleri gerekli.');
    }

    public function mapping(string $kind): void
    {
        if(in_array($kind,['category','brand','attribute','attribute_value'],true))$this->denyLegacyWrite();
    }
}
