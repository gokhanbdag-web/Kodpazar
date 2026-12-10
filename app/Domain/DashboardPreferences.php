<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class DashboardPreferences
{
    public function __construct(private Database $db) {}

    public function read(int $tenant,int $user): array
    {
        $row=$this->db->one('SELECT preferences FROM dashboard_preferences WHERE tenant_id=? AND user_id=?',[$tenant,$user]);
        return $row?json_decode($row['preferences'],true,512,JSON_THROW_ON_ERROR):[];
    }

    public function save(int $tenant,int $user,array $allowed,array $order,array $hidden,array $widths=[]): void
    {
        $preferences=self::normalize($allowed,$order,$hidden,$widths);
        $this->db->execute('INSERT INTO dashboard_preferences(tenant_id,user_id,preferences) VALUES(?,?,?) ON DUPLICATE KEY UPDATE preferences=VALUES(preferences)',[$tenant,$user,json_encode($preferences,JSON_THROW_ON_ERROR)]);
    }

    public static function normalize(array $allowed,array $order,array $hidden,array $widths=[]): array
    {
        $order=array_values(array_filter($order,'is_string'));$hidden=array_values(array_filter($hidden,'is_string'));
        $preferences=[
            'order'=>array_values(array_unique(array_intersect($order,$allowed))),
            'hidden'=>array_values(array_unique(array_intersect($hidden,$allowed))),
        ];
        $valid=[];
        foreach($allowed as $id){
            if(isset($widths[$id])&&in_array($widths[$id],['4','6','12'],true))$valid[$id]=$widths[$id];
        }
        if($valid)$preferences['widths']=$valid;
        return $preferences;
    }

    public function arrange(array $modules,array $preferences): array
    {
        $ordered=[];
        $byId=array_column($modules,null,'id');
        foreach($preferences['order']??[] as $id){
            if(isset($byId[$id])){
                $ordered[]=$byId[$id];
                unset($byId[$id]);
            }
        }
        return array_merge($ordered,array_values($byId));
    }
}
