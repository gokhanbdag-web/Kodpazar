<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** Restartable index migration: DDL commits implicitly in MySQL. */
final class PerformanceIndexes
{
    private const INDEXES=[
        'orders'=>['kp_orders_status_date'=>['tenant_id','status','created_at','id']],
        'order_details'=>['kp_order_paid_date'=>['tenant_id','paid_at','order_id']],
        'order_returns'=>['kp_returns_date'=>['tenant_id','created_at','id']],
        'jobs'=>['kp_job_recovery'=>['status','claimed_at','id'],'kp_job_tenant_connection'=>['tenant_id','connection_id','status','id']],
        'audit_log'=>['kp_audit_cursor'=>['tenant_id','id'],'kp_audit_retention'=>['created_at','id']],
        'catalog_attributes'=>['kp_attribute_cursor'=>['tenant_id','id']],
        'api_request_log'=>['kp_api_log_cursor'=>['tenant_id','id']],
        'connections'=>['kp_active_connections'=>['tenant_id','active','module_id','id']],
    ];

    public function __construct(private Database $db) {}

    public function apply(): void
    {
        foreach(self::INDEXES as $table=>$indexes){
            foreach($indexes as $name=>$columns){
                $existing=$this->db->all('SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX',[$table,$name]);
                if($existing){
                    if(array_column($existing,'COLUMN_NAME')!==$columns)throw new \RuntimeException('Unexpected index definition: '.$name);
                    continue;
                }
                // All identifiers are compile-time constants, never request input.
                $this->db->pdo->exec('ALTER TABLE '.$table.' ADD INDEX '.$name.' ('.implode(',',$columns).')');
            }
        }
    }
}
