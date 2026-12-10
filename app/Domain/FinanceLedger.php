<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Database;

final class FinanceLedger
{
    public const DIRECTIONS=['receivable'=>'Alacak','payable'=>'Borç'];
    public const STATES=['open'=>'Açık','overdue'=>'Vadesi geçmiş','settled'=>'Tamamlandı'];
    public const METHODS=['cash'=>'Nakit','bank'=>'Banka','other'=>'Diğer'];
    public function __construct(private Database $db) {}

    public static function filters(array $query): array
    {
        $result=[];
        foreach(['ledger_q','ledger_direction','ledger_state'] as $key){
            $value=$query[$key]??'';
            if(!is_string($value)||strlen($value)>190)throw new \InvalidArgumentException('Geçersiz finans filtresi.');
            $result[$key]=trim($value);
        }
        if($result['ledger_direction']!==''&&!isset(self::DIRECTIONS[$result['ledger_direction']]))throw new \InvalidArgumentException('Geçersiz finans türü.');
        if($result['ledger_state']!==''&&!isset(self::STATES[$result['ledger_state']]))throw new \InvalidArgumentException('Geçersiz finans durumu.');
        return $result;
    }

    public function read(int $tenant,array $query): array
    {
        $filters=self::filters($query);
        $where='o.tenant_id=?';$params=[$tenant];
        if($filters['ledger_direction']!==''){
            $where.=' AND o.direction=?';$params[]=$filters['ledger_direction'];
        }
        if($filters['ledger_q']!==''){
            $q='%'.strtr($filters['ledger_q'],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $where.=" AND (o.reference LIKE ? ESCAPE '!' OR o.counterparty LIKE ? ESCAPE '!')";
            $params[]=$q;$params[]=$q;
        }
        $paid='COALESCE(p.total,0)';
        $remaining='o.amount-'.$paid;
        $state=$filters['ledger_state'];
        if($state==='open')$where.=" AND $remaining>0";
        elseif($state==='overdue')$where.=" AND $remaining>0 AND o.due_on<CURDATE()";
        elseif($state==='settled')$where.=" AND $remaining=0";
        $join=' FROM finance_obligations o LEFT JOIN (SELECT obligation_id,SUM(amount) total FROM finance_payments WHERE tenant_id=? GROUP BY obligation_id) p ON p.obligation_id=o.id';
        $obligations=$this->db->all("SELECT o.*,$paid paid,$remaining remaining".$join." WHERE $where ORDER BY ($remaining>0) DESC,o.due_on,o.id LIMIT 201",[$tenant,...$params]);
        $payments=$this->db->all('SELECT fp.*,o.direction,o.reference obligation_reference,o.counterparty'.$join.' JOIN finance_payments fp ON fp.tenant_id=o.tenant_id AND fp.obligation_id=o.id'." WHERE $where ORDER BY fp.paid_on DESC,fp.id DESC LIMIT 201",[$tenant,...$params]);
        return ['filters'=>$filters,'obligations'=>array_slice($obligations,0,200),'payments'=>array_slice($payments,0,200),'truncated'=>count($obligations)>200||count($payments)>200];
    }

    public static function exportRows(array $data): array
    {
        $rows=[['KodPazar – Genel finans kayıtları'],['Arama',$data['filters']['ledger_q']],['Tür',self::DIRECTIONS[$data['filters']['ledger_direction']]??'Tümü'],['Durum',self::STATES[$data['filters']['ledger_state']]??'Tümü'],['Her bölüm en fazla 200 kayıt; satış/kâr hesabı değildir.'],['Alacak ve borçlar'],['Tür','Referans','Cari','Vade','Tutar (TL)','Ödenen (TL)','Kalan (TL)']];
        foreach($data['obligations'] as $o)$rows[]=[self::DIRECTIONS[$o['direction']],$o['reference'],$o['counterparty'],$o['due_on'],(float)$o['amount'],(float)$o['paid'],(float)$o['remaining']];
        $rows[]=[];$rows[]=['Tahsilat / ödeme geçmişi'];$rows[]=['Tür','Belge referansı','Cari','Ödeme referansı','Tutar (TL)','Tarih','Yöntem'];
        foreach($data['payments'] as $p)$rows[]=[$p['direction']==='receivable'?'Tahsilat':'Ödeme',$p['obligation_reference'],$p['counterparty'],$p['reference'],(float)$p['amount'],$p['paid_on'],self::METHODS[$p['method']]];
        if($data['truncated'])$rows[]=['Sonuç sınırı aşıldı; daha dar filtre kullanın.'];
        return $rows;
    }

    public static function download(array $data,string $format): void
    {
        $rows=self::exportRows($data);
        header('Cache-Control: no-store');
        if($format==='xlsx'){Xlsx::download('kodpazar-finans-defteri',$rows);return;}
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kodpazar-finans-defteri.csv"');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        foreach($rows as $row)fputcsv($out,array_map(static fn($cell)=>is_string($cell)?FinancialReports::csvCell($cell):$cell,$row),';','"','');
        fclose($out);
    }
}
