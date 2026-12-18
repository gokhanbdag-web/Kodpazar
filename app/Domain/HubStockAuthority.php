<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Database,HttpError};

/** H05 staging only: one external source per tenant/pool. Never alters Core inventory, allocations or a remote listing. */
final class HubStockAuthority
{
    public function __construct(private Database $db,private HubCapabilities $hub){}

    private static function pool(string $pool): void
    {
        if(!preg_match('/\A[a-z0-9][a-z0-9._:-]{0,189}\z/D',$pool))throw new HttpError(422,'Stok havuzu geçersiz.');
    }

    private static function capacity(array $metadata): void
    {
        if($metadata['type']!=='marketplace'||!isset($metadata['operations']['sync_stock']))throw new HttpError(403,'Stok yetkisi yok.');
    }

    /** Operator reviews the canonical physical pool identity before the local owner may approve it. */
    public function review(array $operator,int $app,int $binding,int $sector,int $connection,string $pool,bool $confirmed): void
    {
        self::pool($pool);
        if(!$confirmed)throw new HttpError(422,'Kaynak kimliği açıkça doğrulanmalıdır.');
        $this->db->transaction(function()use($operator,$app,$binding,$sector,$connection,$pool){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            $a=$this->db->one('SELECT revision FROM hub_applications WHERE id=? FOR UPDATE',[$app]);
            $b=$this->db->one('SELECT tenant_id,revision FROM hub_tenant_bindings WHERE app_id=? AND id=? FOR UPDATE',[$app,$binding]);
            if(!$a||!$b||($actor['tenant_id']!==null&&(int)$actor['tenant_id']!==(int)$b['tenant_id']))throw new HttpError(403,'Stok kaynağı kapsamı geçersiz.');
            $tenant=(int)$b['tenant_id'];
            (new CoreApplicationConnections($this->db))->requireConnection($app,$binding,$tenant,$sector,$connection,(int)$a['revision'],(int)$b['revision']);
            $this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]);
            $old=$this->db->one('SELECT * FROM hub_source_pool_reviews WHERE tenant_id=? AND (pool_ref=? OR connection_id=?) FOR UPDATE',[$tenant,$pool,$connection]);
            if($old){
                if($old['pool_ref']!==$pool||(int)$old['connection_id']!==$connection||(int)$old['binding_id']!==$binding||(int)$old['sector_id']!==$sector)throw new HttpError(409,'Fiziksel stok kimliği başka kaynağa bağlı.');
                return;
            }
            $this->db->execute('INSERT INTO hub_source_pool_reviews(tenant_id,pool_ref,binding_id,connection_id,sector_id) VALUES(?,?,?,?,?)',[$tenant,$pool,$binding,$connection,$sector]);
            Audit::record($this->db,$actor,'hub.stock.review','connection='.$connection);
        });
    }

    /** Owner approval after canonical review. No implicit transfer or pool alias creation. */
    public function registerLocal(int $connection,string $clientVersion,string $pool): void
    {
        self::pool($pool);
        $this->hub->manageLocal($connection,$clientVersion,fn(array $row,array $metadata)=>$this->register($row,$metadata,$pool,false));
    }

    /** A service-owned tenant has no local interactive owner. Require a current signed owner grant and exact review. */
    public function registerSigned(array $claim,string $signature,string $grant,string $subject,string $clientVersion,array $args): array
    {
        self::pool($args['pool_ref']);
        if($args['confirmed']!==true)throw new HttpError(422,'Stok kaynağı açıkça onaylanmalıdır.');
        return $this->hub->stockEnrollSigned($claim,$signature,$grant,$subject,$clientVersion,$args,function(array $row,array $metadata)use($args){
            if($row['owner_id']!==null)throw new HttpError(403,'Hizmet sahipli firma delegasyonu gerekli.');
            return $this->register($row,$metadata,$args['pool_ref'],true);
        });
    }

    private function register(array $row,array $metadata,string $pool,bool $service): array
    {
        self::capacity($metadata);
        $tenant=(int)$row['tenant_id'];$connection=(int)$row['connection_id'];
        // Serialize both existing and initially absent pool claims within this tenant.
        if(!$this->db->one('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE',[$tenant]))throw new HttpError(403,'Firma etkin değil.');
        if(!$this->db->one('SELECT connection_id FROM hub_source_pool_reviews WHERE tenant_id=? AND pool_ref=? AND binding_id=? AND connection_id=? AND sector_id=? FOR UPDATE',[$tenant,$pool,$row['binding_id'],$connection,$row['sector_id']]))throw new HttpError(403,'Stok kaynağı önceden doğrulanmamış.');
        $binding=$this->db->one('SELECT authority_pool_ref FROM hub_connection_bindings WHERE binding_id=? AND tenant_id=? AND connection_id=? AND sector_id=? AND active=1 FOR UPDATE',[$row['binding_id'],$tenant,$connection,$row['sector_id']]);
        if(!$binding||($binding['authority_pool_ref']!==null&&$binding['authority_pool_ref']!==$pool))throw new HttpError(409,'Bağlantının stok otoritesi değiştirilemez.');
        $existing=$this->db->one('SELECT binding_id,connection_id,sector_id FROM hub_stock_authorities WHERE tenant_id=? AND pool_ref=? FOR UPDATE',[$tenant,$pool]);
        if($existing){
            if($service&&$this->db->one('SELECT tenant_id FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref=? FOR SHARE',[$tenant,$pool]))throw new HttpError(409,'Kapalı kaynak yeniden kayıtla açılamaz.');
            if((int)$existing['connection_id']!==$connection||(int)$existing['binding_id']!==(int)$row['binding_id']||(int)$existing['sector_id']!==(int)$row['sector_id']||$binding['authority_pool_ref']!==$pool)throw new HttpError(409,'Stok havuzunun başka bir otoritesi var.');
            return ['registered'=>true,'duplicate'=>true];
        }
        if($this->db->one('SELECT connection_id FROM hub_stock_authorities WHERE connection_id=? FOR UPDATE',[$connection]))throw new HttpError(409,'Bağlantı başka stok havuzuna ait.');
        $this->db->execute('INSERT INTO hub_stock_authorities(tenant_id,pool_ref,binding_id,connection_id,sector_id) VALUES(?,?,?,?,?)',[$tenant,$pool,$row['binding_id'],$connection,$row['sector_id']]);
        $this->db->execute('UPDATE hub_connection_bindings SET authority_pool_ref=? WHERE binding_id=? AND tenant_id=? AND connection_id=? AND sector_id=?',[$pool,$row['binding_id'],$tenant,$connection,$row['sector_id']]);
        Audit::record($this->db,['id'=>$row['owner_id'],'tenant_id'=>$tenant],'hub.stock.register','connection='.$connection);
        return ['registered'=>true,'duplicate'=>false];
    }

    /** All input members are typed and canonically ordered by the HTTP boundary. */
    public function signed(array $claim,string $signature,string $grant,string $subject,string $clientVersion,array $args): array
    {
        return $this->hub->stockSigned($claim,$signature,$grant,$subject,$clientVersion,$args,
            fn(array $row,array $metadata)=>$this->stage($row,$metadata,$args));
    }

    private function stage(array $row,array $metadata,array $args): array
    {
        self::capacity($metadata);
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Stock staging transaction required.');
        $tenant=(int)$row['tenant_id'];$connection=(int)$row['connection_id'];
        // Pool identity is read from current, reviewed server binding; it is never selected in the signed request.
        $authority=$this->db->one('SELECT a.pool_ref FROM hub_stock_authorities a JOIN hub_source_pool_reviews r ON r.tenant_id=a.tenant_id AND r.pool_ref=a.pool_ref AND r.binding_id=a.binding_id AND r.connection_id=a.connection_id AND r.sector_id=a.sector_id JOIN hub_connection_bindings h ON h.binding_id=a.binding_id AND h.tenant_id=a.tenant_id AND h.connection_id=a.connection_id AND h.sector_id=a.sector_id AND h.authority_pool_ref=a.pool_ref WHERE a.tenant_id=? AND a.binding_id=? AND a.connection_id=? AND a.sector_id=? AND h.active=1 FOR UPDATE',[$tenant,$row['binding_id'],$connection,$row['sector_id']]);
        if(!$authority||$this->db->one('SELECT tenant_id FROM hub_stock_cutoffs WHERE tenant_id=? AND pool_ref=? FOR SHARE',[$tenant,$authority['pool_ref']]))throw new HttpError(403,'Stok kaynağı yetkili değil.');
        if(!in_array(HubCategoryTargets::categoryKey($args['category_id']),$metadata['categories'],true)||!in_array($args['product_type'],$metadata['products'],true)||!in_array($args['country'],$metadata['countries'],true)||
            !$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 AND selectable=1 FOR SHARE',[$args['category_id']]))throw new HttpError(403,'Stok katalog kapsamı yetkili değil.');
        $key=[$tenant,$authority['pool_ref'],$args['sku']];
        $digest=hash('sha256',json_encode($args,JSON_THROW_ON_ERROR));
        $policy=hash('sha256',json_encode($metadata,JSON_THROW_ON_ERROR));
        $old=$this->db->one('SELECT source_version,payload_digest,policy_digest,app_revision,binding_revision FROM hub_stock_snapshots WHERE tenant_id=? AND pool_ref=? AND sku=? FOR UPDATE',$key);
        if($old&&(int)$old['source_version']>=$args['source_version']){
            if((int)$old['source_version']!==$args['source_version']||!hash_equals($old['payload_digest'],$digest)||!hash_equals($old['policy_digest'],$policy)||(int)$old['app_revision']!==(int)$row['app_revision']||(int)$old['binding_revision']!==(int)$row['binding_revision'])throw new HttpError(409,'Stok kaynağının snapshot sürümü eski veya çelişkili.');
            return ['staged'=>true,'source_version'=>$args['source_version'],'digest'=>$digest,'duplicate'=>true];
        }
        $this->db->execute('INSERT INTO hub_stock_snapshots(tenant_id,pool_ref,sku,source_version,offered_quantity,category_id,product_type,country,payload_digest,policy_digest,app_revision,binding_revision,received_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE source_version=VALUES(source_version),offered_quantity=VALUES(offered_quantity),category_id=VALUES(category_id),product_type=VALUES(product_type),country=VALUES(country),payload_digest=VALUES(payload_digest),policy_digest=VALUES(policy_digest),app_revision=VALUES(app_revision),binding_revision=VALUES(binding_revision),received_at=UTC_TIMESTAMP()', [...$key,$args['source_version'],$args['offered_quantity'],$args['category_id'],$args['product_type'],$args['country'],$digest,$policy,$row['app_revision'],$row['binding_revision']]);
        Audit::record($this->db,['id'=>$row['owner_id'],'tenant_id'=>$tenant],'hub.stock.stage','connection='.$connection.'; version='.$args['source_version']);
        return ['staged'=>true,'source_version'=>$args['source_version'],'digest'=>$digest,'duplicate'=>false];
    }
}
