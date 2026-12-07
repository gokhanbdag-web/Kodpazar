<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
abstract class TenantContext
{
    protected Database $db;protected array $config,$user,$menu;protected Registry $registry;protected int $tenant;
    public function __construct(Database $db,array $config,array $user,array $menu,Registry $registry){$this->db=$db;$this->config=$config;$this->user=$user;$this->menu=$menu;$this->registry=$registry;$this->tenant=Auth::tenant($user);}
    protected function rows(string $table): array {if($table==='categories')return (new \KodPazar\Domain\Categories($this->db))->rows($this->tenant);return $this->db->all('SELECT * FROM '.$table.' WHERE tenant_id=? ORDER BY id DESC',[$this->tenant]);}
    protected function render(string $view,array $data): void {View::render($view,$data,$this->menu,$this->user);}
    protected function visibleListings(int $product): array {
        $ids=array_column($this->registry->connections($this->tenant,'marketplace'),'id');
        if(!$ids)return [];
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        return $this->db->all("SELECT l.*,c.name FROM listings l JOIN connections c ON c.tenant_id=l.tenant_id AND c.id=l.connection_id WHERE l.tenant_id=? AND l.product_id=? AND c.id IN ($placeholders)",[$this->tenant,$product,...$ids]);
    }
    protected function variants(): array {return $this->db->all('SELECT id,sku name FROM variants WHERE tenant_id=? ORDER BY sku',[$this->tenant]);}
    protected function publishTargets(): array {return array_values(array_filter($this->registry->connections($this->tenant,'marketplace'),fn($c)=>in_array('publish_product',$c['capabilities'],true)));}
}
