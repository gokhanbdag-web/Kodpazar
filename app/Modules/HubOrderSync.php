<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Transport-neutral H05 client. Host supplies TLS + independently signed calls and its own durable
 * transaction/receipt store. This class never writes physical stock, marketplace orders or financial ledgers.
 */
final class HubOrderSync
{
    private const PRIOR=['reserve'=>'requested','consume'=>'reserved','cancel'=>'reserved','return'=>'consumed'];
    private const ACCEPT=['reserve'=>'reserved','consume'=>'consumed','cancel'=>'cancelled','return'=>'returned'];

    private static function ensure(bool $ok): void
    {
        if(!$ok)throw new \RuntimeException('Invalid, conflicting or incomplete H05 order contract.');
    }

    private static function hex($value,int $length=64): bool
    {
        return is_string($value)&&strlen($value)===$length&&preg_match('/\A[a-f0-9]+\z/D',$value)===1;
    }

    private static function positive($value): bool
    {
        return is_int($value)&&$value>=1&&$value<=2147483647;
    }

    private static function id($value): bool
    {
        return is_string($value)&&strlen($value)<=190&&preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]*\z/D',$value)===1;
    }

    private static function timestamp($value): bool
    {
        return is_string($value)&&preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2}) (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]\z/D',$value,$parts)===1
            &&checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]);
    }

    /** Explicit allowlist of immutable commercial terms from the exact published projection.
     * No mutable tariff lookup or financial settlement calculation occurs here.
     */
    public static function terms(array $p): array
    {
        self::ensure(self::hex($p['ref']??null,32)&&self::positive($p['revision']??null)&&self::id($p['sku']??null)&&self::positive($p['quantity']??null));
        $policy=$p['policy']??null;
        self::ensure(is_array($policy)&&is_array($policy['tariff']??null));
        $t=$policy['tariff'];
        $terms=['target_app_id'=>$policy['target_app_id']??null,'category_id'=>$p['category_id']??null,'source_version'=>$p['source_version']??null,
            'product_ref'=>$p['product_ref']??null,'price_minor'=>$p['price_minor']??null,'currency'=>$p['currency']??null,'currency_scale'=>$p['currency_scale']??null,
            'tariff'=>['category_id'=>$t['category_id']??null,'version'=>$t['version']??null,'valid_from'=>$t['valid_from']??null,'commission_bps'=>$t['commission_bps']??null,
            'vat_bps'=>$t['vat_bps']??null,'vat_mode'=>$t['vat_mode']??null,'rounding'=>$t['rounding']??null]];
        self::validateTerms($terms);return $terms;
    }

    private static function validateTerms(array $terms): void
    {
        self::ensure(array_keys($terms)===['target_app_id','category_id','source_version','product_ref','price_minor','currency','currency_scale','tariff']);
        foreach(['target_app_id','category_id'] as $key)self::ensure(is_int($terms[$key])&&$terms[$key]>0);
        self::ensure(self::positive($terms['source_version'])&&self::id($terms['product_ref'])&&self::positive($terms['price_minor'])&&
            is_string($terms['currency'])&&preg_match('/\A[A-Z]{3}\z/D',$terms['currency'])===1&&is_int($terms['currency_scale'])&&$terms['currency_scale']>=0&&$terms['currency_scale']<=3);
        $t=$terms['tariff'];
        self::ensure(is_array($t)&&array_keys($t)===['category_id','version','valid_from','commission_bps','vat_bps','vat_mode','rounding']&&
            is_int($t['category_id'])&&$t['category_id']>0&&self::positive($t['version'])&&self::timestamp($t['valid_from'])&&
            is_int($t['commission_bps'])&&$t['commission_bps']>=0&&$t['commission_bps']<=10000&&is_int($t['vat_bps'])&&$t['vat_bps']>=0&&$t['vat_bps']<=10000&&
            $t['vat_mode']==='exclusive'&&$t['rounding']==='half_up_minor');
    }

    public static function termsDigest(string $projectionDigest,array $terms): string
    {
        self::ensure(self::hex($projectionDigest));self::validateTerms($terms);
        return hash('sha256',json_encode(['h05.order.terms.v1',$projectionDigest,$terms],JSON_THROW_ON_ERROR));
    }

    private static function requestArgs(array $ref,string $orderRef,int $previous,string $action,int $quantity): array
    {
        self::ensure(self::hex($ref['ref']??null,32)&&self::positive($ref['revision']??null)&&self::hex($ref['digest']??null)&&self::hex($orderRef)&&
            $previous>=0&&$previous<2147483647&&isset(self::PRIOR[$action])&&self::positive($quantity)&&(($previous===0)===($action==='reserve')));
        return ['ref'=>$ref['ref'],'revision'=>$ref['revision'],'digest'=>$ref['digest'],'order_ref'=>$orderRef,'order_revision'=>$previous,'action'=>$action,'quantity'=>$quantity];
    }

    private static function requestDigest(array $args): string
    {
        return hash('sha256',json_encode(['h05.order',$args],JSON_THROW_ON_ERROR));
    }

    /** The SDK rejects a truncated, changed, contradictory or mis-scoped event before any host write. */
    public static function validate(array $e,string $sku): void
    {
        self::ensure(self::id($sku)&&($e['sku']??null)===$sku&&self::hex($e['order_id']??null,32)&&self::positive($e['order_revision']??null)&&
            self::positive($e['current_revision']??null)&&$e['current_revision']>=$e['order_revision']&&is_bool($e['pending']??null)&&is_bool($e['duplicate']??null)&&
            self::hex($e['event_digest']??null)&&self::timestamp($e['created_at']??null)&&array_key_exists('confirmed_at',$e)&&array_key_exists('accepted',$e)&&array_key_exists('receipt_ref',$e)&&
            is_string($e['action']??null)&&is_string($e['order_ref']??null)&&is_int($e['quantity']??null)&&is_array($e['terms']??null));
        $args=self::requestArgs($e,$e['order_ref'],$e['order_revision']-1,$e['action'],$e['quantity']);
        self::ensure(hash_equals(self::requestDigest($args),$e['event_digest'])&&($e['prior_state']??null)===self::PRIOR[$e['action']]&&
            self::hex($e['terms_digest']??null)&&hash_equals(self::termsDigest($e['digest'],$e['terms']),$e['terms_digest']));
        if($e['pending']){
            self::ensure($e['current_revision']===$e['order_revision']&&$e['accepted']===null&&$e['receipt_ref']===null&&$e['confirmed_at']===null&&($e['state']??null)===$e['prior_state']);
        }else{
            self::ensure(is_bool($e['accepted'])&&self::hex($e['receipt_ref'])&&self::timestamp($e['confirmed_at'])&&
                ($e['state']??null)===($e['accepted']?self::ACCEPT[$e['action']]:($e['action']==='reserve'?'rejected':$e['prior_state'])));
        }
    }

    private static function same(array $expected,array $actual): void
    {
        foreach(['order_id','order_ref','order_revision','action','event_digest','prior_state','created_at','ref','revision','digest','sku','quantity','terms','terms_digest'] as $key)
            self::ensure($expected[$key]===$actual[$key]);
        self::ensure($actual['current_revision']>=$expected['current_revision']);
        if(!$expected['pending'])foreach(['pending','accepted','receipt_ref','state','confirmed_at'] as $key)self::ensure($expected[$key]===$actual[$key]);
    }

    private static function projection(array $response): array
    {
        $p=$response['projection']??null;$digest=$response['digest']??null;
        self::ensure(is_array($p)&&self::hex($digest)&&hash_equals(hash('sha256',json_encode($p,JSON_THROW_ON_ERROR)),$digest));
        $terms=self::terms($p);
        return ['ref'=>$p['ref'],'revision'=>$p['revision'],'digest'=>$digest,'sku'=>$p['sku'],'quantity'=>$p['quantity'],'terms'=>$terms];
    }

    private static function targetProof(array $p,string $orderRef,int $quantity,array $e): void
    {
        self::validate($e,$p['sku']);
        foreach(['ref','revision','digest','terms'] as $key)self::ensure($p[$key]===$e[$key]);
        self::ensure($e['order_ref']===$orderRef&&$e['quantity']===$quantity&&$quantity<=$p['quantity']);
    }

    /** Caller must persist the exact line identity, historical projection bytes, action and prior revision
     * before sending; an ambiguous response is retried unchanged with a fresh signature nonce.
     */
    public static function targetRequest(callable $call,array $projection,string $orderRef,int $previous,string $action,int $quantity): array
    {
        $p=self::projection($projection);$args=self::requestArgs($p,$orderRef,$previous,$action,$quantity);
        self::ensure($quantity<=$p['quantity']);
        $e=$call('order-request',$args);self::ensure(is_array($e));self::targetProof($p,$orderRef,$quantity,$e);
        self::ensure($e['order_revision']===$previous+1&&$e['action']===$action&&hash_equals(self::requestDigest($args),$e['event_digest']));
        return $e;
    }

    /** Exact historical event, or latest status when eventRevision=null. Never applies stock locally. */
    public static function targetRead(callable $call,array $projection,string $orderRef,int $quantity,?int $eventRevision=null): array
    {
        $p=self::projection($projection);
        self::ensure(self::hex($orderRef)&&self::positive($quantity)&&($eventRevision===null||self::positive($eventRevision)));
        $args=['ref'=>$p['ref'],'revision'=>$p['revision'],'digest'=>$p['digest'],'order_ref'=>$orderRef];
        if($eventRevision!==null)$args['order_revision']=$eventRevision;
        $e=$call($eventRevision===null?'order-status':'order-event',$args);self::ensure(is_array($e));
        self::targetProof($p,$orderRef,$quantity,$e);
        self::ensure($eventRevision===null?$e['order_revision']===$e['current_revision']:$e['order_revision']===$eventRevision);
        return $e;
    }

    /** Re-read the exact event before local work. The host callback must commit its ERP transaction
     * and durable unique receipt atomically, and return the SAME receipt on every retry of this event.
     * No automatic acceptance, failure-to-rejection conversion or blind duplicate write.
     */
    public static function settle(callable $call,callable $commit,array $event,string $sku): array
    {
        self::validate($event,$sku);
        $identity=['order_id'=>$event['order_id'],'order_revision'=>$event['order_revision']];
        $fresh=$call('source-order-event',$identity);self::ensure(is_array($fresh));self::validate($fresh,$sku);self::same($event,$fresh);
        if(!$fresh['pending'])return $fresh;
        $receipt=$commit($fresh);
        self::ensure(is_array($receipt)&&self::hex($receipt['receipt_ref']??null)&&is_bool($receipt['accepted']??null));
        foreach(['order_id','order_revision','event_digest','terms_digest'] as $key)self::ensure(($receipt[$key]??null)===$fresh[$key]);
        $args=$identity+['event_digest'=>$fresh['event_digest'],'receipt_ref'=>$receipt['receipt_ref'],'accepted'=>$receipt['accepted']];
        $ack=$call('source-order-confirm',$args);self::ensure(is_array($ack));self::validate($ack,$sku);self::same($fresh,$ack);
        self::ensure(!$ack['pending']&&$ack['receipt_ref']===$receipt['receipt_ref']&&$ack['accepted']===$receipt['accepted']);
        return $ack;
    }

    /** Independently reconcile a previously persisted local receipt after a timeout or restore.
     * Missing history or a disagreeing remote receipt fails closed; never invent a replacement event.
     */
    public static function reconcileReceipt(callable $call,array $event,array $receipt,string $sku): array
    {
        self::validate($event,$sku);
        self::ensure(self::hex($receipt['receipt_ref']??null)&&is_bool($receipt['accepted']??null));
        foreach(['order_id','order_revision','event_digest','terms_digest'] as $key)self::ensure(($receipt[$key]??null)===$event[$key]);
        $ack=self::settle($call,static fn(array $fresh):array=>$receipt,$event,$sku);
        self::ensure(!$ack['pending']&&$ack['receipt_ref']===$receipt['receipt_ref']&&$ack['accepted']===$receipt['accepted']);
        return $ack;
    }

    /** Validate an entire bounded page before any commit. Resume cursor only after successful page
     * completion; restart from '' periodically to discover new revisions on earlier IDs.
     */
    public static function sourcePage(callable $call,callable $commit,string $sku,string $after='',int $limit=100): array
    {
        self::ensure(self::id($sku)&&($after===''||self::hex($after,32))&&$limit>=1&&$limit<=100);
        $page=$call('source-order-list',['sku'=>$sku,'after'=>$after,'limit'=>$limit]);
        self::ensure(is_array($page)&&is_array($page['orders']??null)&&count($page['orders'])<=$limit&&array_key_exists('next_after',$page));
        $last=$after;$index=0;
        foreach($page['orders'] as $key=>$e){
            self::ensure($key===$index++);
            self::ensure(is_array($e));self::validate($e,$sku);
            self::ensure($e['current_revision']===$e['order_revision']&&strcmp($e['order_id'],$last)>0);
            $last=$e['order_id'];
        }
        $next=$page['next_after'];self::ensure($next===null||($next===$last&&$last!==$after&&count($page['orders'])===$limit));
        $results=[];foreach($page['orders'] as $event)$results[]=self::settle($call,$commit,$event,$sku);
        return ['orders'=>$results,'next_after'=>$next];
    }
}
