<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\{Database,Auth,Audit,Mode,HttpError};use KodPazar\Modules\Registry;use KodPazar\Domain\{Catalog,Inventory,Orders,Publishing,Fulfillment,Reservations,Mappings};
final class OrderController extends TenantContext
{
    public function read(string $route): void
    {
        $t=$this->tenant;$db=$this->db;
        $scope=$this->user['resource_scope']??null;
        if($scope!==null){
            $service=new \KodPazar\Domain\ScopedOrders($db);
            if($route==='orders'){$bulkResult=$_SESSION['order_bulk']??null;unset($_SESSION['order_bulk']);$this->render('orders_scoped',['title'=>'Yetkili siparişler','rows'=>$service->search($t,$scope,$_GET),'warehouses'=>\KodPazar\Core\StaffResourceScope::filter($this->rows('warehouses'),$scope['ids'],'id'),'variants'=>$service->localVariants($t,$scope),'bulkResult'=>$bulkResult,'returnLines'=>[],'returns'=>(new \KodPazar\Domain\OrderReturns($db))->rows($t,$scope),'invoiceHistory'=>$this->invoiceHistory($scope)]);return;}
            if($route==='order-detail'){$id=(int)($_GET['id']??0);$service->requireOrder($t,$scope,$id);$this->render('order_detail',['title'=>'Sipariş detayı']+(new \KodPazar\Domain\OrderOperations($db))->detail($t,$id));return;}
            if($route==='returns'){$this->render('returns',['title'=>'Yetkili iade talepleri','rows'=>(new \KodPazar\Domain\ReturnRequests($db))->rows($t,$scope),'lines'=>(new \KodPazar\Domain\OrderReturns($db))->lines($t,$scope)]);return;}
            throw new HttpError(403,'Sipariş kapsamı dışında.');
        }
        switch($route){
            case 'order-detail':$this->render('order_detail',['title'=>'Sipariş detayı']+(new \KodPazar\Domain\OrderOperations($db))->detail($t,(int)($_GET['id']??0)));return;
            case 'returns':$this->render('returns',['title'=>'İade talepleri','rows'=>(new \KodPazar\Domain\ReturnRequests($db))->rows($t),'lines'=>(new \KodPazar\Domain\OrderReturns($db))->lines($t)]);return;
            case 'orders':$returns=new \KodPazar\Domain\OrderReturns($db);$bulkResult=$_SESSION['order_bulk']??null;unset($_SESSION['order_bulk']);$this->render('orders',['bulkResult'=>$bulkResult,'title'=>'Siparişler','customerOptions'=>(new \KodPazar\Domain\CustomerBook($db))->options($t),'rows'=>(new \KodPazar\Domain\OrderOperations($db))->search($t,$_GET),'variants'=>$this->variants(),'warehouses'=>$this->rows('warehouses'),'returnLines'=>$returns->lines($t),'returns'=>$returns->rows($t),'invoiceHistory'=>isset($_GET['invoice_history'])?(new \KodPazar\Domain\ReturnInvoiceRevisions($db))->history($t,ApiInput::integer($_GET['invoice_history'],'invoice_history')):[]]);return;
            default:throw new HttpError(404,'Sayfa bulunamadı.');
        }
    }

    private function invoiceHistory(?array $scope): array
    {
        if(!isset($_GET['invoice_history']))return [];
        $id=ApiInput::integer($_GET['invoice_history'],'invoice_history');
        if($scope!==null)(new \KodPazar\Domain\ScopedOrders($this->db))->requireRelated($this->tenant,$scope,'order_returns',$id);
        return (new \KodPazar\Domain\ReturnInvoiceRevisions($this->db))->history($this->tenant,$id);
    }

