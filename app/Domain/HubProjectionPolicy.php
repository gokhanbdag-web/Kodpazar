<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Audit,Config,Database,HttpError};

/** Reviewed first-party target and central category/tariff policy. No rates or targets are seeded. */
final class HubProjectionPolicy
{
    public function __construct(private Database $db){}

    private function cap(int $app): int
    {
        $row=$this->db->one('SELECT app_key FROM hub_applications WHERE id=? FOR SHARE',[$app]);
        $caps=(Config::read()??[])['hub_projection_commission_caps']??[];
        $cap=$row&&is_array($caps)?($caps[$row['app_key']]??null):null;
        if(!is_int($cap)||$cap<0||$cap>10000)throw new HttpError(403,'Hedef komisyon tavanı onaylı değil.');
        return $cap;
    }

    public function registerTarget(array $operator,int $app,string $module,bool $confirmed): void
    {
        if(!$confirmed||!preg_match('/\A[a-z][a-z0-9-]{1,79}\z/D',$module))throw new HttpError(422,'Hedef açıkça onaylanmalıdır.');
        $this->db->transaction(function()use($operator,$app,$module){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            $this->cap($app);
            if(!$this->db->one("SELECT id FROM hub_applications WHERE id=? AND source_kind='web_panel' AND status='active' FOR UPDATE",[$app])||
                !$this->db->one("SELECT id FROM modules WHERE id=? AND type='marketplace' AND installed=1 AND active=1 FOR UPDATE",[$module]))throw new HttpError(403,'Hedef uygun değil.');
            if($actor['tenant_id']!==null&&$this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? LIMIT 1 FOR UPDATE',[$app,$actor['tenant_id']]))throw new HttpError(403,'Hedef kapsamı geçersiz.');
            $existing=$this->db->one('SELECT target_app_id,module_id,active FROM hub_projection_targets WHERE target_app_id=? OR module_id=? FOR UPDATE',[$app,$module]);
            if($existing){
                if((int)$existing['target_app_id']!==$app||$existing['module_id']!==$module||(int)$existing['active']!==1)throw new HttpError(409,'Hedef eşleştirmesi değiştirilemez.');
                return;
            }
            $this->db->execute('INSERT INTO hub_projection_targets(target_app_id,module_id) VALUES(?,?)',[$app,$module]);
            Audit::record($this->db,$actor,'hub.target.register','app='.$app);
        });
    }

    /** Category scope is independently selected for every target; no seller-created central mapping. */
    public function selectCategory(array $operator,int $app,int $category,bool $active,bool $confirmed): void
    {
        if(!$confirmed)throw new HttpError(422,'Kategori açıkça onaylanmalıdır.');
        $this->db->transaction(function()use($operator,$app,$category,$active){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            if(!$this->db->one('SELECT target_app_id FROM hub_projection_targets WHERE target_app_id=? AND active=1 FOR UPDATE',[$app])||
                !$this->db->one('SELECT id FROM global_catalog_categories WHERE id=? AND active=1 FOR SHARE',[$category]))throw new HttpError(403,'Hedef kategori yetkili değil.');
            $old=$this->db->one('SELECT active FROM hub_projection_categories WHERE target_app_id=? AND category_id=? FOR UPDATE',[$app,$category]);
            if($old&&(bool)$old['active']===$active)return;
            $this->db->execute('INSERT INTO hub_projection_categories(target_app_id,category_id,active) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active=VALUES(active),revision=revision+1',[$app,$category,(int)$active]);
            Audit::record($this->db,$actor,'hub.target.category','app='.$app.'; category='.$category);
        });
    }

    /** Immutable per-target/category tariff versions. No automatically generated price or ledger. */
    public function approveTariff(array $operator,int $app,int $category,int $expected,int $commissionBps,int $vatBps,bool $inherit,bool $confirmed,?string $effective=null): int
    {
        if(!$confirmed||$expected<0||$expected>=2147483647||$commissionBps<0||$commissionBps>10000||$vatBps<0||$vatBps>10000)throw new HttpError(422,'Tarife onayı geçersiz.');
        return $this->db->transaction(function()use($operator,$app,$category,$expected,$commissionBps,$vatBps,$inherit,$effective){
            $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
            if(!$this->db->one('SELECT target_app_id FROM hub_projection_targets WHERE target_app_id=? AND active=1 FOR UPDATE',[$app])||
                !$this->db->one('SELECT category_id FROM hub_projection_categories WHERE target_app_id=? AND category_id=? AND active=1 FOR UPDATE',[$app,$category]))throw new HttpError(403,'Tarife kapsamı geçersiz.');
            if($commissionBps>$this->cap($app))throw new HttpError(422,'Onaylı hedef komisyon tavanı aşılamaz.');
            $now=$this->db->one('SELECT UTC_TIMESTAMP() now_utc')['now_utc'];
            $date=$effective??$now;
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,new \DateTimeZone('UTC'));
            if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$date||strcmp($date,$now)<0)throw new HttpError(422,'Tarife geçerlilik tarihi geçersiz.');
            $old=$this->db->one('SELECT revision,valid_from FROM hub_projection_tariffs WHERE target_app_id=? AND category_id=? ORDER BY revision DESC LIMIT 1 FOR UPDATE',[$app,$category]);
            if((int)($old['revision']??0)!==$expected||($old&&strcmp($date,$old['valid_from'])<0))throw new HttpError(409,'Tarife sürümü değişti.');
            $revision=$expected+1;
            $this->db->execute('INSERT INTO hub_projection_tariffs(target_app_id,category_id,revision,valid_from,commission_bps,vat_bps,inherit_children) VALUES(?,?,?,?,?,?,?)',[$app,$category,$revision,$date,$commissionBps,$vatBps,(int)$inherit]);
            Audit::record($this->db,$actor,'hub.target.tariff','app='.$app.'; category='.$category.'; revision='.$revision);
            return $revision;
        });
    }

    /** Current approved scope, path and effective tariff; fail closed for as-yet unsupported attribute-bearing categories. */
    public function resolve(array $context,array $metadata,int $category): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Target policy requires transaction.');
        if($metadata['type']!=='marketplace'||!isset($metadata['operations']['publish_product'],$metadata['operations']['sync_stock'],$metadata['operations']['sync_price'])||
            !in_array(HubCategoryTargets::categoryKey($category),$metadata['categories'],true))throw new HttpError(403,'Hedef yetkisi yok.');
        $target=$this->db->one("SELECT t.target_app_id,a.revision FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN hub_application_sectors s ON s.app_id=a.id WHERE t.module_id=? AND t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND s.sector_id=? AND s.active=1 FOR UPDATE",[$metadata['module'],$context['sector_id']]);
        if(!$target||(int)$target['target_app_id']===(int)$context['app_id'])throw new HttpError(403,'Bağımsız hedef yetkili değil.');
        $app=(int)$target['target_app_id'];
        $scope=$this->db->one('SELECT revision FROM hub_projection_categories WHERE target_app_id=? AND category_id=? AND active=1 FOR UPDATE',[$app,$category]);
        if(!$scope)throw new HttpError(403,'Merkezi kategori hedefe onaylanmamış.');
        $path=[];$seen=[];$current=$category;
        while($current!==null){
            if(count($path)>=64||isset($seen[$current]))throw new HttpError(409,'Kategori ağacı geçersiz.');
            $seen[$current]=true;
            $row=$this->db->one('SELECT id,parent_id,name,active,selectable,release_id FROM global_catalog_categories WHERE id=? FOR SHARE',[$current]);
            if(!$row||(int)$row['active']!==1||($current===$category&&(int)$row['selectable']!==1))throw new HttpError(409,'Merkezi kategori güncel değil.');
            // Never silently drop a centrally declared attribute/variant requirement.
            if($this->db->one('SELECT attribute_id FROM global_catalog_category_attributes WHERE category_id=? LIMIT 1 FOR SHARE',[$current]))throw new HttpError(409,'Nitelikli kategori projeksiyon sözleşmesi henüz etkin değil.');
            $path[]=['id'=>(int)$row['id'],'parent_id'=>$row['parent_id']===null?null:(int)$row['parent_id'],'name'=>$row['name'],'release_id'=>(int)$row['release_id']];
            $current=$row['parent_id']===null?null:(int)$row['parent_id'];
        }
        $tariff=null;
        foreach($path as $node){
            $id=$node['id'];
            $row=$this->db->one('SELECT t.category_id,t.revision,t.valid_from,t.commission_bps,t.vat_bps,t.inherit_children FROM hub_projection_tariffs t JOIN hub_projection_categories c ON c.target_app_id=t.target_app_id AND c.category_id=t.category_id WHERE t.target_app_id=? AND t.category_id=? AND c.active=1 AND t.valid_from<=UTC_TIMESTAMP() ORDER BY t.valid_from DESC,t.revision DESC LIMIT 1 FOR SHARE',[$app,$id]);
            if($row&&($id===$category||(int)$row['inherit_children']===1)){
                $tariff=['category_id'=>(int)$row['category_id'],'version'=>(int)$row['revision'],'valid_from'=>$row['valid_from'],'commission_bps'=>(int)$row['commission_bps'],'vat_bps'=>(int)$row['vat_bps'],'vat_mode'=>'exclusive','rounding'=>'half_up_minor'];
                break;
            }
            // An explicitly non-inheritable tariff does not authorize inheritance from a higher ancestor.
            if($row)break;
        }
        if(!$tariff||$tariff['commission_bps']>$this->cap($app))throw new HttpError(409,'Geçerli hedef tarifesi yok.');
        return ['target_app_id'=>$app,'target_app_revision'=>(int)$target['revision'],'category_revision'=>(int)$scope['revision'],'category_path'=>array_reverse($path),'tariff'=>$tariff];
    }
}
