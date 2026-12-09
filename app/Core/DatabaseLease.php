<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** MySQL connection-scoped lease, independent of filesystem or web server host. */
final class DatabaseLease
{
    public function __construct(private Database $db) {}

    private function name(string $purpose): string
    {
        if(!in_array($purpose,['worker','notification','outbound'],true))throw new \InvalidArgumentException('Unknown lease.');
        $database=(string)$this->db->one('SELECT DATABASE() db')['db'];
        return 'kp:'.$purpose.':'.substr(hash('sha256',$database),0,48);
    }

    /** Return the caller's explicit busy value without waiting on another process. */
    public function run(string $purpose,callable $work,$busy)
    {
        $name=$this->name($purpose);
        if((int)($this->db->one('SELECT GET_LOCK(?,0) acquired',[$name])['acquired']??0)!==1)return $busy;
        try{return $work();}
        finally{
            if((int)($this->db->one('SELECT RELEASE_LOCK(?) released',[$name])['released']??0)!==1)
                throw new \RuntimeException('Database lease lost.');
        }
    }
}
