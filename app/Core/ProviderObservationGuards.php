<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** Only these Core-owned triggers may be reconstructed by the backup service. */
final class ProviderObservationGuards
{
    private const TABLE='provider_order_observations';
    private const VERSION='3.69.0-core';
    private const GUARDS=['kp_provider_observation_update'=>'UPDATE','kp_provider_observation_delete'=>'DELETE'];
    private const STATEMENT="SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Provider observation is append-only'";

    public function __construct(private Database $db){}

    public function required(): bool
    {
        return $this->db->one('SELECT version FROM schema_versions WHERE version=?',[self::VERSION])!==null;
    }

    private static function statement(string $value): string
    {
        return strtolower(trim((string)preg_replace('/\s+/',' ',$value)));
    }

    private function validate(array $row): void
    {
        $event=self::GUARDS[$row['Trigger']]??null;
        if($event===null||$row['Table']!==self::TABLE||$row['Timing']!=='BEFORE'||$row['Event']!==$event||self::statement($row['Statement'])!==self::statement(self::STATEMENT))throw new \RuntimeException('Unknown or modified database trigger.');
    }

    public function install(): void
    {
        $existing=array_column($this->db->all('SHOW TRIGGERS'),null,'Trigger');
        foreach(self::GUARDS as $name=>$event){
            if(isset($existing[$name])){$this->validate($existing[$name]);continue;}
            $this->db->pdo->exec('CREATE TRIGGER '.$name.' BEFORE '.$event.' ON '.self::TABLE.' FOR EACH ROW '.self::STATEMENT);
        }
    }

    public function verifyBackup(): void
    {
        $rows=$this->db->all('SHOW TRIGGERS');
        $required=$this->required();$seen=[];
        foreach($rows as $row){
            if(!$required)throw new \RuntimeException('Custom triggers require a separate database backup.');
            $this->validate($row);$seen[$row['Trigger']]=true;
        }
        if($required&&count($seen)!==count(self::GUARDS))throw new \RuntimeException('Observation database guards missing.');
    }
}
