<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class FinancialReports
{
    public function __construct(private Database $db) {}

    public function totals(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        $rows=$this->db->one(
            "SELECT sales.*,ret_totals.refund,ret_totals.return_vat,ret_totals.recovered_cost,
             (sales.contribution-ret_totals.refund+ret_totals.return_vat+ret_totals.recovered_cost) net_contribution
             FROM (
             SELECT COUNT(*) orders,COALESCE(SUM(o.total),0) gross,COALESCE(SUM(l.vat),0) vat,
             COALESCE(SUM(l.cost),0) cost,COALESCE(SUM(d.commission),0) commission,
             COALESCE(SUM(d.shipping_cost),0) shipping,COALESCE(SUM(d.other_cost),0) other,
             COALESCE(SUM(o.total-l.vat-l.cost-d.commission-d.shipping_cost-d.other_cost),0) contribution
             FROM orders o JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
             JOIN (
                SELECT i.tenant_id,i.order_id,SUM(i.quantity*x.unit_cost) cost,SUM(x.vat_total) vat,
                COUNT(*) details_count
                FROM order_items i JOIN order_line_details x ON x.tenant_id=i.tenant_id AND x.order_id=i.order_id AND x.item_id=i.id
                JOIN order_details pd ON pd.tenant_id=i.tenant_id AND pd.order_id=i.order_id
                WHERE i.tenant_id=? AND pd.paid_at>=? AND pd.paid_at<? GROUP BY i.tenant_id,i.order_id
             ) l ON l.tenant_id=o.tenant_id AND l.order_id=o.id
             WHERE o.tenant_id=? AND o.status='paid' AND d.paid_at>=? AND d.paid_at<?
             AND l.details_count=(SELECT COUNT(*) FROM order_items oi WHERE oi.tenant_id=o.tenant_id AND oi.order_id=o.id)
             ) sales CROSS JOIN (
                SELECT COALESCE(SUM(refund_amount),0) refund,COALESCE(SUM(vat_adjustment),0) return_vat,COALESCE(SUM(recovered_cost),0) recovered_cost
                FROM order_returns WHERE tenant_id=? AND created_at>=? AND created_at<?
             ) ret_totals",
            [$tenant,$since,$until,$tenant,$since,$until,$tenant,$since,$until]
        );
        $all=$this->db->one("SELECT COUNT(*) n FROM orders o LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id WHERE o.tenant_id=? AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?",[$tenant,$since,$until]);
        // Both aggregates are from one SQL statement; preserve DECIMAL rather than binary float.
        $rows['contribution']=$rows['net_contribution'];
        unset($rows['net_contribution']);
        $rows['excluded']=max(0,(int)$all['n']-(int)$rows['orders']);
        return $rows;
    }

    public function daily(int $tenant,string $since,string $until='9999-12-31 23:59:59'): array
    {
        return $this->db->all(
            "SELECT DATE(COALESCE(d.paid_at,o.created_at)) day,SUM(o.total) total,COUNT(*) orders
             FROM orders o LEFT JOIN order_details d ON d.tenant_id=o.tenant_id AND d.order_id=o.id
             WHERE o.tenant_id=? AND o.status='paid' AND COALESCE(d.paid_at,o.created_at)>=? AND COALESCE(d.paid_at,o.created_at)<?
             GROUP BY DATE(COALESCE(d.paid_at,o.created_at)) ORDER BY day",
            [$tenant,$since,$until]
        );
    }

    public function exportXlsx(int $tenant,string $since,string $until='9999-12-31 23:59:59'): void
    {
        $rows=[['Tarih','Ciro (TL)','Sipariş sayısı']];
        foreach($this->daily($tenant,$since,$until) as $row)$rows[]=[$row['day'],self::exportNumber($row['total']),(int)$row['orders']];
        $rows[]=[];
        $rows[]=['Finansal özet','TL'];
        foreach($this->totals($tenant,$since,$until) as $key=>$value)$rows[]=[$key,self::exportNumber($value)];
        Xlsx::download('kodpazar-satis-raporu',$rows);
    }

    public static function exportNumber($value)
    {
        if($value===null||$value==='')return 0.0;
        $text=(string)$value;
        if(!preg_match('/^-?\d+(?:\.\d+)?$/D',$text))return $value;
        // Excel keeps at most 15 significant digits; PHP's float-to-string precision may be lower.
        if(strlen(ltrim(str_replace(['-','.'],'',$text),'0'))>15)return $text;
        $number=(float)$text;$serialized=(string)$number;
        if(!preg_match('/^-?\d+(?:\.\d+)?$/D',$serialized)||self::decimalKey($serialized)!==self::decimalKey($text))return $text;
        return $number;
    }

    private static function decimalKey(string $value): string
    {
        $negative=str_starts_with($value,'-');
        [$whole,$fraction]=array_pad(explode('.',ltrim($value,'-'),2),2,'');
        $whole=ltrim($whole,'0')?:'0';$fraction=rtrim($fraction,'0');
        return ($negative&&($whole!=='0'||$fraction!=='')?'-':'').$whole.($fraction!==''?'.'.$fraction:'');
    }

    public static function formatNumber($value,int $places=2,string $decimal=',',string $thousands='.'): string
    {
        if($places<0||$places>8)throw new \InvalidArgumentException('Geçersiz rapor hassasiyeti.');
        if(!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D',(string)$value,$parts))return number_format((float)$value,$places,$decimal,$thousands);
        $fraction=$parts[3]??'';
        $digits=ltrim($parts[2].str_pad(substr($fraction,0,$places),$places,'0'),'0')?:'0';
        if(isset($fraction[$places])&&$fraction[$places]>='5')$digits=self::addDigits($digits,'1');
        $digits=str_pad($digits,$places+1,'0',STR_PAD_LEFT);
        $whole=$places?substr($digits,0,-$places):$digits;
        if($thousands!=='')$whole=preg_replace('/\B(?=(\d{3})+(?!\d))/',$thousands,$whole);
        $sign=$parts[1]==='-'&&trim($digits,'0')!==''?'-':'';
        return $sign.$whole.($places?$decimal.substr($digits,-$places):'');
    }

    /** Exact addition for SQL money (two decimal places) and integer count series. */
    public static function sumAmounts(array $values): string
    {
        $total='0';$negative=false;
        foreach($values as $value){
            if(!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D',(string)$value,$parts))throw new \InvalidArgumentException('Geçersiz rapor tutarı.');
            $digits=ltrim($parts[2].str_pad($parts[3]??'',2,'0'),'0')?:'0';
            $minus=$parts[1]==='-'&&$digits!=='0';
            if($negative===$minus){$total=self::addDigits($total,$digits);continue;}
            $compare=strlen($total)<=>strlen($digits);
            if($compare===0)$compare=strcmp($total,$digits);
            if($compare<0){$total=self::subtractDigits($digits,$total);$negative=$minus;}
            else $total=self::subtractDigits($total,$digits);
            if($total==='0')$negative=false;
        }
        $total=str_pad($total,3,'0',STR_PAD_LEFT);
        return ($negative?'-':'').substr($total,0,-2).'.'.substr($total,-2);
    }

    private static function addDigits(string $left,string $right): string
    {
        $result='';$carry=0;$a=strlen($left)-1;$b=strlen($right)-1;
        while($a>=0||$b>=0||$carry){
            $sum=($a>=0?(int)$left[$a--]:0)+($b>=0?(int)$right[$b--]:0)+$carry;
            $result=($sum%10).$result;$carry=intdiv($sum,10);
        }
        return ltrim($result,'0')?:'0';
    }

    private static function subtractDigits(string $left,string $right): string
    {
        $result='';$borrow=0;$b=strlen($right)-1;
        for($a=strlen($left)-1;$a>=0;$a--){
            $digit=(int)$left[$a]-($b>=0?(int)$right[$b--]:0)-$borrow;
            $borrow=$digit<0?1:0;if($borrow)$digit+=10;$result=$digit.$result;
        }
        return ltrim($result,'0')?:'0';
    }

    public static function csvCell(string $value): string
    {
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u',$value)? "'".$value:$value;
    }

    public function exportCsv(int $tenant,string $since,string $until='9999-12-31 23:59:59'): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-satis-raporu.csv"');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,['Tarih','Ciro (TL)','Sipariş sayısı'],';','"','');
        foreach($this->daily($tenant,$since,$until) as $row){
            fputcsv($out,[self::csvCell((string)$row['day']),$row['total'],$row['orders']],';','"','');
        }
        fclose($out);
    }
}
