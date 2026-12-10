<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Config,Database,HttpError};

final class ProductImages
{
    public function __construct(private Database $db) {}

    private function path(string $key): string
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \RuntimeException('Geçersiz görsel kaydı.');
        $dir=Config::directory().'/product-images';
        if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Görsel dizini oluşturulamadı.');
        return $dir.'/'.$key;
    }

    public function add(int $tenant,int $product,?int $variant,string $source): int
    {
        if(!is_file($source)||($size=filesize($source))===false||$size<1||$size>5*1024*1024)throw new \InvalidArgumentException('Görsel en fazla 5 MB olabilir.');
        $info=@getimagesize($source);
        if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>25000000)throw new \InvalidArgumentException('JPEG, PNG veya WebP görseli gerekli.');
        $key=bin2hex(random_bytes(32));$path=$this->path($key);
        if(!copy($source,$path))throw new \RuntimeException('Görsel kaydedilemedi.');
        chmod($path,0600);
        try{
            return $this->db->transaction(function()use($tenant,$product,$variant,$key,$info,$size){
                if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
                if($variant&&!$this->db->one('SELECT id FROM variants WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$variant]))throw new HttpError(404,'Varyasyon bulunamadı.');
                $position=(int)$this->db->one('SELECT COALESCE(MAX(position),0) n FROM product_images WHERE tenant_id=? AND product_id=?',[$tenant,$product])['n']+1;
                if((int)$this->db->one('SELECT COUNT(*) n FROM product_images WHERE tenant_id=? AND product_id=?',[$tenant,$product])['n']>=50)throw new HttpError(422,'Ürün başına en fazla 50 görsel yüklenebilir.');
                $this->db->execute('INSERT INTO product_images(tenant_id,product_id,variant_id,storage_key,mime,bytes,position) VALUES(?,?,?,?,?,?,?)',[$tenant,$product,$variant,$key,$info['mime'],$size,$position]);
                return $this->db->id();
            });
        }catch(\Throwable $e){unlink($path);throw $e;}
    }

    public function reorder(int $tenant,int $product,array $ids): void
    {
        $ids=array_map('intval',$ids);
        $this->db->transaction(function()use($tenant,$product,$ids){
            if(!$this->db->one('SELECT id FROM products WHERE tenant_id=? AND id=? FOR UPDATE',[$tenant,$product]))throw new HttpError(404,'Ürün bulunamadı.');
            $current=array_map('intval',array_column($this->rows($tenant,$product),'id'));
            if(count($ids)!==count($current)||count(array_unique($ids))!==count($ids)||array_diff($ids,$current))throw new HttpError(409,'Görsel listesi değişti; sayfayı yenileyin.');
            foreach($ids as $index=>$id)$this->db->execute('UPDATE product_images SET position=? WHERE tenant_id=? AND product_id=? AND id=?',[$index+1,$tenant,$product,$id]);
        });
    }

    public function rows(int $tenant,int $product): array
    {
        return $this->db->all('SELECT id,variant_id,mime,bytes,position FROM product_images WHERE tenant_id=? AND product_id=? ORDER BY position,id',[$tenant,$product]);
    }

    public function remove(int $tenant,int $product,int $image): void
    {
        $row=$this->db->transaction(function()use($tenant,$product,$image){
            $row=$this->db->one('SELECT storage_key FROM product_images WHERE tenant_id=? AND product_id=? AND id=? FOR UPDATE',[$tenant,$product,$image]);
            if(!$row)throw new HttpError(404,'Görsel bulunamadı.');
            $this->db->execute('DELETE FROM product_images WHERE tenant_id=? AND product_id=? AND id=?',[$tenant,$product,$image]);
            return $row;
        });
        $path=$this->path($row['storage_key']);
        if(is_file($path))unlink($path);
    }

    public function position(int $tenant,int $product,int $image,int $position): void
    {
        if($position<0||$position>10000)throw new \InvalidArgumentException('Geçersiz sıralama.');
        $this->db->execute('UPDATE product_images SET position=? WHERE tenant_id=? AND product_id=? AND id=?',[$position,$tenant,$product,$image]);
    }

    public function send(int $tenant,int $image): void
    {
        $row=$this->db->one('SELECT storage_key,mime,bytes FROM product_images WHERE tenant_id=? AND id=?',[$tenant,$image]);
        if(!$row||!is_file($path=$this->path($row['storage_key'])))throw new HttpError(404,'Görsel bulunamadı.');
        header('Content-Type: '.$row['mime']);
        header('Content-Length: '.filesize($path));
        header('Content-Disposition: inline');
        readfile($path);
    }

    public function forAdapter(int $tenant,int $product): array
    {
        $rows=$this->db->all('SELECT id,variant_id,storage_key,mime,bytes,position FROM product_images WHERE tenant_id=? AND product_id=? ORDER BY position,id',[$tenant,$product]);
        foreach($rows as &$row){
            $row['local_path']=$this->path($row['storage_key']);
            unset($row['storage_key']);
            if(!is_file($row['local_path']))throw new \RuntimeException('Product image missing');
        }
        unset($row);
        return $rows;
    }
}
