<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class ChannelRecordData
{
    public const OPERATIONS=['discover_categories'=>'category','discover_brands'=>'brand','import_questions'=>'question','import_campaigns'=>'campaign','import_returns'=>'return','import_settlements'=>'settlement'];
    public const LABELS=['category'=>'Uzak kategori','brand'=>'Uzak marka','question'=>'Müşteri sorusu','campaign'=>'Kampanya','return'=>'Uzak iade','settlement'=>'Hakediş'];

    private static function text(array $row,string $key,int $max,bool $required=true): string
    {
        $value=$row[$key]??'';
        if(!is_string($value)||strlen($value)>$max||($required&&trim($value)===''))throw new \InvalidArgumentException('Geçersiz uzak alan: '.$key);
        return trim($value);
    }

    private static function state(array $row,array $allowed): string
    {
        $status=self::text($row,'status',30);
        if(!in_array($status,$allowed,true))throw new \InvalidArgumentException('Geçersiz uzak kayıt durumu.');
        return $status;
    }

    public static function normalize(string $kind,array $row): array
    {
        $out=['external_id'=>self::text($row,'external_id',190)];
        if(preg_match('/[\x00-\x1f\x7f]/',$out['external_id']))throw new \InvalidArgumentException('Geçersiz uzak kayıt kimliği.');
        if($kind==='category'||$kind==='brand'){
            $out['name']=self::text($row,'name',180);
            if($kind==='category'){
                $out['parent_external_id']=self::text($row,'parent_external_id',190,false);
                if(array_key_exists('category_schema',$row)){
                    if(!is_array($row['category_schema']))throw new \InvalidArgumentException('Invalid category schema.');
                    $out['category_schema']=ProviderCategorySchema::normalize($row['category_schema']);
                }
            }
        }elseif($kind==='question'){
            $out+=['product_external_id'=>self::text($row,'product_external_id',190,false),'question'=>self::text($row,'question',3000),'answer'=>self::text($row,'answer',3000,false),'status'=>self::state($row,['open','answered','closed'])];
        }elseif($kind==='campaign'){
            $out+=['name'=>self::text($row,'name',180),'status'=>self::state($row,['scheduled','active','ended','cancelled']),'start'=>Settlements::date(self::text($row,'start',10)),'end'=>Settlements::date(self::text($row,'end',10)),'description'=>self::text($row,'description',3000,false)];
            if($out['end']<$out['start'])throw new \InvalidArgumentException('Kampanya tarihleri geçersiz.');
        }elseif($kind==='return'){
            $quantity=$row['quantity']??null;
            if(!is_scalar($quantity)||!ctype_digit((string)$quantity)||(int)$quantity<1||(int)$quantity>2147483647)throw new \InvalidArgumentException('Geçersiz iade adedi.');
            $reason=self::text($row,'reason',30);
            if(!isset(ReturnRequests::REASONS[$reason]))throw new \InvalidArgumentException('Geçersiz iade nedeni.');
            $out+=['order_external_id'=>self::text($row,'order_external_id',190),'sku'=>self::text($row,'sku',100),'quantity'=>(int)$quantity,'reason'=>$reason,'status'=>self::state($row,['requested','approved','rejected','received','refunded','cancelled']),'description'=>self::text($row,'description',1000,false)];
            if(isset($row['refund_amount']))$out['refund_amount']=Money::decimal(Money::minor($row['refund_amount']));
            $out['refund_reference']=self::text($row,'refund_reference',190,false);
            $terms=ProviderReturnLine::terms($row);
            if($terms!==null)$out['line_terms']=$terms;
            if(array_key_exists('carrier_packages',$row)){
                if($terms===null||!isset($out['refund_amount'])||$out['refund_reference']==='')throw new \InvalidArgumentException('Complete carrier refund evidence required.');
                $out['carrier_packages']=ProviderReturnPackages::normalize($row['carrier_packages'],$out['quantity']);
            }
        }elseif($kind==='settlement'){
            $out+=['order_external_id'=>self::text($row,'order_external_id',190),'expected_amount'=>Money::decimal(Money::minor($row['expected_amount']??'')),'due_date'=>Settlements::date(self::text($row,'due_date',10)),'status'=>self::state($row,['expected','partial','settled']),'receipts'=>[]];
            if(array_key_exists('breakdown',$row)){
                $fields=['gross','refund','commission','shipping','other','withholding'];
                if(!is_array($row['breakdown'])||array_diff($fields,array_keys($row['breakdown']))||array_diff(array_keys($row['breakdown']),$fields))throw new \InvalidArgumentException('Invalid financial breakdown.');
                $parts=[];
                foreach($fields as $field)$parts[$field]=Money::minor($row['breakdown'][$field]);
                $deductions=array_sum(array_diff_key($parts,['gross'=>true]));
                if($deductions>$parts['gross']||$parts['gross']-$deductions!==Money::minor($out['expected_amount']))throw new \InvalidArgumentException('Financial breakdown does not balance.');
                $out['breakdown']=array_map([Money::class,'decimal'],$parts);
            }
            $receipts=$row['receipts']??[];
            if(!is_array($receipts)||count($receipts)>100)throw new \InvalidArgumentException('Geçersiz tahsilat listesi.');
            $seen=[];
            foreach($receipts as $receipt){
                if(!is_array($receipt))throw new \InvalidArgumentException('Geçersiz tahsilat.');
                $ref=self::text($receipt,'reference',190);$amount=Money::minor($receipt['amount']??'');
                if(isset($seen[$ref])||$amount<1)throw new \InvalidArgumentException('Tekrarlanan veya sıfır tahsilat.');
                $seen[$ref]=true;
                $out['receipts'][]=['reference'=>$ref,'amount'=>Money::decimal($amount),'paid_on'=>Settlements::date(self::text($receipt,'paid_on',10))];
            }
            if($out['status']==='settled'&&!$out['receipts'])throw new \InvalidArgumentException('Kesinleşen hakediş için tahsilat kanıtı gerekli.');
        }else throw new \InvalidArgumentException('Bilinmeyen uzak kayıt türü.');
        return $out;
    }
}
