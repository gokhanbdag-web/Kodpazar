<?php
declare(strict_types=1);
namespace KodPazar\Domain;

use KodPazar\Core\Config;

final class Xlsx
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const XML='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private static function xml(string $value): string
    {
        $value=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/','',$value);
        return htmlspecialchars($value,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function write(string $path,array $rows): void
    {
        if(count($rows)>10001)throw new \InvalidArgumentException('En fazla 10000 veri satırı dışa aktarılabilir.');
        $sheet=self::XML.'<worksheet xmlns="'.self::NS.'"><sheetData>';
        foreach($rows as $index=>$row){
            if(count($row)>26)throw new \InvalidArgumentException('Too many columns.');
            $number=$index+1;
            $sheet.='<row r="'.$number.'">';
            foreach(array_values($row) as $column=>$value){
                $ref=chr(65+$column).$number;
                if(is_int($value)||is_float($value)){
                    $sheet.='<c r="'.$ref.'" t="n"><v>'.self::xml((string)$value).'</v></c>';
                }else{
                    // Inline strings are never interpreted as formulas.
                    $sheet.='<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml((string)$value).'</t></is></c>';
                }
            }
            $sheet.='</row>';
        }
        $sheet.='</sheetData></worksheet>';
        $zip=new \ZipArchive();
        if($zip->open($path,\ZipArchive::CREATE|\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('XLSX açılamadı.');
        try{
            $parts=[
                '[Content_Types].xml'=>self::XML.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels'=>self::XML.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml'=>self::XML.'<workbook xmlns="'.self::NS.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="KodPazar" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels'=>self::XML.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml'=>$sheet,
            ];
            foreach($parts as $name=>$data)if(!$zip->addFromString($name,$data))throw new \RuntimeException('XLSX write failed.');
        }finally{if(!$zip->close())throw new \RuntimeException('XLSX save failed.');}
    }

    private static function document(\ZipArchive $zip,string $name,bool $optional=false): ?\DOMDocument
    {
        $meta=$zip->statName($name);
        if(!$meta){if($optional)return null;throw new \InvalidArgumentException('XLSX tablosu eksik.');}
        if($meta['size']>8*1024*1024)throw new \InvalidArgumentException('XLSX XML sınırı aşıldı.');
        $raw=$zip->getFromName($name,8*1024*1024+1);
        if($raw===false||strlen($raw)>8*1024*1024||preg_match('/<!DOCTYPE|<!ENTITY/i',$raw))throw new \InvalidArgumentException('Güvensiz XLSX içeriği.');
        $doc=new \DOMDocument();
        if(!@$doc->loadXML($raw,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)||$doc->doctype!==null)throw new \InvalidArgumentException('Geçersiz XLSX XML.');
        return $doc;
    }

    private static function rowNumber(string $value): int
    {
        if(!preg_match('/^[1-9][0-9]{0,6}$/D',$value)||(int)$value>1048576)throw new \InvalidArgumentException('Geçersiz XLSX satır adresi.');
        return (int)$value;
    }

    public static function read(string $path): array
    {
        if(!is_file($path)||filesize($path)>2*1024*1024)throw new \InvalidArgumentException('XLSX en fazla 2 MB olabilir.');
        $zip=new \ZipArchive();
        if($zip->open($path)!==true)throw new \InvalidArgumentException('Geçersiz XLSX.');
        try{
            if($zip->numFiles>200)throw new \InvalidArgumentException('XLSX paket sınırı aşıldı.');
            $total=0;
            for($i=0;$i<$zip->numFiles;$i++){
                $part=$zip->statIndex($i);
                $total+=$part['size'];
                if($total>16*1024*1024||preg_match('/vbaProject|externalLinks/i',$part['name']))throw new \InvalidArgumentException('Makro, dış bağlantı veya aşırı büyük XLSX desteklenmez.');
            }
            $shared=[];
            $strings=self::document($zip,'xl/sharedStrings.xml',true);
            if($strings)foreach($strings->getElementsByTagNameNS(self::NS,'si') as $item){
                $value='';
                foreach($item->getElementsByTagNameNS(self::NS,'t') as $text)$value.=$text->textContent;
                $shared[]=$value;
                if(count($shared)>26026)throw new \InvalidArgumentException('XLSX metin sınırı aşıldı.');
            }
            $doc=self::document($zip,'xl/worksheets/sheet1.xml');
            $root=$doc->documentElement;
            $dataNodes=$doc->getElementsByTagNameNS(self::NS,'sheetData');
            $data=$dataNodes->item(0);
            if($root===null||$root->namespaceURI!==self::NS||$root->localName!=='worksheet'||$dataNodes->length!==1||$data===null||!$data->parentNode->isSameNode($root))throw new \InvalidArgumentException('Geçersiz XLSX tablo yapısı.');
            // A worksheet cell outside a row must not disappear from the import.
            foreach($doc->getElementsByTagNameNS(self::NS,'c') as $cell){
                $parent=$cell->parentNode;
                if($parent===null||$parent->namespaceURI!==self::NS||$parent->localName!=='row')
                    throw new \InvalidArgumentException('Geçersiz XLSX hücre yapısı.');
            }
            $rows=[];$previousRow=0;
            foreach($doc->getElementsByTagNameNS(self::NS,'row') as $row){
                if(!$row->parentNode->isSameNode($data))throw new \InvalidArgumentException('Geçersiz XLSX satır yapısı.');
                $rowNumber=$row->hasAttribute('r')?self::rowNumber($row->getAttribute('r')):null;
                $cells=[];
                foreach($row->getElementsByTagNameNS(self::NS,'c') as $cell){
                    if(!$cell->parentNode->isSameNode($row))throw new \InvalidArgumentException('Geçersiz XLSX hücre yapısı.');
                    if(!preg_match('/^([A-Z])([1-9][0-9]*)$/D',$cell->getAttribute('r'),$match))throw new \InvalidArgumentException('XLSX en fazla 26 sütun destekler.');
                    $cellRow=self::rowNumber($match[2]);
                    if($rowNumber===null)$rowNumber=$cellRow;
                    if($cellRow!==$rowNumber)throw new \InvalidArgumentException('XLSX hücre ve satır adresleri uyuşmuyor.');
                    $index=ord($match[1])-65;
                    if(isset($cells[$index])||$cell->getElementsByTagNameNS(self::NS,'f')->length)throw new \InvalidArgumentException('Formül veya yinelenen hücre desteklenmez.');
                    $type=$cell->getAttribute('t');
                    $valueNodes=$cell->getElementsByTagNameNS(self::NS,'v');
                    $inlineNodes=$cell->getElementsByTagNameNS(self::NS,'is');
                    $node=$valueNodes->item(0);
                    $inline=$inlineNodes->item(0);
                    // Never select the first of conflicting or nested cell payloads.
                    if($valueNodes->length>1||$inlineNodes->length>1
                        ||($node!==null&&(!$node->parentNode->isSameNode($cell)||$node->getElementsByTagName('*')->length))
                        ||($inline!==null&&!$inline->parentNode->isSameNode($cell))
                        ||($type==='inlineStr'&&$node!==null)||($type!=='inlineStr'&&$inline!==null))
                        throw new \InvalidArgumentException('Geçersiz XLSX hücre değeri yapısı.');
                    $value=$node?$node->textContent:'';
                    if($type==='s'){
                        if(!ctype_digit($value)||!isset($shared[(int)$value]))throw new \InvalidArgumentException('Geçersiz XLSX metin indeksi.');
                        $value=$shared[(int)$value];
                    }elseif($type==='inlineStr'){
                        $value='';
                        if($inline!==null)foreach($inline->getElementsByTagNameNS(self::NS,'t') as $text)$value.=$text->textContent;
                    }elseif(!in_array($type,['','n','str','b'],true))throw new \InvalidArgumentException('Desteklenmeyen hücre tipi.');
                    $cells[$index]=$value;
                }
                // Row r is optional in OOXML. Infer it from cells, or advance an empty row.
                // Never accept a duplicate, reversed or out-of-range logical row.
                $rowNumber=$rowNumber??($previousRow+1);
                if($rowNumber<=$previousRow||$rowNumber>1048576)throw new \InvalidArgumentException('Yinelenen veya sırasız XLSX satırı.');
                $previousRow=$rowNumber;
                if(!$cells)continue;
                $values=array_fill(0,max(array_keys($cells))+1,'');
                foreach($cells as $i=>$value)$values[$i]=$value;
                if(count($rows)>=1001)throw new \InvalidArgumentException('En fazla 1000 veri satırı aktarılabilir.');
                $rows[]=$values;
            }
            return $rows;
        }finally{$zip->close();}
    }

    public static function download(string $name,array $rows): void
    {
        $path=tempnam(Config::directory(),'xlsx-');
        if($path===false)throw new \RuntimeException('Temporary file unavailable.');
        try{
            self::write($path,$rows);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'.xlsx"');
            header('Content-Length: '.filesize($path));
            readfile($path);
        }finally{unlink($path);}
    }
}
