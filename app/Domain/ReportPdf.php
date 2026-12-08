<?php
declare(strict_types=1);
namespace KodPazar\Domain;
use KodPazar\Core\HttpError;

/** Portable paginated PDF, without shell execution or external assets. */
final class ReportPdf
{
    private const TURKISH=['Ğ'=>1,'ğ'=>2,'İ'=>3,'ı'=>4,'Ş'=>5,'ş'=>6];
    private static function bytes(string $value): string
    {
        $value=preg_replace('/[\x00-\x1f\x7f]+/u',' ',$value)??'';
        $out='';
        foreach(preg_split('//u',$value,-1,PREG_SPLIT_NO_EMPTY)?:[] as $char){
            if(isset(self::TURKISH[$char])){$out.=chr(self::TURKISH[$char]);continue;}
            $encoded=@iconv('UTF-8','Windows-1252',$char);
            if($encoded!==false&&strlen($encoded)===1){$out.=$encoded;continue;}
            $point=unpack('N',iconv('UTF-8','UCS-4BE',$char))[1];
            $out.='[U+'.strtoupper(dechex($point)).']';
        }
        return $out;
    }
    private static function cmap(): string
    {
        $pairs=[];
        foreach(self::TURKISH as $char=>$byte)$pairs[]=sprintf('<%02X> <%s>',$byte,strtoupper(bin2hex(iconv('UTF-8','UTF-16BE',$char))));
        for($i=32;$i<=255;$i++){
            $value=@iconv('Windows-1252','UTF-16BE',chr($i));
            if($value!==false)$pairs[]=sprintf('<%02X> <%s>',$i,strtoupper(bin2hex($value)));
        }
        $map="/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /KPText def\n/CMapType 2 def\n1 begincodespacerange\n<00> <FF>\nendcodespacerange\n";
        foreach(array_chunk($pairs,100) as $chunk)$map.=count($chunk)." beginbfchar\n".implode("\n",$chunk)."\nendbfchar\n";
        return $map."endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
    }
    private static function stream(string $data): string
    {
        return '<< /Length '.strlen($data)." >>\nstream\n".$data."\nendstream";
    }
    private static function line(string $text,int $x,int $y,int $size=9): string
    {
        return "BT /F1 $size Tf 1 0 0 1 $x $y Tm <".bin2hex($text)."> Tj ET\n";
    }
    public static function build(string $title,array $rows): string
    {
        if(count($rows)>2500)throw new HttpError(422,'PDF satır sınırı aşıldı. Filtreyi daraltın.');
        $lines=[];
        foreach($rows as $row){
            $cells=array_map(static fn($value)=>self::bytes($value===null?'—':(string)$value),$row);
            foreach(explode("\n",wordwrap(implode(' | ',$cells),139,"\n",true)) as $line)$lines[]=$line;
        }
        if(count($lines)>12000)throw new HttpError(422,'PDF sayfa sınırı aşıldı. Filtreyi daraltın.');
        $pages=array_chunk($lines?:[''],39);
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',
            3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding << /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [1 /Gbreve /gbreve /Idotaccent /dotlessi /Scedilla /scedilla] >> /ToUnicode 4 0 R >>',4=>self::stream(self::cmap())];
        $kids=[];
        foreach($pages as $index=>$lines){
            $page=count($objects)+1;$stream=$page+1;$kids[]="$page 0 R";
            $objects[$page]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents $stream 0 R >>";
            $body="0.10 0.18 0.30 rg\n0 535 842 60 re f\n1 1 1 rg\n".self::line(self::bytes($title),40,558,14);
            $body.="0.12 0.16 0.22 rg\n";$y=514;
            foreach($lines as $line){$body.=self::line($line,40,$y);$y-=12;}
            $body.="0.72 0.75 0.80 RG\n40 39 m 802 39 l S\n".self::line(self::bytes('KodPazar  |  Sayfa '.($index+1).' / '.count($pages)),40,22,9);
            $objects[$stream]=self::stream($body);
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
        foreach($objects as $id=>$object){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$object\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
        return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
    public static function download(string $title,string $filename,array $rows): void
    {
        $pdf=self::build($title,$rows);
        header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$filename.'.pdf"');
        header('Cache-Control: no-store');header('Content-Length: '.strlen($pdf));echo $pdf;
    }
}
