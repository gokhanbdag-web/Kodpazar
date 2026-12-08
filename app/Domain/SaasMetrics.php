<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\{Database,HttpError,Mode};

final class SaasMetrics
{
    public const LABELS=[
        'products'=>'Ürün','connections'=>'Etkin bağlantı','staff'=>'Personel',
        'warehouses'=>'Depo','variants'=>'Varyasyon','api_tokens'=>'Etkin API anahtarı',
    ];

    public function __construct(private Database $db,array $config)
    {
        if(!Mode::saas($config))throw new HttpError(404,'Sayfa bulunamadı.');
    }

    public function overview(): array
    {
        return $this->db->one("SELECT COUNT(*) firms,
            COALESCE(SUM(t.active=1),0) active_firms,
            COALESCE(SUM(t.active=1 AND p.active=1 AND s.status='active' AND (s.ends_at IS NULL OR s.ends_at>NOW())),0) active_subscriptions,
            COALESCE(SUM(t.active=1 AND p.active=1 AND s.status='trial' AND (s.ends_at IS NULL OR s.ends_at>NOW())),0) trials,
            COALESCE(SUM(s.status IN ('active','trial') AND s.ends_at<=NOW()),0) expired,
            COALESCE(SUM(s.status='suspended'),0) suspended,
            COALESCE(SUM(s.status='cancelled'),0) cancelled,
            COALESCE(SUM(CASE WHEN t.active=1 AND p.active=1 AND s.status='active'
                AND (s.ends_at IS NULL OR s.ends_at>NOW()) THEN p.monthly_price ELSE 0 END),0) list_price_monthly
            FROM tenants t LEFT JOIN subscriptions s ON s.tenant_id=t.id LEFT JOIN plans p ON p.id=s.plan_id");
    }

    public function collections(): array
    {
        $start=new \DateTimeImmutable('first day of this month 00:00:00');
        $start=$start->modify('-11 months');
        $end=$start->modify('+12 months');
        $rows=$this->db->all("SELECT DATE_FORMAT(confirmed_at,'%Y-%m') month_key,COUNT(*) payments,
            SUM(amount) amount FROM subscription_payments WHERE status='confirmed'
            AND confirmed_at>=? AND confirmed_at<? GROUP BY month_key",
            [$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]);
        $map=array_column($rows,null,'month_key');
        $result=[];
        for($i=0;$i<12;$i++){
            $key=$start->modify('+'.$i.' months')->format('Y-m');
            $result[]=$map[$key]??['month_key'=>$key,'payments'=>0,'amount'=>'0.00'];
        }
        return $result;
    }

    private function usageSql(): string
    {
        return "SELECT t.id,t.name,t.active,s.status,s.ends_at,p.name plan,p.active plan_active,p.id plan_id,
            p.product_limit,p.connection_limit,
            (SELECT COUNT(*) FROM products x WHERE x.tenant_id=t.id) products,
            (SELECT COUNT(*) FROM connections x WHERE x.tenant_id=t.id AND x.active=1) connections,
            (SELECT COUNT(*) FROM account_identities x WHERE x.tenant_id=t.id AND x.role='staff') staff,
            (SELECT COUNT(*) FROM warehouses x WHERE x.tenant_id=t.id) warehouses,
            (SELECT COUNT(*) FROM variants x WHERE x.tenant_id=t.id) variants,
            (SELECT COUNT(*) FROM api_tokens x WHERE x.tenant_id=t.id AND x.revoked_at IS NULL) api_tokens,
            (SELECT maximum FROM plan_resource_limits l WHERE l.plan_id=p.id AND l.resource='staff') staff_limit,
            (SELECT maximum FROM plan_resource_limits l WHERE l.plan_id=p.id AND l.resource='warehouses') warehouses_limit,
            (SELECT maximum FROM plan_resource_limits l WHERE l.plan_id=p.id AND l.resource='variants') variants_limit,
            (SELECT maximum FROM plan_resource_limits l WHERE l.plan_id=p.id AND l.resource='api_tokens') api_tokens_limit
            FROM tenants t LEFT JOIN subscriptions s ON s.tenant_id=t.id LEFT JOIN plans p ON p.id=s.plan_id";
    }

    public function usage(int $tenant): array
    {
        $row=$this->db->one($this->usageSql().' WHERE t.id=?',[$tenant]);
        if(!$row)throw new HttpError(404,'Firma bulunamadı.');
        return $row;
    }

    public function firms(int $after=0): array
    {
        return $this->db->all($this->usageSql().' WHERE t.id>? ORDER BY t.id LIMIT 50',[max(0,$after)]);
    }

    public static function resources(array $row): array
    {
        $result=[];
        foreach(self::LABELS as $key=>$label){
            $limitKey=['products'=>'product_limit','connections'=>'connection_limit'][$key]??$key.'_limit';
            $used=(int)$row[$key];
            $limit=$row[$limitKey]===null?null:(int)$row[$limitKey];
            $result[$key]=['label'=>$label,'used'=>$used,'limit'=>$limit,
                'over'=>$limit!==null&&$used>$limit,'full'=>$limit!==null&&$used===$limit];
        }
        return $result;
    }
}
