<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class UserProfile
{
    public function __construct(private Database $db) {}

    public function read(int $user): array
    {
        return $this->db->one('SELECT display_name,phone FROM user_profiles WHERE user_id=?',[$user])??['display_name'=>'','phone'=>''];
    }

    public function save(int $user,string $name,string $phone): void
    {
        $name=trim($name);$phone=trim($phone);
        if(strlen($name)>120||strlen($phone)>60)throw new \InvalidArgumentException('Profil alanı çok uzun.');
        $this->db->transaction(function()use($user,$name,$phone){
            if(!$this->db->one('SELECT id FROM account_identities WHERE id=? FOR UPDATE',[$user]))throw new HttpError(404,'Hesap bulunamadı.');
            if($this->db->one('SELECT user_id FROM staff_privacy_erasure WHERE user_id=?',[$user]))throw new HttpError(409,'Kimlik bilgileri temizlenmiş hesap değiştirilemez.');
            $this->db->execute('INSERT INTO user_profiles(user_id,display_name,phone) VALUES(?,?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),phone=VALUES(phone)',[$user,$name,$phone]);
        });
    }
}
