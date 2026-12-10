<?php if(!defined('KP_ROOT')){http_response_code(404);exit;} use KodPazar\Http\View as V;?>
<?php if(!empty($filterWarehouses)):?><?=V::options('warehouse_id','Depo',$filterWarehouses,$_GET['warehouse_id']??null,true)?><?php endif;?>
<?php if(!empty($filterStores)):?><?=V::options('connection_id','Mağaza',$filterStores,$_GET['connection_id']??null,true)?><?php endif;?>
