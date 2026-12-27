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

    /** Exact target recovery is distinct from enrollment. It never releases a stock hold. */
    private function recoveryTarget(array $operator,int $app,int $expected): array
    {
        $actor=(new CoreApplicationRegistry($this->db))->operator($operator);
        $target=$this->db->one("SELECT a.revision,t.active,t.module_id FROM hub_applications a JOIN hub_projection_targets t ON t.target_app_id=a.id JOIN modules m ON m.id=t.module_id WHERE a.id=? AND a.status='active' AND a.source_kind='web_panel' AND m.type='marketplace' AND m.installed=1 AND m.active=1 FOR UPDATE",[$app]);
        if(!$target||($actor['tenant_id']!==null&&$this->db->one('SELECT id FROM hub_tenant_bindings WHERE app_id=? AND tenant_id<>? LIMIT 1 FOR UPDATE',[$app,$actor['tenant_id']])))throw new HttpError(403,'Hedef kurtarma kapsamı geçersiz.');
        if((int)$target['revision']!==$expected)throw new HttpError(409,'Hedef uygulama sürümü değişti.');
        return [$actor,$target];
    }

    /** Explicit quarantine/review invalidates every previous target key and catalog authorization. */
    public function prepareRecovery(array $operator,int $app,int $expected,bool $confirmed): int
    {
        if(!$confirmed)throw new HttpError(422,'Hedef kurtarma açıkça onaylanmalıdır.');
        return $this->db->transaction(function()use($operator,$app,$expected){
            [$actor,$target]=$this->recoveryTarget($operator,$app,$expected);
            if($expected>=2147483647)throw new HttpError(409,'Hedef sürümü sınırı aşıldı.');
            (new HubServiceIdentity($this->db,'local-projection'))->revoke($actor,$app);
            $revision=$expected+1;
            $this->db->execute('UPDATE hub_projection_targets SET active=0 WHERE target_app_id=?',[$app]);
            $this->db->execute('UPDATE hub_projection_categories SET active=0,revision=revision+1 WHERE target_app_id=? AND active=1',[$app]);
            $this->db->execute('UPDATE hub_catalog_receipts SET active=0 WHERE target_app_id=?',[$app]);
            $this->db->execute("INSERT INTO hub_target_recovery_state(target_app_id,barrier_revision,state) VALUES(?,?,'prepared') ON DUPLICATE KEY UPDATE barrier_revision=VALUES(barrier_revision),state='prepared',recovered_revision=NULL,recovered_at=NULL",[$app,$revision]);
            Audit::record($this->db,$actor,'hub.target.recovery.prepare','app='.$app.'; barrier='.$revision);
            return $revision;
        });
    }

    /** A fresh independent key can acknowledge historical closure while quarantined.
     * Only after every current projection is exactly closed may the operator reopen catalog bootstrap.
     */
    public function recoverTarget(array $operator,int $app,int $expected,bool $confirmed): void
    {
        if(!$confirmed)throw new HttpError(422,'Hedef kurtarma açıkça onaylanmalıdır.');
        $this->db->transaction(function()use($operator,$app,$expected){
            [$actor,$target]=$this->recoveryTarget($operator,$app,$expected);
            $this->cap($app);
            $review=$this->db->one('SELECT barrier_revision,state FROM hub_target_recovery_state WHERE target_app_id=? FOR UPDATE',[$app]);
            if((bool)$target['active']||!$review||$review['state']!=='prepared'||$expected<=(int)$review['barrier_revision'])throw new HttpError(409,'Güncel hedef incelemesi ve yeni anahtar gerekli.');
            if(!$this->db->one("SELECT k.key_id FROM hub_service_keys k WHERE k.app_id=? AND k.active=1 AND k.expires_at>UTC_TIMESTAMP() AND NOT EXISTS (SELECT 1 FROM hub_service_keys k2 WHERE k2.app_id<>k.app_id AND k2.public_key=k.public_key) FOR UPDATE",[$app])||
                !$this->db->one('SELECT s.id FROM hub_application_sectors g JOIN hub_sector_profiles s ON s.id=g.sector_id WHERE g.app_id=? AND g.active=1 AND s.active=1 LIMIT 1 FOR SHARE',[$app]))throw new HttpError(403,'Yeni bağımsız hedef anahtarı ve sektör yetkisi gerekli.');
            if($this->db->one("SELECT id FROM hub_order_reservations WHERE target_app_id=? AND (pending_action IS NOT NULL OR state IN ('requested','reserved')) LIMIT 1 FOR UPDATE",[$app]))throw new HttpError(409,'Teyitsiz hedef sipariş mutabakatı var.');
            if($this->db->one("SELECT p.ref FROM hub_stock_projections p LEFT JOIN hub_projection_versions v ON v.projection_ref=p.ref AND v.revision=p.revision WHERE p.target_app_id=? AND (p.state<>'closed' OR v.closed_at IS NULL) LIMIT 1 FOR UPDATE",[$app]))throw new HttpError(409,'Teyitsiz hedef tahsisi var.');
            // All old tariffs (including scheduled versions) become historical for this recovery cycle.
            $this->db->execute('INSERT INTO hub_target_tariff_floors(target_app_id,category_id,minimum_revision) SELECT target_app_id,category_id,MAX(revision) FROM hub_projection_tariffs WHERE target_app_id=? GROUP BY target_app_id,category_id ON DUPLICATE KEY UPDATE minimum_revision=GREATEST(hub_target_tariff_floors.minimum_revision,VALUES(minimum_revision))',[$app]);
            // Keep history but permit no implicit reauthorization even if a scope row was in the restored DB.
            $this->db->execute('UPDATE hub_projection_categories SET active=0,revision=revision+1 WHERE target_app_id=? AND active=1',[$app]);
            $this->db->execute('UPDATE hub_catalog_receipts SET active=0 WHERE target_app_id=?',[$app]);
            $this->db->execute("UPDATE hub_target_recovery_state SET state='recovered',recovered_revision=?,recovered_at=UTC_TIMESTAMP() WHERE target_app_id=?",[$expected,$app]);
            $this->db->execute('UPDATE hub_projection_targets SET active=1 WHERE target_app_id=?',[$app]);
            Audit::record($this->db,$actor,'hub.target.recovery.complete','app='.$app.'; revision='.$expected);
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

    /** Snapshot stable central IDs and allowed active values, never a provider's private taxonomy. */
    private function rules(int $category,int &$budget): ?array
    {
        $rows=$this->db->all('SELECT a.id,a.name,a.data_type,a.release_id,r.required,r.variation,a.active attribute_active,l.status release_status FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id JOIN global_catalog_releases l ON l.id=a.release_id WHERE r.category_id=? AND r.active=1 ORDER BY a.id LIMIT 101 FOR SHARE',[$category]);
        if(count($rows)>100)return null;
        $rules=[];
        foreach($rows as $r){
            if((int)$r['attribute_active']!==1||$r['release_status']!=='approved'||!in_array($r['data_type'],['enum','text'],true)||((int)$r['variation']===1&&$r['data_type']!=='enum'))throw new HttpError(409,'Merkezi nitelik şeması uyumsuz.');
            $values=[];
            if($r['data_type']==='enum'){
                $list=$this->db->all('SELECT v.id,v.name,v.release_id,l.status release_status FROM global_catalog_values v JOIN global_catalog_releases l ON l.id=v.release_id WHERE v.attribute_id=? AND v.active=1 ORDER BY v.id LIMIT 501 FOR SHARE',[$r['id']]);
                if(count($list)>500)return null;
                foreach($list as $v){
                    if($v['release_status']!=='approved')throw new HttpError(409,'Merkezi nitelik değer sürümü güncel değil.');
                    $values[]=['id'=>(int)$v['id'],'name'=>$v['name'],'release_id'=>(int)$v['release_id']];
                }
            }
            $budget+=1+count($values);
            if($budget>2000)return null;
            $rules[]=['attribute_id'=>(int)$r['id'],'name'=>$r['name'],'data_type'=>$r['data_type'],'release_id'=>(int)$r['release_id'],'required'=>(int)$r['required']===1,'variation'=>(int)$r['variation']===1,'values'=>$values];
        }
        return $rules;
    }

    private function validateAttributes(array $rules,array $attributes): array
    {
        $allowed=[];foreach($rules as $r)$allowed[$r['attribute_id']]=$r;
        $seen=[];$variation=[];
        foreach($attributes as $a){
            $id=$a['attribute_id'];$r=$allowed[$id]??null;
            if(!$r||isset($seen[$id]))throw new HttpError(422,'Kategori niteliği yetkili değil.');
            $seen[$id]=true;
            if($r['data_type']==='enum'){
                if(!isset($a['value_id'])||!in_array($a['value_id'],array_column($r['values'],'id'),true))throw new HttpError(422,'Merkezi nitelik değeri geçersiz.');
                if($r['variation'])$variation[]=['attribute_id'=>$id,'value_id'=>$a['value_id']];
            }elseif(!isset($a['text'])||!is_string($a['text'])||trim($a['text'])==='')throw new HttpError(422,'Metin nitelik değeri gerekli.');
        }
        foreach($rules as $r)if(($r['required']||$r['variation'])&&!isset($seen[$r['attribute_id']]))throw new HttpError(422,'Zorunlu merkezi nitelik eksik.');
        return $variation;
    }

    /** A large schema's complete definitions were already fingerprinted by projectionReference.
     * Validate every required/variation rule and every actually selected value without serializing the whole schema.
     */
    private function referencedVariants(int $category,array $attributes): array
    {
        if(count($attributes)>100)throw new HttpError(422,'Ürün nitelik sınırı aşıldı.');
        $required=$this->db->all('SELECT attribute_id FROM global_catalog_category_attributes WHERE category_id=? AND active=1 AND (required=1 OR variation=1) ORDER BY attribute_id LIMIT 101 FOR SHARE',[$category]);
        $selected=array_column($attributes,'attribute_id');
        if(count($required)>100)throw new HttpError(422,'Zorunlu nitelikler ürün giriş sınırını aşıyor.');
        foreach($required as $r)if(!in_array((int)$r['attribute_id'],$selected,true))throw new HttpError(422,'Zorunlu merkezi nitelik eksik.');
        $rules=[];
        foreach($attributes as $a){
            $r=$this->db->one("SELECT a.id,a.data_type,r.required,r.variation FROM global_catalog_category_attributes r JOIN global_catalog_attributes a ON a.id=r.attribute_id JOIN global_catalog_releases l ON l.id=a.release_id WHERE r.category_id=? AND a.id=? AND r.active=1 AND a.active=1 AND l.status='approved' FOR SHARE",[$category,$a['attribute_id']]);
            if(!$r)throw new HttpError(422,'Kategori niteliği yetkili değil.');
            $values=[];
            if($r['data_type']==='enum'&&isset($a['value_id'])){
                $v=$this->db->one("SELECT v.id FROM global_catalog_values v JOIN global_catalog_releases l ON l.id=v.release_id WHERE v.attribute_id=? AND v.id=? AND v.active=1 AND l.status='approved' FOR SHARE",[$r['id'],$a['value_id']]);
                if($v)$values[]=['id'=>(int)$v['id']];
            }
            $rules[]=['attribute_id'=>(int)$r['id'],'data_type'=>$r['data_type'],'required'=>(int)$r['required']===1,'variation'=>(int)$r['variation']===1,'values'=>$values];
        }
        return $this->validateAttributes($rules,$attributes);
    }

    /** Current approved scope, central category path/schema, variant choices and effective tariff. */
    public function resolve(array $context,array $metadata,int $category,array $attributes=[]): array
    {
        if(!$this->db->pdo->inTransaction())throw new \LogicException('Target policy requires transaction.');
        if($metadata['type']!=='marketplace'||!isset($metadata['operations']['publish_product'],$metadata['operations']['sync_stock'],$metadata['operations']['sync_price'])||
            !in_array(HubCategoryTargets::categoryKey($category),$metadata['categories'],true))throw new HttpError(403,'Hedef yetkisi yok.');
        $target=$this->db->one("SELECT t.target_app_id,a.revision FROM hub_projection_targets t JOIN hub_applications a ON a.id=t.target_app_id JOIN hub_application_sectors s ON s.app_id=a.id WHERE t.module_id=? AND t.active=1 AND a.status='active' AND a.source_kind='web_panel' AND s.sector_id=? AND s.active=1 FOR UPDATE",[$metadata['module'],$context['sector_id']]);
        if(!$target||(int)$target['target_app_id']===(int)$context['app_id'])throw new HttpError(403,'Bağımsız hedef yetkili değil.');
        $app=(int)$target['target_app_id'];
        $key=$this->db->one("SELECT k.key_id FROM hub_service_keys k WHERE k.app_id=? AND k.active=1 AND k.expires_at>UTC_TIMESTAMP() AND NOT EXISTS (SELECT 1 FROM hub_service_keys k2 WHERE k2.app_id<>k.app_id AND k2.public_key=k.public_key) FOR SHARE",[$app]);
        if(!$key)throw new HttpError(403,'Hedef bağımsız servis anahtarı gerekli.');
        $scope=$this->db->one('SELECT revision FROM hub_projection_categories WHERE target_app_id=? AND category_id=? AND active=1 FOR UPDATE',[$app,$category]);
        if(!$scope)throw new HttpError(403,'Merkezi kategori hedefe onaylanmamış.');
        $recovery=$this->db->one('SELECT state FROM hub_target_recovery_state WHERE target_app_id=? FOR SHARE',[$app]);
        if($recovery&&$recovery['state']!=='recovered')throw new HttpError(403,'Hedef kurtarma tamamlanmadı.');
        // Recovered targets must acknowledge their complete current catalog even for small schemas.
        $path=[];$seen=[];$current=$category;$budget=0;$referenced=$recovery!==null;
        while($current!==null){
            if(count($path)>=64||isset($seen[$current]))throw new HttpError(409,'Kategori ağacı geçersiz.');
            $seen[$current]=true;
            $row=$this->db->one("SELECT c.id,c.parent_id,c.name,c.active,c.selectable,c.release_id FROM global_catalog_categories c JOIN global_catalog_releases r ON r.id=c.release_id WHERE c.id=? AND r.status='approved' FOR SHARE",[$current]);
            if(!$row||(int)$row['active']!==1||($current===$category&&(int)$row['selectable']!==1))throw new HttpError(409,'Merkezi kategori güncel değil.');
            $rules=$referenced?null:$this->rules((int)$current,$budget);
            if($rules===null)$referenced=true;
            $path[]=['id'=>(int)$row['id'],'parent_id'=>$row['parent_id']===null?null:(int)$row['parent_id'],'name'=>$row['name'],'release_id'=>(int)$row['release_id'],'attributes'=>$rules];
            $current=$row['parent_id']===null?null:(int)$row['parent_id'];
        }
        $reference=[];
        if($referenced){
            $export=new HubCatalogExport($this->db,new HubServiceIdentity($this->db,'local-projection'));
            $reference=$export->projectionReference($app,(int)$target['revision'],$key['key_id'],$path);
            $path=$reference['category_path'];
            $variants=$this->referencedVariants($category,$attributes);
        }else $variants=$this->validateAttributes($path[0]['attributes'],$attributes);
        $tariff=null;
        foreach($path as $node){
            $id=$node['id'];
            $row=$this->db->one('SELECT t.category_id,t.revision,t.valid_from,t.commission_bps,t.vat_bps,t.inherit_children FROM hub_projection_tariffs t JOIN hub_projection_categories c ON c.target_app_id=t.target_app_id AND c.category_id=t.category_id WHERE t.target_app_id=? AND t.category_id=? AND c.active=1 AND t.valid_from<=UTC_TIMESTAMP() ORDER BY t.valid_from DESC,t.revision DESC LIMIT 1 FOR SHARE',[$app,$id]);
            $floor=$this->db->one('SELECT minimum_revision FROM hub_target_tariff_floors WHERE target_app_id=? AND category_id=? FOR SHARE',[$app,$id]);
            if($floor&&(!$row||(int)$row['revision']<=(int)$floor['minimum_revision']))throw new HttpError(409,'Kurtarma sonrası yeni tarife onayı gerekli.');
            if($row&&($id===$category||(int)$row['inherit_children']===1)){
                $tariff=['category_id'=>(int)$row['category_id'],'version'=>(int)$row['revision'],'valid_from'=>$row['valid_from'],'commission_bps'=>(int)$row['commission_bps'],'vat_bps'=>(int)$row['vat_bps'],'vat_mode'=>'exclusive','rounding'=>'half_up_minor'];
                break;
            }
            // An explicitly non-inheritable tariff does not authorize inheritance from a higher ancestor.
            if($row)break;
        }
        if(!$tariff||$tariff['commission_bps']>$this->cap($app))throw new HttpError(409,'Geçerli hedef tarifesi yok.');
        return ['target_app_id'=>$app,'target_app_revision'=>(int)$target['revision'],'category_revision'=>(int)$scope['revision'],'category_path'=>array_reverse($path),'variation_values'=>$variants,'tariff'=>$tariff]+($referenced?['schema_mode'=>'catalog-reference-v1','catalog_snapshot_token'=>$reference['catalog_snapshot_token']]:[]);
    }
}
