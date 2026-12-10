<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError};

final class CompanyProfile
{
    public const FIELDS = [
        'legal_name'=>['Ticari unvan',180], 'tax_number'=>['Vergi / kimlik numarası',32],
        'tax_office'=>['Vergi dairesi',120], 'email'=>['E-posta',190], 'phone'=>['Telefon',60],
        'address'=>['Adres',1000], 'city'=>['İl',120], 'district'=>['İlçe',120],
        'postcode'=>['Posta kodu',20], 'country'=>['Ülke kodu',2],
    ];

    public function __construct(private Database $db) {}

    public function read(int $tenant): array
    {
        $row=$this->db->one('SELECT t.name,p.* FROM tenants t LEFT JOIN company_profiles p ON p.tenant_id=t.id WHERE t.id=?',[$tenant]);
        if(!$row)throw new HttpError(404,'Firma bulunamadı.');
        $row['country']=$row['country']??'TR';
        return $row;
    }

    public function save(int $tenant,array $input,?int $actor=null): void
    {
        $name=trim((string)($input['name']??''));
        if($name===''||strlen($name)>180)throw new \InvalidArgumentException('Firma adı zorunlu.');
        $values=[];
        foreach(self::FIELDS as $key=>[$label,$limit]){
            $value=trim((string)($input[$key]??($key==='country'?'TR':'')));
            if(strlen($value)>$limit)throw new \InvalidArgumentException($label.' çok uzun.');
            $values[$key]=$value;
        }
        if($values['email']!==''&&!filter_var($values['email'],FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Geçersiz e-posta.');
        $values['country']=strtoupper($values['country']);
        if(!preg_match('/^[A-Z]{2}$/D',$values['country']))throw new \InvalidArgumentException('Ülke kodu iki harf olmalıdır.');
        $this->db->transaction(function()use($tenant,$name,$values,$actor){
            if(!$this->db->one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant]))throw new HttpError(404,'Firma bulunamadı.');
            $before=$this->read($tenant);
            $this->db->execute('UPDATE tenants SET name=? WHERE id=?',[$name,$tenant]);
            $keys=array_keys($values);
            $updates=array_map(static fn($key)=>$key.'=VALUES('.$key.')',$keys);
            $this->db->execute('INSERT INTO company_profiles(tenant_id,'.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys)+1,'?')).') ON DUPLICATE KEY UPDATE '.implode(',',$updates),[$tenant,...array_values($values)]);
            \KodPazar\Core\AuditChanges::record($this->db,$tenant,$actor,'company',$tenant,$before,$this->read($tenant));
        });
    }
}
