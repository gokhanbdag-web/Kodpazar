<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class StockThresholds
{
    public function __construct(private Database $db) {}

    public function crossing(int $tenant,int $variant,int $warehouse,int $before,int $after,?int $oldMinimum=null): void
    {
        $minimum=(int)($this->db->one('SELECT minimum_stock FROM inventory_policies WHERE tenant_id=? AND variant_id=? AND warehouse_id=?',[$tenant,$variant,$warehouse])['minimum_stock']??0);
        $oldMinimum=$oldMinimum??$minimum;
        if($minimum>0&&($oldMinimum===0||$before>$oldMinimum)&&$after<=$minimum)
            (new Events($this->db))->emit($tenant,'stock.low',['variant_id'=>$variant,'warehouse_id'=>$warehouse,'available'=>$after,'minimum'=>$minimum]);
    }
}
