<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class FulfillmentFiles
{
    private const TYPES=[
        'document'=>['pdf'=>'application/pdf','ubl'=>'application/xml'],
        'shipment'=>['label_pdf'=>'application/pdf','label_png'=>'image/png','label_zpl'=>'application/x-zpl'],'return_shipment'=>['label_pdf'=>'application/pdf','label_png'=>'image/png','label_zpl'=>'application/x-zpl'],'partial_shipment'=>['label_pdf'=>'application/pdf','label_png'=>'image/png','label_zpl'=>'application/x-zpl'],
    ];

    public function __construct(private Database $db,private Registry $registry) {}

    public static function decode(string $mime,string $encoded): string
    {
        if(strlen($encoded)>2800000)throw new \InvalidArgumentException('Belge boyutu sınırı aşıldı.');
        $content=base64_decode($encoded,true);
        if($content===false||strlen($content)<1||strlen($content)>2097152)throw new \InvalidArgumentException('Geçersiz belge boyutu.');
        if($mime==='application/pdf'&&!str_starts_with($content,'%PDF-'))throw new \InvalidArgumentException('Geçersiz PDF.');
        if($mime==='image/png'){
            $image=@getimagesizefromstring($content);
            if(!$image||$image['mime']!=='image/png'||$image[0]*$image[1]>25000000)throw new \InvalidArgumentException('Geçersiz barkod görseli.');
        }
        if($mime==='application/x-zpl'&&(!str_starts_with(trim($content),'^XA')||!str_ends_with(trim($content),'^XZ')||preg_match('/[^\x09\x0a\x0d\x20-\x7e]/',$content)))throw new \InvalidArgumentException('Geçersiz ZPL etiketi.');
        if($mime==='application/xml'){
            if(preg_match('/<!DOCTYPE|<!ENTITY/i',$content))throw new \InvalidArgumentException('Güvensiz XML.');
            $doc=new \DOMDocument();
            if(!@$doc->loadXML($content,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)||$doc->doctype!==null||!$doc->documentElement||!in_array($doc->documentElement->localName,['Invoice','DespatchAdvice','CreditNote'],true))throw new \InvalidArgumentException('Geçersiz UBL belgesi.');
        }
        return $content;
    }

    public function record(array $job,array $payload,array $result): void
    {
        if(!array_key_exists('files',$result))return;
        $type=in_array($job['operation'],['create_document','document_status','cancel_document'],true)?'document':(in_array($job['operation'],['create_shipment','shipment_status','cancel_shipment'],true)?'shipment':null);
        if(in_array($job['operation'],ReturnShipments::OPERATIONS,true))$type='return_shipment';
        if(in_array($job['operation'],PartialShipments::OPERATIONS,true))$type='partial_shipment';
        if(!$type||!is_array($result['files'])||count($result['files'])>3||!$this->db->pdo->inTransaction())throw new \RuntimeException('Unexpected fulfillment files.');
        $table=['document'=>'documents','shipment'=>'shipments','return_shipment'=>'return_shipments','partial_shipment'=>'partial_shipments'][$type];
        if(!$this->db->one("SELECT id FROM $table WHERE tenant_id=? AND connection_id=? AND id=?",[$job['tenant_id'],$job['connection_id'],$payload['record_id']]))throw new \RuntimeException('Fulfillment record missing.');
        foreach($result['files'] as $kind=>$encoded){
            $mime=self::TYPES[$type][$kind]??null;
            if(!$mime||!is_string($encoded))throw new \InvalidArgumentException('Desteklenmeyen belge tipi.');
            $bytes=self::decode($mime,$encoded);
            $this->db->execute('INSERT IGNORE INTO fulfillment_files(tenant_id,connection_id,record_type,record_id,kind,mime,checksum,content) VALUES(?,?,?,?,?,?,?,?)',[$job['tenant_id'],$job['connection_id'],$type,$payload['record_id'],$kind,$mime,hash('sha256',$bytes),$bytes]);
        }
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT f.id,f.record_type,f.record_id,f.kind,f.created_at FROM fulfillment_files f JOIN connections c ON c.tenant_id=f.tenant_id AND c.id=f.connection_id WHERE f.tenant_id=? AND c.module_id=? AND c.active=1 ORDER BY f.id DESC LIMIT 500',[$tenant,$module]);
    }

    public function read(int $tenant,string $module,int $id): array
    {
        $this->registry->require($tenant,$module);
        $row=$this->db->one('SELECT f.kind,f.mime,f.content FROM fulfillment_files f JOIN connections c ON c.tenant_id=f.tenant_id AND c.id=f.connection_id WHERE f.tenant_id=? AND c.module_id=? AND c.active=1 AND f.id=?',[$tenant,$module,$id]);
        if(!$row)throw new HttpError(404,'Dosya bulunamadı.');
        return $row;
    }

    public function download(int $tenant,string $module,int $id): void
    {
        $file=$this->read($tenant,$module,$id);
        $extension=['application/pdf'=>'pdf','application/xml'=>'xml','image/png'=>'png','application/x-zpl'=>'zpl'][$file['mime']];
        header('Content-Type: '.$file['mime']);
        header('Content-Disposition: attachment; filename="kodpazar-'.$file['kind'].'-'.$id.'.'.$extension.'"');
        header('Content-Length: '.strlen($file['content']));
        echo $file['content'];
    }
}
