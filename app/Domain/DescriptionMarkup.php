<?php
declare(strict_types=1);
namespace KodPazar\Domain;

final class DescriptionMarkup
{
    private const ALLOWED=['p','div','br','strong','b','em','i','u','ul','ol','li','h2','h3','h4','blockquote'];
    private const DISCARD=['script','style','iframe','object','embed','svg','math','template','head','link','meta','noscript'];

    public static function sanitize(string $value): string
    {
        if(strlen($value)>60000)throw new \InvalidArgumentException('Açıklama çok uzun.');
        if($value==='')return '';
        $document=new \DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try{
            $ok=$document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$value.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            if(!$ok)throw new \InvalidArgumentException('Geçersiz açıklama.');
            $body=$document->getElementsByTagName('body')->item(0);
            $result=$body?self::children($body,0):'';
            if(strlen($result)>60000)throw new \InvalidArgumentException('Biçimlendirilmiş açıklama çok uzun.');
            return $result;
        }finally{
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function children(\DOMNode $parent,int $depth): string
    {
        if($depth>50)throw new \InvalidArgumentException('Açıklama yapısı çok derin.');
        $output='';
        foreach($parent->childNodes as $child){
            if($child instanceof \DOMText){
                $output.=htmlspecialchars($child->nodeValue,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
                continue;
            }
            if(!$child instanceof \DOMElement)continue;
            $tag=strtolower($child->tagName);
            if(in_array($tag,self::DISCARD,true))continue;
            if($tag==='br'){$output.='<br>';continue;}
            $inner=self::children($child,$depth+1);
            $output.=in_array($tag,self::ALLOWED,true)?'<'.$tag.'>'.$inner.'</'.$tag.'>':$inner;
        }
        return $output;
    }
}
