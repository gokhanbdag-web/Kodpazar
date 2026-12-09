<?php
declare(strict_types=1);
namespace KodPazar\Core;
final class Installer {
    public function install(array $input): void {
        $lock=fopen(Config::directory().'/install.lock','c'); if(!$lock||!flock($lock,LOCK_EX)) throw new \RuntimeException('Kurulum kilidi alınamadı.');
        try {
            if(Config::read()!==null) throw new HttpError(409,'Sistem zaten kurulu.');
            foreach(['mode','host','database','username','email','admin_password'] as $field){
                if(!is_string($input[$field]??null)||trim($input[$field])==='')throw new \InvalidArgumentException('Eksik veya geçersiz kurulum alanı.');
            }
            foreach(['company','db_password'] as $field){
                if(isset($input[$field])&&!is_string($input[$field]))throw new \InvalidArgumentException('Geçersiz kurulum alanı.');
            }
            $rawPort=$input['port']??3306;
            if((!is_int($rawPort)&&!is_string($rawPort))||filter_var($rawPort,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]])===false)throw new \InvalidArgumentException('Geçersiz veritabanı portu.');
            $mode=Mode::validate($input['mode']);
            $email=filter_var($input['email']??'',FILTER_VALIDATE_EMAIL); $pass=(string)($input['admin_password']??'');
            if(!$email||strlen($pass)<12||strlen($pass)>72) throw new \InvalidArgumentException('Geçerli e-posta ve 12–72 baytlık parola girin.');
            $company=trim((string)($input['company']??'')); if($mode===Mode::PERSONAL && ($company===''||strlen($company)>180)) throw new \InvalidArgumentException('Firma adı zorunlu.');
            foreach(['pdo_mysql','sodium','zip'] as $ext) if(!extension_loaded($ext)) throw new \RuntimeException('Gerekli PHP uzantısı: '.$ext);
            $config=['mode'=>$mode,'host'=>trim((string)$input['host']),'port'=>(int)$rawPort,'database'=>trim((string)$input['database']),'username'=>(string)$input['username'],'password'=>(string)($input['db_password']??''),'key'=>base64_encode(random_bytes(32))];
            if($mode===Mode::SAAS){$choice=$input['packages_enabled']??'1';if(!in_array($choice,['0','1'],true))throw new \InvalidArgumentException('Paket yönetimi seçimi geçersiz.');$config['packages_enabled']=$choice==='1';}
            $db=new Database($config);
            $existing=$db->all('SHOW TABLES'); if($existing) throw new \InvalidArgumentException('Kurulum için boş bir veritabanı kullanın.');
            foreach(['core.sql',...($mode===Mode::SAAS?['saas.sql']:[])] as $file) {
                foreach(explode(';',(string)file_get_contents(KP_ROOT.'/db/'.$file)) as $statement) if(trim($statement)!=='') $db->pdo->exec($statement);
            }
            $db->transaction(function() use($db,$mode,$company,$email,$pass) {
                $tenant=null;
                if($mode===Mode::PERSONAL) { $db->execute('INSERT INTO tenants(name) VALUES(?)',[$company]); $tenant=$db->id(); }
                $db->execute('INSERT INTO users(tenant_id,email,password_hash,role) VALUES(?,?,?,?)',[$tenant,$email,password_hash($pass,PASSWORD_DEFAULT),$mode===Mode::SAAS?'platform_admin':'owner']);
                $db->execute('INSERT INTO schema_versions(version) VALUES(?)',['1.0.0']);
            });
            (new Migrations($db,$mode))->apply();
            if(Mode::saas($config)&&!Mode::packages($config))$db->execute('UPDATE registration_settings SET enabled=1 WHERE id=1');
            Config::write($config);
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
}
