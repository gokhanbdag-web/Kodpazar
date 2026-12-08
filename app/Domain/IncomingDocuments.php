<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};
use KodPazar\Modules\Registry;

final class IncomingDocuments
{
    public function __construct(private Database $db,private Registry $registry) {}

    public function stage(array $job,array $result): void
    {
        if($job['operation']!=='import_documents')return;
        if(!$this->db->pdo->inTransaction()||($result['status']??null)!=='completed'||!is_array($result['records']??null)||count($result['records'])>20)throw new \RuntimeException('Invalid incoming document batch.');
        $tenant=(int)$job['tenant_id'];$connection=(int)$job['connection_id'];
        if(!$this->db->one("SELECT c.id FROM connections c JOIN modules m ON m.id=c.module_id AND m.type='invoice' WHERE c.tenant_id=? AND c.id=? FOR UPDATE",[$tenant,$connection]))throw new \RuntimeException('Invoice account mismatch.');
        $totalBytes=0;
        foreach($result['records'] as $record){
            if(!is_array($record))throw new \RuntimeException('Invalid document.');
            $external=self::reference($record['external_id']??null);
            $number=self::reference($record['document_number']??null);
            $kind=$record['kind']??null;
            if(!in_array($kind,['e_invoice','e_archive','e_dispatch','return_invoice'],true))throw new \RuntimeException('Invalid document kind.');
            $date=Settlements::date((string)($record['issued_on']??''));
            $amount=Money::decimal(Money::minor($record['gross_amount']??''));
            if(($record['currency']??null)!=='TRY')throw new \RuntimeException('Unsupported document currency.');
            [$ubl,$pdf]=self::artifacts($record['artifacts']??null,true);
            $totalBytes+=strlen($ubl)+strlen($pdf??'');
            if($totalBytes>10485760)throw new \RuntimeException('Incoming batch exceeds size limit.');
            $fingerprint=hash('sha256',json_encode([$number,$kind,$date,$amount,hash('sha256',$ubl),$pdf===null?null:hash('sha256',$pdf)],JSON_THROW_ON_ERROR));
            $old=$this->db->one('SELECT fingerprint FROM incoming_documents WHERE tenant_id=? AND connection_id=? AND external_id=? FOR UPDATE',[$tenant,$connection,$external]);
            if($old){if(!hash_equals($old['fingerprint'],$fingerprint))throw new \RuntimeException('Incoming document content changed; review required.');continue;}
            $this->db->execute('INSERT INTO incoming_documents(tenant_id,connection_id,external_id,kind,document_number,issued_on,gross_amount,fingerprint,ubl,pdf) VALUES(?,?,?,?,?,?,?,?,?,?)',[$tenant,$connection,$external,$kind,$number,$date,$amount,$fingerprint,$ubl,$pdf]);
        }
    }

    public static function reference($value): string
    {
        if(!is_string($value)||trim($value)===''||strlen($value)>190||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \RuntimeException('Invalid provider reference.');
        return trim($value);
    }

    public static function artifacts($artifacts,bool $required): array
    {
        if($artifacts===null&&!$required)return [null,null];
        if(!is_array($artifacts)||!is_string($artifacts['ubl']??null)||array_diff(array_keys($artifacts),['ubl','pdf']))throw new \RuntimeException('UBL archive required.');
        if(isset($artifacts['pdf'])&&!is_string($artifacts['pdf']))throw new \RuntimeException('Invalid PDF archive.');
        return [FulfillmentFiles::decode('application/xml',$artifacts['ubl']),isset($artifacts['pdf'])?FulfillmentFiles::decode('application/pdf',$artifacts['pdf']):null];
    }

    public function rows(int $tenant,string $module): array
    {
        $this->registry->require($tenant,$module);
        return $this->db->all('SELECT d.id,d.document_number,d.kind,d.issued_on,d.gross_amount,d.external_id,d.connection_id,d.pdf IS NOT NULL has_pdf,c.name account FROM incoming_documents d JOIN connections c ON c.tenant_id=d.tenant_id AND c.id=d.connection_id AND c.active=1 WHERE d.tenant_id=? AND c.module_id=? ORDER BY d.id DESC LIMIT 200',[$tenant,$module]);
    }
}
