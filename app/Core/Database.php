<?php
declare(strict_types=1);
namespace KodPazar\Core;
use PDO;
final class Database {
    public PDO $pdo;
    public function __construct(array $config) {
        foreach (['host','database'] as $k) if (!preg_match('/^[A-Za-z0-9_.:-]+$/D', (string)$config[$k])) throw new \InvalidArgumentException('Geçersiz veritabanı adresi veya adı.');
        $port = (int)($config['port'] ?? 3306);
        if ($port < 1 || $port > 65535) throw new \InvalidArgumentException('Geçersiz port.');
        $this->pdo = new PDO('mysql:host='.$config['host'].';port='.$port.';dbname='.$config['database'].';charset=utf8mb4', $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    }
    public function execute(string $sql, array $params=[]): \PDOStatement { $stmt=$this->pdo->prepare($sql); $stmt->execute($params); return $stmt; }
    public function one(string $sql, array $params=[]): ?array { return $this->execute($sql,$params)->fetch() ?: null; }
    public function all(string $sql,array $params=[]): array { return $this->execute($sql,$params)->fetchAll(); }
    public function id(): int { return (int)$this->pdo->lastInsertId(); }
    /** Bound waits on database locks during an exclusive schema upgrade, not total backup duration. */
    public function boundSchemaLockWait(): void {
        $this->pdo->exec('SET SESSION lock_wait_timeout=10, SESSION innodb_lock_wait_timeout=10');
    }
    private int $savepointCounter=0;
    public function transaction(callable $action) {
        if($this->pdo->inTransaction()){
            $savepoint='kp_'.(++$this->savepointCounter);
            $this->pdo->exec('SAVEPOINT '.$savepoint);
            try{$result=$action();$this->pdo->exec('RELEASE SAVEPOINT '.$savepoint);return $result;}
            catch(\Throwable $e){if($this->pdo->inTransaction()){$this->pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint);$this->pdo->exec('RELEASE SAVEPOINT '.$savepoint);}throw $e;}
        }
        $this->pdo->beginTransaction();
        try{$result=$action();$this->pdo->commit();return $result;}
        catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
