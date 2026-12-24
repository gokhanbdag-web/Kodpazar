<?php
declare(strict_types=1);
namespace KodPazar\Http;

use KodPazar\Core\HttpError;

final class HubManagementInput
{
    public static function keys(array $input,array $required,array $optional=[]): void
    {
        if(array_diff($required,array_keys($input))||array_diff(array_keys($input),array_merge($required,$optional)))throw new HttpError(422,'Geçersiz Hub alanları.');
    }

    public static function string($value,int $max=190): string
    {
        if(!is_string($value)||$value===''||strlen($value)>$max||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new HttpError(422,'Geçersiz Hub metin alanı.');
        return $value;
    }

    public static function signature($value): string
    {
        if(!is_string($value)||strlen($value)!==88||($decoded=base64_decode($value,true))===false||strlen($decoded)!==SODIUM_CRYPTO_SIGN_BYTES||base64_encode($decoded)!==$value)throw new HttpError(403,'Servis imzası geçersiz.');
        return $decoded;
    }

    public static function confirm($value): bool
    {
        if($value!==true&&$value!=='1')throw new HttpError(422,'Açık onay gerekli.');
        return true;
    }

    private static function identifier($value,int $max): string
    {
        $s=self::string($value,$max);
        if(!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]*\z/D',$s))throw new HttpError(422,'Geçersiz stok kimliği.');
        return $s;
    }

    private static function attributes($rows): array
    {
        if(!is_array($rows)||count($rows)>100||($rows&&array_keys($rows)!==range(0,count($rows)-1)))throw new HttpError(422,'Nitelik listesi geçersiz.');
        $result=[];$seen=[];
        foreach($rows as $row){
            if(!is_array($row))throw new HttpError(422,'Nitelik alanı geçersiz.');
            self::keys($row,['attribute_id'],['value_id','text']);
            $id=ApiInput::integer($row['attribute_id'],'attribute_id');
            if(isset($seen[$id])||array_key_exists('value_id',$row)===array_key_exists('text',$row))throw new HttpError(422,'Tekil nitelik değeri gerekli.');
            $seen[$id]=true;
            $result[]=array_key_exists('value_id',$row)?['attribute_id'=>$id,'value_id'=>ApiInput::integer($row['value_id'],'value_id')]:['attribute_id'=>$id,'text'=>self::string($row['text'],190)];
        }
        usort($result,static fn(array $a,array $b)=>$a['attribute_id']<=>$b['attribute_id']);
        return $result;
    }

    private static function token($value): string
    {
        $token=self::string($value,64);
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$token))throw new HttpError(422,'Katalog sürüm özeti geçersiz.');
        return $token;
    }

    /** Canonical member ordering and types are also the signed management arguments. */
    public static function arguments(string $action,array $data): array
    {
        switch($action){
            case 'catalog-ack':
                self::keys($data,['snapshot_token','target_app_revision','selected_count','node_count','attribute_count','value_count']);
                return ['snapshot_token'=>self::token($data['snapshot_token']),
                    'target_app_revision'=>ApiInput::integer($data['target_app_revision'],'target_app_revision'),
                    'selected_count'=>ApiInput::integer($data['selected_count'],'selected_count',0,20000),
                    'node_count'=>ApiInput::integer($data['node_count'],'node_count',0,30000),
                    'attribute_count'=>ApiInput::integer($data['attribute_count'],'attribute_count',0,100000),
                    'value_count'=>ApiInput::integer($data['value_count'],'value_count',0,250000)];
            case 'catalog-receipt':
            case 'catalog-snapshot':
                self::keys($data,[],['snapshot_token']);
                return array_key_exists('snapshot_token',$data)?['snapshot_token'=>self::token($data['snapshot_token'])]:[];
            case 'catalog-categories':
                self::keys($data,['after','limit'],['selection_token']);
                $categories=['after'=>ApiInput::integer($data['after'],'after',0),'limit'=>ApiInput::integer($data['limit'],'limit',1,100)];
                if(array_key_exists('selection_token',$data))$categories['selection_token']=self::token($data['selection_token']);
                return $categories;
            case 'catalog-attributes':case 'catalog-values':
                $fields=['selected_category_id','category_id','scope_revision','after','limit'];
                if($action==='catalog-values')$fields[]='attribute_id';
                self::keys($data,$fields,['schema_token']);
                $page=['selected_category_id'=>ApiInput::integer($data['selected_category_id'],'selected_category_id'),'category_id'=>ApiInput::integer($data['category_id'],'category_id'),'scope_revision'=>ApiInput::integer($data['scope_revision'],'scope_revision'),'after'=>ApiInput::integer($data['after'],'after',0),'limit'=>ApiInput::integer($data['limit'],'limit',1,100)];
                if($action==='catalog-values')$page['attribute_id']=ApiInput::integer($data['attribute_id'],'attribute_id');
                if(array_key_exists('schema_token',$data))$page['schema_token']=self::token($data['schema_token']);
                return $page;
            case 'projection-stage':
                self::keys($data,['sku','source_version','target_connection_id','expected_revision','quantity','title','price_minor','currency'],['product_ref','attributes']);
                $currency=self::string($data['currency'],3);
                if(!preg_match('/\A[A-Z]{3}\z/D',$currency))throw new HttpError(422,'Para birimi geçersiz.');
                $projection=['sku'=>self::identifier($data['sku'],190),'source_version'=>ApiInput::integer($data['source_version'],'source_version',1,2147483647),'target_connection_id'=>ApiInput::integer($data['target_connection_id'],'target_connection_id'),'expected_revision'=>ApiInput::integer($data['expected_revision'],'expected_revision',0,2147483647),'quantity'=>ApiInput::integer($data['quantity'],'quantity',1,2147483647),'title'=>self::string($data['title'],180),'price_minor'=>ApiInput::integer($data['price_minor'],'price_minor',1,2147483647),'currency'=>$currency];
                if(array_key_exists('product_ref',$data))$projection['product_ref']=self::identifier($data['product_ref'],190);
                if(array_key_exists('attributes',$data))$projection['attributes']=self::attributes($data['attributes']);
                return $projection;
            case 'source-order-list':
                self::keys($data,['sku','after','limit']);
                $after=$data['after'];
                if(!is_string($after)||($after!==''&&!preg_match('/\A[a-f0-9]{32}\z/D',$after)))throw new HttpError(422,'Sipariş sayfa kimliği geçersiz.');
                return ['sku'=>self::identifier($data['sku'],190),'after'=>$after,'limit'=>ApiInput::integer($data['limit'],'limit',1,100)];
            case 'source-order-event':
                self::keys($data,['order_id','order_revision']);
                $id=self::string($data['order_id'],32);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new HttpError(422,'Sipariş olay kimliği geçersiz.');
                return ['order_id'=>$id,'order_revision'=>ApiInput::integer($data['order_revision'],'order_revision',1,2147483647)];
            case 'source-order-confirm':
                self::keys($data,['order_id','order_revision','event_digest','receipt_ref','accepted']);
                $id=self::string($data['order_id'],32);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$id)||!is_bool($data['accepted']))throw new HttpError(422,'Sipariş teyidi geçersiz.');
                return ['order_id'=>$id,'order_revision'=>ApiInput::integer($data['order_revision'],'order_revision',1,2147483647),'event_digest'=>self::token($data['event_digest']),'receipt_ref'=>self::token($data['receipt_ref']),'accepted'=>$data['accepted']];
            case 'order-request':case 'order-status':case 'order-event':
                $keys=['ref','revision','digest','order_ref'];
                if($action==='order-request')$keys=array_merge($keys,['order_revision','action','quantity']);
                if($action==='order-event')$keys[]='order_revision';
                self::keys($data,$keys);
                $order=self::arguments('projection-fetch',array_intersect_key($data,array_flip(['ref','revision','digest'])))+['order_ref'=>self::token($data['order_ref'])];
                if($action==='order-request'){
                    if(!in_array($data['action'],['reserve','consume','cancel','return'],true))throw new HttpError(422,'Sipariş stok işlemi geçersiz.');
                    $order+=['order_revision'=>ApiInput::integer($data['order_revision'],'order_revision',0,2147483646),'action'=>$data['action'],'quantity'=>ApiInput::integer($data['quantity'],'quantity',1,2147483647)];
                }
                if($action==='order-event')$order['order_revision']=ApiInput::integer($data['order_revision'],'order_revision',1,2147483647);
                return $order;
            case 'source-reconcile':
                self::keys($data,['sku']);
                return ['sku'=>self::identifier($data['sku'],190)];
            case 'source-cutoff':
                self::keys($data,[]);
                return [];
            case 'projection-fetch':case 'projection-close':
                self::keys($data,['ref','revision','digest']);
                $ref=self::string($data['ref'],32);$digest=self::string($data['digest'],64);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$ref)||!preg_match('/\A[a-f0-9]{64}\z/D',$digest))throw new HttpError(422,'Projeksiyon kimliği geçersiz.');
                return ['ref'=>$ref,'revision'=>ApiInput::integer($data['revision'],'revision',1,2147483647),'digest'=>$digest];
            case 'source-recover':
                self::keys($data,['review_ref','confirmed']);
                $ref=self::string($data['review_ref'],32);
                if(!preg_match('/\A[a-f0-9]{32}\z/D',$ref)||$data['confirmed']!==true)throw new HttpError(422,'Kurtarma incelemesi ve açık onay gerekli.');
                return ['review_ref'=>$ref,'confirmed'=>true];
            case 'source-enroll':
                self::keys($data,['pool_ref','confirmed']);
                if($data['confirmed']!==true)throw new HttpError(422,'Stok kaynağı açıkça onaylanmalıdır.');
                return ['pool_ref'=>self::identifier($data['pool_ref'],190),'confirmed'=>true];
            case 'authority-snapshot':
                self::keys($data,['sku','source_version','offered_quantity','category_id','product_type','country']);
                return ['sku'=>self::identifier($data['sku'],190),'source_version'=>ApiInput::integer($data['source_version'],'source_version',1,2147483647),'offered_quantity'=>ApiInput::integer($data['offered_quantity'],'offered_quantity',0,2147483647),'category_id'=>ApiInput::integer($data['category_id'],'category_id'),'product_type'=>self::identifier($data['product_type'],80),'country'=>self::identifier($data['country'],80)];
            case 'targets':
                self::keys($data,[],['after']);
                return ['after'=>ApiInput::integer($data['after']??0,'after',0)];
            case 'preview':
                self::keys($data,['mapping_id']);
                return ['mapping_id'=>ApiInput::integer($data['mapping_id'],'mapping_id')];
            case 'approve':
                self::keys($data,['mapping_id','digest','confirmed']);
                return ['mapping_id'=>ApiInput::integer($data['mapping_id'],'mapping_id'),'digest'=>self::string($data['digest'],64),'confirmed'=>self::confirm($data['confirmed'])];
            case 'revoke':
                self::keys($data,['category_id','revision','confirmed']);
                return ['category_id'=>ApiInput::integer($data['category_id'],'category_id'),'revision'=>ApiInput::integer($data['revision'],'revision'),'confirmed'=>self::confirm($data['confirmed'])];
            default:throw new HttpError(404,'Hub işlemi bulunamadı.');
        }
    }
}
