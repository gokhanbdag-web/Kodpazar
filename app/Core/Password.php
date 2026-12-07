<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Password
{
    public function __construct(private Database $db) {}

    public function recover(string $email,string $next): void
    {
        if(strlen($next)<12||strlen($next)>72)throw new \InvalidArgumentException('Yeni parola 12–72 bayt olmalıdır.');
        $this->db->transaction(function()use($email,$next){
            $row=$this->db->one('SELECT id,tenant_id FROM users WHERE email=? AND active=1 FOR UPDATE',[trim($email)]);
            if(!$row)throw new HttpError(404,'Etkin hesap bulunamadı.');
            $this->db->execute('UPDATE users SET password_hash=? WHERE id=?',[password_hash($next,PASSWORD_DEFAULT),$row['id']]);
            $this->db->execute("INSERT INTO audit_log(tenant_id,user_id,action,detail) VALUES(?,NULL,'account.cli_recovery',?)",[$row['tenant_id'],'Account ID: '.$row['id']]);
        });
    }

    public function change(int $user, string $current, string $next): void
    {
        if (strlen($next) < 12 || strlen($next) > 72) {
            throw new \InvalidArgumentException('Yeni parola 12–72 bayt olmalıdır.');
        }
        $this->db->transaction(function () use ($user, $current, $next) {
            $row = $this->db->one('SELECT password_hash FROM users WHERE id=? AND active=1 FOR UPDATE', [$user]);
            if (!$row || !password_verify($current, $row['password_hash'])) {
                throw new HttpError(403, 'Mevcut parola hatalı.');
            }
            $this->db->execute('UPDATE users SET password_hash=? WHERE id=?', [password_hash($next, PASSWORD_DEFAULT), $user]);
        });
    }
}
