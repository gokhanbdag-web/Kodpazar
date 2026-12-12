<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

/** Direct dependency counts only; no tenant data is included in operator output. */
final class GlobalCatalogUpgradeImpact
{
    public function __construct(private Database $db){}

    public function category(int $id): array
    {
        return [
            'products'=>$this->count('SELECT COUNT(*) n FROM global_catalog_product_categories WHERE category_id=?',[$id]),
            'children'=>$this->count('SELECT COUNT(*) n FROM global_catalog_categories WHERE parent_id=?',[$id]),
            'mappings'=>$this->count('SELECT COUNT(*) n FROM global_catalog_provider_categories WHERE category_id=?',[$id]),
        ];
    }

    public function attribute(int $id): array
    {
        return [
            'product_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_product_values WHERE attribute_id=?',[$id]),
            'variant_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_variant_values WHERE attribute_id=?',[$id]),
            'rules'=>$this->count('SELECT COUNT(*) n FROM global_catalog_category_attributes WHERE attribute_id=?',[$id]),
            'mappings'=>$this->count('SELECT COUNT(*) n FROM global_catalog_provider_attributes WHERE attribute_id=?',[$id]),
        ];
    }

    public function value(int $attribute,int $id): array
    {
        return [
            'product_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_product_values WHERE attribute_id=? AND value_id=?',[$attribute,$id]),
            'variant_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_variant_values WHERE attribute_id=? AND value_id=?',[$attribute,$id]),
            'mappings'=>$this->count('SELECT COUNT(*) n FROM global_catalog_provider_values WHERE attribute_id=? AND value_id=?',[$attribute,$id]),
        ];
    }

    public function rule(int $category,int $attribute): array
    {
        return [
            'product_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_product_values WHERE category_id=? AND attribute_id=?',[$category,$attribute]),
            'variant_values'=>$this->count('SELECT COUNT(*) n FROM global_catalog_variant_values WHERE category_id=? AND attribute_id=?',[$category,$attribute]),
            'mappings'=>$this->count('SELECT COUNT(*) n FROM global_catalog_provider_attributes WHERE category_id=? AND attribute_id=?',[$category,$attribute]),
        ];
    }

    public function unresolvedLegacyProducts(): int
    {
        return $this->count('SELECT COUNT(*) n FROM products p LEFT JOIN global_catalog_product_categories c ON c.tenant_id=p.tenant_id AND c.product_id=p.id WHERE p.category_id IS NOT NULL AND c.product_id IS NULL',[]);
    }

    private function count(string $sql,array $args): int
    {
        return (int)$this->db->one($sql,$args)['n'];
    }
}
