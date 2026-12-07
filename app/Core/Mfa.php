<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Mfa
{
    public function __construct(private Database $db,private string $key) {}

    public function enabled(int $user): bool
    {
        return $this->db->one('SELECT user_id FROM user_mfa WHERE user_id=?',[$user])!==null;
    }

    private function verifyPassword(int $user,string $password): array
    {
        $row=$this->db->one('SELECT * FROM users WHERE id=? AND active=1 FOR UPDATE',[$user]);
        if(!$row||!password_verify($password,$row['password_hash']))throw new HttpError(403,'Mevcut parola hatalı.');
        return $row;
    }

    public function enable(int $user,string $password,string $secret,string $code): array
    {
        return $this->db->transaction(function()use($user,$password,$secret,$code){
            $row=$this->verifyPassword($user,$password);
            if($this->enabled($user))throw new HttpError(409,'İki adımlı doğrulama zaten etkin.');
            $counter=Totp::match($secret,$code,time());
            if($counter===null)throw new HttpError(422,'Doğrulama kodu hatalı.');
            $this->db->execute('INSERT INTO user_mfa(user_id,secret,last_counter) VALUES(?,?,?)',[$user,Security::encrypt($secret,$this->key),$counter]);
            $codes=[];
            for($i=0;$i<10;$i++){
                $code=bin2hex(random_bytes(10));$codes[]=$code;
                $this->db->execute('INSERT INTO mfa_recovery_codes(user_id,code_hash) VALUES(?,?)',[$user,hash('sha256',$code)]);
            }
            // Changing the password hash invalidates every earlier authenticated session.
            $this->db->execute('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$user]);
            return $codes;
        });
    }

    public function verify(int $user,string $code): bool
    {
        return $this->db->transaction(function()use($user,$code){
            $mfa=$this->db->one('SELECT * FROM user_mfa WHERE user_id=? FOR UPDATE',[$user]);
            if(!$mfa)return true;
            $code=strtolower(trim($code));
            if(preg_match('/^[a-f0-9]{20}$/D',$code)){
                return $this->db->execute('DELETE FROM mfa_recovery_codes WHERE user_id=? AND code_hash=?',[$user,hash('sha256',$code)])->rowCount()===1;
            }
            $counter=Totp::match(Security::decrypt($mfa['secret'],$this->key),$code,time(),(int)$mfa['last_counter']);
            if($counter===null)return false;
            $this->db->execute('UPDATE user_mfa SET last_counter=? WHERE user_id=?',[$counter,$user]);
            return true;
        });
    }

    public function disable(int $user,string $password,string $code): void
    {
        $this->db->transaction(function()use($user,$password,$code){
            $this->verifyPassword($user,$password);
            if(!$this->enabled($user)||!$this->verify($user,$code))throw new HttpError(403,'Doğrulama kodu hatalı.');
            $this->db->execute('DELETE FROM mfa_recovery_codes WHERE user_id=?',[$user]);
            $this->db->execute('DELETE FROM user_mfa WHERE user_id=?',[$user]);
            $this->db->execute('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$user]);
        });
    }
}
