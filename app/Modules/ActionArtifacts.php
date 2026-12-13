<?php
declare(strict_types=1);
namespace KodPazar\Modules;

use KodPazar\Core\{Database,HttpError,Security};

final class ActionArtifacts
{
    public function __construct(private Database $db,private Registry $registry,private string $key) {}

    public function record(array $job,array $manifest,array $result): void
    {
        if(!array_key_exists('action_artifacts',$result))return;
        $definition=array_column($manifest['actions']??[],null,'operation')[$job['operation']]??null;
        $files=$result['action_artifacts'];
        if(!$definition||($result['status']??null)!=='completed'||!is_array($files)||count($files)>5)throw new \RuntimeException('Geçersiz işlem dosyaları.');
        $total=0;
        foreach($files as $name=>$file){
            if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_-]{1,39}$/D',$name)||!is_array($file)||!is_string($file['mime']??null)||!is_string($file['base64']??null)||strlen($file['base64'])>2796210||!in_array($file['mime'],$definition['artifact_mimes']??[],true))throw new \RuntimeException('Geçersiz işlem dosyası.');
            $bytes=base64_decode($file['base64'],true);
            if($bytes===false)throw new \RuntimeException('Geçersiz dosya kodlaması.');
            ActionFiles::validate($bytes,$file['mime']);
            $total+=strlen($bytes);
            if($total>ActionFiles::MAX_BYTES)throw new \RuntimeException('İşlem dosyaları çok büyük.');
            $this->db->execute('INSERT INTO module_action_artifacts(job_id,name,mime,checksum,encrypted_content,expires_at) VALUES(?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))',[$job['id'],$name,$file['mime'],hash('sha256',$bytes),Security::encrypt($bytes,$this->key)]);
        }
    }

    public function download(int $tenant,string $module,int $job,string $name): void
    {
        $this->registry->require($tenant,$module);
        $row=$this->db->one("SELECT a.*,j.connection_id,j.operation FROM module_action_artifacts a JOIN jobs j ON j.id=a.job_id JOIN connections c ON c.id=j.connection_id AND c.tenant_id=j.tenant_id WHERE j.tenant_id=? AND c.module_id=? AND c.active=1 AND j.status='done' AND a.job_id=? AND a.name=? AND a.expires_at>NOW()",[$tenant,$module,$job,$name]);
        if(!$row)throw new HttpError(404,'Dosya bulunamadı.');
        $allowed=false;
        foreach($this->registry->connections($tenant) as $connection)if((int)$connection['id']===(int)$row['connection_id']&&in_array($row['operation'],$connection['capabilities'],true))$allowed=true;
        if(!$allowed)throw new HttpError(404,'Dosya bulunamadı.');
        $bytes=Security::decrypt($row['encrypted_content'],$this->key);
        if(!hash_equals($row['checksum'],hash('sha256',$bytes)))throw new \RuntimeException('Dosya bütünlüğü bozuldu.');
        ActionFiles::validate($bytes,$row['mime']);
        $extension=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf','application/zpl'=>'zpl'][$row['mime']];
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="kodpazar-'.$job.'-'.$row['name'].'.'.$extension.'"');
        header('Content-Length: '.strlen($bytes));
        echo $bytes;
    }
}
