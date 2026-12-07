<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class SubscriptionInvoices
{
    public function __construct(private Database $db) {}

    public function attach(int $payment,string $number,string $date,string $path): void
    {
        $number=trim($number);
        $day=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if($number===''||strlen($number)>100||!$day||$day->format('Y-m-d')!==$date||!is_file($path)||filesize($path)>2097152)throw new \InvalidArgumentException('Geçerli fatura numarası, tarih ve en fazla 2 MB PDF gerekli.');
        $bytes=FulfillmentFiles::decode('application/pdf',base64_encode((string)file_get_contents($path)));
        $this->db->transaction(function()use($payment,$number,$date,$bytes){
            $row=$this->db->one("SELECT tenant_id FROM subscription_payments WHERE id=? AND status='confirmed' FOR UPDATE",[$payment]);
            if(!$row)throw new HttpError(409,'Yalnız doğrulanmış ödemeye fatura eklenebilir.');
            $this->db->execute('INSERT INTO subscription_invoices(payment_id,tenant_id,invoice_number,issue_date,pdf) VALUES(?,?,?,?,?)',[$payment,$row['tenant_id'],$number,$date,$bytes]);
        });
    }

    public function read(?int $tenant,int $id): array
    {
        $sql='SELECT id,pdf FROM subscription_invoices WHERE id=?';
        $args=[$id];
        if($tenant!==null){$sql.=' AND tenant_id=?';$args[]=$tenant;}
        $row=$this->db->one($sql,$args);
        if(!$row)throw new HttpError(404,'Fatura bulunamadı.');
        return $row;
    }

    public function download(?int $tenant,int $id): void
    {
        $row=$this->read($tenant,$id);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="kodpazar-fatura-'.$id.'.pdf"');
        header('Content-Length: '.strlen($row['pdf']));
        echo $row['pdf'];
    }
}
