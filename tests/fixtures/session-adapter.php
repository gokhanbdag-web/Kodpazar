<?php
declare(strict_types=1);
if(!defined('KP_ROOT')||!in_array(PHP_SAPI,['cli','cli-server'],true)||getenv('KP_BROWSER_FIXTURE')!=='1'){http_response_code(404);exit;}

// CI-only adapter. It never calls a real provider or sends money or statutory documents.
return new class implements \KodPazar\Modules\WebhookAdapter {
    public function verifyWebhook(array $credentials,array $headers,string $rawBody): ?array
    {
        $stamp=$headers['x-test-timestamp']??'';$signature=$headers['x-test-signature']??'';
        $key=$credentials['fixture_secret']??'';
        if($key===''||!preg_match('/^[0-9]{10}$/D',$stamp)||abs(time()-(int)$stamp)>300||!hash_equals(hash_hmac('sha256',$stamp.'.'.$rawBody,$key),$signature))return null;
        $event=json_decode($rawBody,true);
        return is_array($event)?$event:null;
    }

    public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey): array
    {
        $ubl=base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>');
        $cursor=$payload['cursor']??'';
        if(isset($payload['_core_root'],$payload['_core_seen']))throw new RuntimeException('Core paging metadata leaked.');
        switch($operation){
            case 'webhook_event':
                return ['status'=>'completed','refresh_orders'=>($payload['number']??null)===1,'order_cursor'=>'paid'];
            case 'accept_file_echo':
                $file=$payload['action_files']['proof']??null;
                if(!is_array($file)||($file['mime']??null)!=='image/png'||isset($payload['_core_action_files']))throw new RuntimeException('Authorized file payload missing.');
                $bytes=base64_decode($file['base64'],true);
                if(!$bytes||!hash_equals($file['checksum'],hash('sha256',$bytes)))throw new RuntimeException('Invalid fixture checksum.');
                return ['status'=>'completed','data'=>['Accepted'=>true],'action_artifacts'=>['test-label'=>['mime'=>'application/zpl','base64'=>base64_encode('^XA^FDTEST^FS^XZ')]]];
            case 'create_document':
                return ['status'=>'completed','external_id'=>'ACCEPT-ORIGINAL-'.$payload['record_id'],'files'=>['ubl'=>$ubl]];
            case 'import_documents':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-INCOMING-'.($cursor===''?'1':'2'),'document_number'=>'ACCEPT-INVOICE-'.($cursor===''?'1':'2'),'kind'=>'e_invoice','issued_on'=>date('Y-m-d'),'gross_amount'=>'20.00','currency'=>'TRY','artifacts'=>['ubl'=>$ubl]]],'next_cursor'=>$cursor===''?'incoming-next':''];
            case 'dispute_document':
                return ['status'=>'pending','reference'=>'ACCEPT-DISPUTE'];
            case 'document_exchange_status':
                return ['status'=>'completed','reference'=>$payload['provider_reference']];
            case 'create_return_document':
                $r=$payload['return'];
                return ['status'=>'completed','reference'=>'ACCEPT-RETURN-REMOTE-'.$r['id'],'artifacts'=>['ubl'=>$ubl],
                    'return_document'=>['document_number'=>'ACCEPT-RETURN-INVOICE','original_document_number'=>$r['original_document'],'original_reference'=>$r['original_document'],'issued_on'=>date('Y-m-d'),'gross_amount'=>(string)$r['refund_amount'],'currency'=>'TRY']];
            case 'deliver_invoice':
                if($payload['document']['order_reference']!=='ACCEPT-ORDER'||!hash_equals($payload['artifact']['checksum'],hash('sha256',base64_decode($payload['artifact']['base64'],true))))throw new RuntimeException('Incorrect document delivery payload.');
                return ['status'=>'completed','reference'=>'ACCEPT-DELIVER-INVOICE'];
            case 'discover_categories':
                $first=$cursor!=='category-next';
                $schema=['product_fields'=>['origin'=>['label'=>'Fixture origin','type'=>'select','options'=>$cursor==='category-revision'?['de'=>'DE']:['tr'=>'TR','de'=>'DE']]]];
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-CAT-'.($first?'1':'2'),'name'=>'Acceptance category '.($first?'1':'2'),'category_schema'=>$schema]],'next_cursor'=>$cursor===''?'category-next':''];
            case 'publish_product':
                if(($payload['provider_category']['external_id']??null)!=='ACCEPT-CAT-1'||($payload['provider_product_fields']['origin']??null)!=='de')throw new RuntimeException('Category payload mismatch.');
                return ['status'=>'published','external_id'=>'ACCEPT-DYNAMIC-PRODUCT'];
            case 'discover_brands':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-BRAND','name'=>'Acceptance brand']]];
            case 'import_questions':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-QUESTION','question'=>'Acceptance question','status'=>'open']]];
            case 'answer_question':
                return ['status'=>'completed','external_id'=>$payload['external_id'],'question_status'=>'answered'];
            case 'import_campaigns':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-CAMPAIGN','name'=>'Acceptance campaign','status'=>'active','start'=>date('Y-m-d'),'end'=>date('Y-m-d',time()+86400)]]];
            case 'import_products':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-PRODUCT','sku'=>'ACCEPT-SKU','name'=>'Acceptance product','price'=>'20.00']]];
            case 'import_orders':
                if(in_array($cursor,['multi-initial','multi-revision'],true)){
                    $sku='ACCEPT-PARTIAL-SKU';$removed='ACCEPT-SKU';
                    $lines=[['sku'=>$sku,'quantity'=>1,'price'=>'20.00','vat_rate'=>'20'],['sku'=>$sku,'quantity'=>1,'price'=>'21.00','vat_rate'=>'10'],['sku'=>$removed,'quantity'=>1,'price'=>'20.00','vat_rate'=>'20']];
                    $packages=[['id'=>'whole','status'=>'active','lines'=>[['sku'=>$sku,'quantity'=>2],['sku'=>$removed,'quantity'=>1]]]];
                    if($cursor==='multi-revision')$packages=[['id'=>'whole','status'=>'superseded'],['id'=>'kept','parent_id'=>'whole','status'=>'active','lines'=>[['sku'=>$sku,'quantity'=>1]]],['id'=>'removed','parent_id'=>'whole','status'=>'cancelled','lines'=>[['sku'=>$sku,'quantity'=>1],['sku'=>$removed,'quantity'=>1]]]];
                    $provider=['packages'=>$packages];
                    if($cursor==='multi-revision')$provider['pending_revision']=['reference'=>'MULTI-REVISION','discount'=>'1.00','commission'=>'2.00','shipping_cost'=>'0.00','other_cost'=>'0.00','remaining_terms'=>[['sku'=>$sku,'price'=>'21.00','vat_rate'=>'10','quantity'=>1]]];
                    return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-MULTI-ORDER','status'=>'pending','lines'=>$lines,'details'=>['reservation_minutes'=>'10'],'provider_order'=>$provider]]];
                }
                if(in_array($cursor,['pending-initial','pending-revision','pending-paid','expiry-initial','expiry-revision'],true)){
                    $paid=$cursor==='pending-paid';$revised=str_ends_with($cursor,'-revision');$expiry=str_starts_with($cursor,'expiry-');
                    $sku='ACCEPT-PARTIAL-SKU';$quantity=$paid?1:2;
                    $lines=[['sku'=>$sku,'quantity'=>$quantity,'price'=>'20.00','vat_rate'=>'20']];
                    $packages=$revised?[['id'=>'root','status'=>'superseded'],['id'=>'keep','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>$sku,'quantity'=>1]]],['id'=>'cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>$sku,'quantity'=>1]]]]:[['id'=>$paid?'keep':'root','status'=>'active','lines'=>[['sku'=>$sku,'quantity'=>$quantity]]]];
                    $provider=['packages'=>$packages];
                    if($revised)$provider['pending_revision']=['reference'=>$expiry?'EXPIRY-REVISION':'PENDING-REVISION','discount'=>'1.00','commission'=>'2.00','shipping_cost'=>'0.00','other_cost'=>'0.00'];
                    $details=$paid?['discount'=>'1.00','commission'=>'2.00']:['reservation_minutes'=>'10'];
                    return ['status'=>'completed','records'=>[['external_id'=>$expiry?'ACCEPT-EXPIRY-ORDER':'ACCEPT-PENDING-ORDER','status'=>$paid?'paid':'pending','lines'=>$lines,'details'=>$details,'provider_order'=>$provider]]];
                }
                if(in_array($cursor,['partial-initial','partial-cancel'],true)){
                    $lines=[['sku'=>'ACCEPT-PARTIAL-SKU','quantity'=>2,'price'=>'20.00','vat_rate'=>'20']];
                    $packages=$cursor==='partial-initial'?[['id'=>'root','status'=>'active','lines'=>[['sku'=>'ACCEPT-PARTIAL-SKU','quantity'=>2]]]]:[['id'=>'root','status'=>'superseded'],['id'=>'child-active','parent_id'=>'root','status'=>'active','lines'=>[['sku'=>'ACCEPT-PARTIAL-SKU','quantity'=>1]]],['id'=>'child-cancel','parent_id'=>'root','status'=>'cancelled','lines'=>[['sku'=>'ACCEPT-PARTIAL-SKU','quantity'=>1]]]];
                    $provider=['payment_method'=>'card','packages'=>$packages];
                    if($cursor==='partial-cancel')$provider['cancellations']=[['id'=>'claim-fixture','package_id'=>'child-cancel','sku'=>'ACCEPT-PARTIAL-SKU','quantity'=>1,'refund_reference'=>'ACCEPT-PARTIAL-REFUND','refund_amount'=>'20.00']];
                    return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-PARTIAL-ORDER','status'=>'paid','lines'=>$lines,'provider_order'=>$provider]]];
                }
                $cancel=in_array($cursor,['cancel-pending','cancelled'],true);
                $state=$cursor==='paid'?'paid':($cursor==='cancelled'?'cancelled':'pending');
                return ['status'=>'completed','records'=>[['external_id'=>$cancel?'ACCEPT-CANCEL-ORDER':'ACCEPT-IMPORT-ORDER','status'=>$state,'lines'=>[['sku'=>'ACCEPT-SKU','quantity'=>1,'price'=>'20.00','vat_rate'=>'20']]]]];
            case 'import_returns':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-MARKET-RETURN','order_external_id'=>'ACCEPT-IMPORT-ORDER','sku'=>'ACCEPT-SKU','quantity'=>1,'reason'=>'withdrawal','status'=>'refunded','refund_amount'=>'20.00','refund_reference'=>'EXTERNAL-TEST-REFUND']]];
            case 'import_settlements':
                return ['status'=>'completed','records'=>[['external_id'=>'ACCEPT-SETTLEMENT','order_external_id'=>'ACCEPT-IMPORT-ORDER','expected_amount'=>'18.00','due_date'=>date('Y-m-d'),'status'=>'settled','receipts'=>[['reference'=>'ACCEPT-RECEIPT','amount'=>'18.00','paid_on'=>date('Y-m-d')]]]]];
            case 'create_partial_shipment':
                if(count($payload['items'])!==1||(int)$payload['items'][0]['shipment_quantity']!==1)throw new RuntimeException('Incorrect partial quantity.');
                return ['status'=>'completed','external_id'=>'ACCEPT-PART-'.$payload['record_id'],'tracking_number'=>'ACCEPT-PART-TRACK','files'=>['label_zpl'=>base64_encode('^XA^FDTEST^FS^XZ')]];
            case 'create_return_shipment':
                if((int)$payload['return_request']['quantity']!==1)throw new RuntimeException('Incorrect return quantity.');
                return ['status'=>'completed','external_id'=>'ACCEPT-RETURN-'.$payload['record_id'],'tracking_number'=>'ACCEPT-RETURN-TRACK'];
            case 'create_shipment':
                return ['status'=>'completed','external_id'=>'ACCEPT-FULL-'.$payload['record_id'],'tracking_number'=>'ACCEPT-FULL-TRACK','metrics'=>['accept_billed'=>'10.00','accept_balance'=>'-5.00']];
            case 'partial_shipment_status':
            case 'return_shipment_status':
            case 'shipment_status':
                $at=gmdate('Y-m-d\TH:i:s\Z');
                return ['status'=>'delivered','shipping_observation'=>['external_id'=>$payload['external_id'],'delivered_at'=>$at,
                    'events'=>[['reference'=>'CUSTODY-'.$payload['record_id'],'occurred_at'=>gmdate('Y-m-d\TH:i:s\Z',time()-30),'status'=>'handed_over','description'=>'Acceptance custody']],
                    'charge'=>['kind'=>'billed','gross_amount'=>'35.00','currency'=>'TRY','invoice_reference'=>'ACCEPT-CARRIER-'.$payload['external_id'],'billed_on'=>date('Y-m-d')]]];
            case 'shipping_quote':
                return ['status'=>'completed','quote'=>['reference'=>'ACCEPT-QUOTE','gross_amount'=>'74.50','currency'=>'TRY','valid_until'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600)]];
            case 'cancel_partial_shipment':
            case 'cancel_shipment':
            case 'cancel_return_shipment':
                return ['status'=>'cancelled'];
        }
        throw new RuntimeException('Unsupported acceptance operation: '.$operation);
    }
};
