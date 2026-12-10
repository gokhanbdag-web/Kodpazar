<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class ApiTraffic
{
    public const LIMIT=120;
    public function __construct(private Database $db,private ?\Closure $clock=null) {}

    public function allow(int $token): bool
    {
        return $this->db->transaction(function()use($token){
            $minute=intdiv($this->clock===null?time():($this->clock)(),60);
            $this->db->execute('INSERT INTO api_rate_buckets(token_id,minute_bucket,requests) VALUES(?,?,0) ON DUPLICATE KEY UPDATE token_id=token_id',[$token,$minute]);
            $row=$this->db->one('SELECT minute_bucket,requests FROM api_rate_buckets WHERE token_id=? FOR UPDATE',[$token]);
            // A delayed transaction must never move a bucket backwards across a minute boundary.
            $minute=max($minute,(int)$row['minute_bucket']);
            $count=(int)$row['minute_bucket']===$minute?(int)$row['requests']:0;
            if($count>=self::LIMIT)return false;
            $this->db->execute('UPDATE api_rate_buckets SET minute_bucket=?,requests=? WHERE token_id=?',[$minute,$count+1,$token]);
            return true;
        });
    }

    public function record(array $token,string $resource,string $method,int $status): void
    {
        $this->db->execute('INSERT INTO api_request_log(tenant_id,token_id,resource,method,status_code) VALUES(?,?,?,?,?)',[$token['tenant_id'],$token['id'],$resource,$method,$status]);
    }
}
