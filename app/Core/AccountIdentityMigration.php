<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** Keep stable actor IDs and let MySQL retarget existing foreign keys during the rename. */
final class AccountIdentityMigration
{
    public function __construct(private Database $db) {}

    private function table(string $table): bool
    {
        return $this->db->one('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])!==null;
    }

    public function apply(): void
    {
        if(!$this->table('account_identities')){
            if(!$this->table('users'))throw new \RuntimeException('Legacy identity table missing.');
            $this->db->pdo->exec('RENAME TABLE users TO account_identities');
        }
        $this->db->pdo->exec('CREATE TABLE IF NOT EXISTS users (user_id BIGINT UNSIGNED PRIMARY KEY,password_hash VARCHAR(255) NOT NULL,FOREIGN KEY(user_id) REFERENCES account_identities(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $legacy=$this->db->one("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='account_identities' AND COLUMN_NAME='password_hash'");
        if($legacy){
            $this->db->transaction(function(){
                $this->db->execute("INSERT INTO users(user_id,password_hash) SELECT i.id,i.password_hash FROM account_identities i LEFT JOIN users u ON u.user_id=i.id WHERE i.role='owner' AND i.password_hash<>'' AND u.user_id IS NULL");
                $this->verify();
            });
            $this->db->pdo->exec('ALTER TABLE account_identities DROP COLUMN password_hash');
        }
        $this->verify();
    }

    private function verify(): void
    {
        $invalid=$this->db->one("SELECT i.id FROM account_identities i LEFT JOIN users u ON u.user_id=i.id LEFT JOIN platform_admins a ON a.user_id=i.id LEFT JOIN personnel_users p ON p.user_id=i.id WHERE NOT ((i.role='owner' AND i.tenant_id IS NOT NULL AND u.user_id IS NOT NULL AND u.password_hash<>'' AND a.user_id IS NULL AND p.user_id IS NULL) OR (i.role='staff' AND i.tenant_id IS NOT NULL AND p.user_id IS NOT NULL AND p.password_hash<>'' AND u.user_id IS NULL AND a.user_id IS NULL) OR (i.role='platform_admin' AND i.tenant_id IS NULL AND a.user_id IS NOT NULL AND a.password_hash<>'' AND u.user_id IS NULL AND p.user_id IS NULL)) LIMIT 1");
        if($invalid)throw new \RuntimeException('Account migration found an invalid or incomplete principal.');
    }
}
