<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

/** Deterministic exact-path candidates. No fuzzy matching, invented IDs or automatic approval. */
final class GlobalCatalogMatcher
{
    public function __construct(private Database $db){}

    private static function key(array $path): string
    {
        if(!$path||count($path)>30||array_values($path)!==$path)throw new \InvalidArgumentException('Geçersiz kategori yolu.');
        foreach($path as &$label){
            if(!is_string($label)||trim($label)===''||strlen($label)>1020||preg_match('/[\x00-\x1f\x7f]/',$label))throw new \InvalidArgumentException('Geçersiz kategori etiketi.');
            $label=trim($label);
        }
        unset($label);
        return json_encode($path,JSON_THROW_ON_ERROR);
    }

    public function index(): array
    {
        $rows=$this->db->all('SELECT id,name,parent_id,active,selectable FROM global_catalog_categories ORDER BY id');
        $map=array_column($rows,null,'id');$index=[];
        foreach($rows as $row){
            if(!$row['active']||!$row['selectable'])continue;
            $path=[];$seen=[];$cursor=$row;
            while($cursor){
                $id=(int)$cursor['id'];
                if(isset($seen[$id])||count($seen)>=30||!$cursor['active']){ $path=[];break; }
                $seen[$id]=true;array_unshift($path,$cursor['name']);
                $parent=$cursor['parent_id'];
                if($parent===null)break;
                if(!isset($map[$parent])){$path=[];break;}
                $cursor=$map[$parent];
            }
            if($path)$index[self::key($path)][]=(int)$row['id'];
        }
        return $index;
    }

    public function provider(string $provider,array $rows,string $provenance,bool $apply=false): array
    {
        if(count($rows)>50000||!$rows)throw new \InvalidArgumentException('1–50000 kategori kaydı gerekli.');
        $index=$this->index();$seen=[];$out=['matched'=>0,'ambiguous'=>0,'unmatched'=>0,'candidates'=>[]];
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['external_id']??null)||$row['external_id']===''||strlen($row['external_id'])>190||trim($row['external_id'])!==$row['external_id']||preg_match('/[\x00-\x1f\x7f]/',$row['external_id'])||!is_array($row['path']??null))throw new \InvalidArgumentException('Sağlayıcı kategori kimliği ve tam yol gerekli.');
            $external=$row['external_id'];
            if(isset($seen[$external]))throw new \InvalidArgumentException('Tekrarlanan sağlayıcı kimliği.');
            $seen[$external]=true;$ids=$index[self::key($row['path'])]??[];
            if(count($ids)!==1){$out[$ids?'ambiguous':'unmatched']++;continue;}
            $out['candidates'][]=['category_id'=>$ids[0],'external_id'=>$external];$out['matched']++;
        }
        if($apply)$this->db->transaction(function()use($out,$provider,$provenance){
            $service=new GlobalCatalogMappings($this->db);
            foreach($out['candidates'] as $candidate)$service->candidate($candidate['category_id'],$provider,$candidate['external_id'],$provenance);
        });
        return $out;
    }

    /** Match legacy category trees without overwriting any previous product or legacy identity. */
    public function legacy(int $tenant,bool $apply=false,int $after=0,int $limit=1000): array
    {
        if($after<0||$limit<1||$limit>1000)throw new \InvalidArgumentException('Geçersiz migrasyon sayfası.');
        return $this->db->transaction(function()use($tenant,$apply,$after,$limit){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]))throw new HttpError(404,'Firma bulunamadı.');
            $index=$this->index();
            $legacy=$this->db->all('SELECT c.id,c.name,p.parent_id FROM categories c LEFT JOIN category_parents p ON p.tenant_id=c.tenant_id AND p.category_id=c.id WHERE c.tenant_id=?',[$tenant]);
            $map=array_column($legacy,null,'id');
            $products=$this->db->all('SELECT p.id,p.category_id FROM products p LEFT JOIN global_catalog_product_categories g ON g.tenant_id=p.tenant_id AND g.product_id=p.id WHERE p.tenant_id=? AND g.product_id IS NULL AND p.id>? ORDER BY p.id LIMIT '.($limit+1),[$tenant,$after]);
            $next=count($products)>$limit?(int)$products[$limit-1]['id']:null;
            $products=array_slice($products,0,$limit);
            $out=['matched'=>0,'ambiguous'=>0,'unmatched'=>0,'candidates'=>[],'next_after'=>$next];
            foreach($products as $p){
                $path=[];$seen=[];$cursor=$map[$p['category_id']]??null;
                while($cursor){
                    $id=(int)$cursor['id'];
                    if(isset($seen[$id])||count($seen)>=30){$path=[];break;}
                    $seen[$id]=true;array_unshift($path,$cursor['name']);
                    $parent=$cursor['parent_id'];
                    if($parent===null)break;
                    if(!isset($map[$parent])){$path=[];break;}
                    $cursor=$map[$parent];
                }
                $ids=$path?($index[self::key($path)]??[]):[];
                if(count($ids)!==1){$out[$ids?'ambiguous':'unmatched']++;continue;}
                $out['matched']++;$out['candidates'][]=['product_id'=>(int)$p['id'],'category_id'=>$ids[0]];
            }
            if($apply){
                $service=new GlobalProductCatalog($this->db);
                foreach($out['candidates'] as $candidate)$service->assign($tenant,$candidate['product_id'],$candidate['category_id']);
            }
            return $out;
        });
    }
}