    public function mutate(string $route): array
    {
        $p=$_POST;$t=$this->tenant;$db=$this->db;$action=(string)($p['action']??'');
        if($route==='orders'&&$action==='create'&&!\KodPazar\Core\Permissions::cost($this->user)){
            foreach(['commission','shipping_cost','other_cost'] as $field)if(isset($p[$field])&&$p[$field]!==''&&\KodPazar\Domain\Money::minor($p[$field])!==0)throw new HttpError(403,'Maliyet kaydetme yetkisi yok.');
        }
        if(isset($this->user['resource_scope'])){
            $scope=$this->user['resource_scope'];$service=new \KodPazar\Domain\ScopedOrders($db);
            if(($route==='order-detail'&&in_array($action,['stage','note'],true))||($route==='orders'&&in_array($action,['pay','cancel'],true))){$service->requireOrder($t,$scope,(int)($p['id']??0));}
            elseif($route==='orders'&&$action==='bulk-stage'){
                foreach(\KodPazar\Domain\BulkCatalog::ids($p['ids']??[]) as $id)$service->requireOrder($t,$scope,$id);
            }elseif($route==='orders'&&$action==='create'){
                $service->validateLocalCreation($t,$scope,$p);
            }elseif($route==='orders'&&in_array($action,['return-invoice-reference','return-invoice-revision'],true)){
                $service->requireRelated($t,$scope,'order_returns',(int)($p['return_id']??0));
            }elseif($route==='returns'){
                $service->requireRelated($t,$scope,$action==='create'?'order_items':'return_requests',(int)($p[$action==='create'?'item_id':'id']??0));
            }else throw new HttpError(403,'Kapsamlı sipariş işlemi desteklenmiyor.');
        }
        if($route==='order-detail'){
            $id=(int)$p['id'];$ops=new \KodPazar\Domain\OrderOperations($db);
            if($action==='note')$ops->note($t,$id,(int)$this->user['id'],(string)$p['body']);
            elseif($action==='stage')$ops->stage($t,$id,(int)$this->user['id'],(string)$p['stage']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return ['id'=>$id];
        }
        if($route==='returns'){
            $requests=new \KodPazar\Domain\ReturnRequests($db);
            if($action==='create')$requests->create($t,ApiInput::integer($p['item_id']??null,'item_id'),ApiInput::integer($p['quantity']??null,'quantity',1,100000),(string)$p['reason'],(string)($p['description']??''),(int)$this->user['id']);
            else $requests->advance($t,(int)$p['id'],(int)$this->user['id'],$action,($p['restock']??'')==='1',(string)($p['reference']??''),isset($p['refund_amount'])?(string)$p['refund_amount']:null);
            return [];
        }
        if($route==='orders'){
            $orders=new Orders($db);
            if($action==='bulk-stage'){
                $_SESSION['order_bulk']=(new \KodPazar\Domain\OrderOperations($db))->bulkStage($t,(int)$this->user['id'],$p['ids']??[],(string)$p['stage']);
                return [];
            }
            if($action==='return-invoice-revision'){
                if(!\KodPazar\Core\Permissions::invoice($this->user,true))throw new HttpError(403,'Referans düzeltme yetkisi yok.');
                if(($p['confirmed']??'')!=='1')throw new HttpError(422,'Referans işlemini doğrulayın.');
                $expected=ApiInput::integer($p['revision_id']??null,'revision_id',0);
                (new \KodPazar\Domain\ReturnInvoiceRevisions($db))->record($t,(int)($p['return_id']??0),(int)$this->user['id'],$expected,(string)($p['revision_action']??''),(string)($p['reason']??''),$p);
                return [];
            }
            if($action==='return-invoice-reference'){
                if(!\KodPazar\Core\Permissions::invoice($this->user))throw new HttpError(403,'Referans kayıt yetkisi yok.');
                if(($p['confirmed']??'')!=='1')throw new HttpError(422,'Belgenin dışarıda düzenlendiğini doğrulayın.');
                (new \KodPazar\Domain\ReturnInvoiceReferences($db))->link($t,(int)($p['return_id']??0),(int)$this->user['id'],(string)($p['invoice_number']??''),(string)($p['original_invoice_number']??''),(string)($p['issued_on']??''));
                return [];
            }
            if($action==='return'){
                $item=ApiInput::integer($p['item_id']??null,'item_id');
                $line=$db->one('SELECT order_id FROM order_items WHERE tenant_id=? AND id=?',[$t,$item]);
                if(!$line)throw new HttpError(404,'Sipariş kalemi bulunamadı.');
                (new \KodPazar\Domain\OrderReturns($db))->record($t,(int)$line['order_id'],$item,ApiInput::integer($p['quantity']??null,'quantity',1,100000),($p['restock']??'')==='1',(string)($p['reference']??''),null,isset($p['refund_amount'])?(string)$p['refund_amount']:null,(int)$this->user['id']);
            }
            elseif(in_array($action,['pay','cancel'],true)){
                $id=ApiInput::integer($p['id']??null,'id');
                $db->transaction(function()use($db,$t,$id,$p,$action,$orders){
                    (new \KodPazar\Domain\ShipmentCoverage($db))->lock($t,$id);
                    $order=$db->one('SELECT status FROM orders WHERE tenant_id=? AND id=? FOR UPDATE',[$t,$id]);
                    if($action==='cancel'&&$order['status']==='paid'&&($p['confirmed']??'')!=='1')throw new HttpError(422,'Ödenmiş sipariş için dış iade ve fiziksel stok dönüşü doğrulanmalı.');
                    $orders->transition($t,$id,$action,(int)$this->user['id']);
                });
            }
            elseif($action==='create')$orders->recordMany($t,'manual',(string)$p['external_id'],$p['lines']??[],$p,(string)($p['status']??'pending'),(int)$this->user['id']);
            else throw new HttpError(405,'İşlem desteklenmiyor.');
            return [];
        }
        throw new HttpError(405,'İşlem desteklenmiyor.');
    }
}
