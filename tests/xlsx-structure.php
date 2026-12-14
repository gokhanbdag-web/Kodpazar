<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';

use KodPazar\Domain\Xlsx;

function verify(bool $ok,string $label): void
{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS XLSX structure: ".$label.PHP_EOL;
}

function workbook(string $path,string $body,bool $raw=false): void
{
    // Real ZIP and XML parsing, no mock; generate a fresh valid package for every case.
    Xlsx::write($path,[['sku','quantity'],['00123','2']]);
    $zip=new ZipArchive();
    if($zip->open($path)!==true)throw new RuntimeException('Cannot open fixture');
    $xml='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.($raw?$body:'<sheetData>'.$body.'</sheetData>').'</worksheet>';
    if(!$zip->addFromString('xl/worksheets/sheet1.xml',$xml)||!$zip->close())throw new RuntimeException('Cannot save fixture');
}

function rejectWorkbook(string $path,string $body,string $message,string $label,bool $raw=false): void
{
    workbook($path,$body,$raw);
    try{Xlsx::read($path);}
    catch(InvalidArgumentException $e){verify(str_contains($e->getMessage(),$message),$label.' ('.$e->getMessage().')');return;}
    throw new RuntimeException('Accepted invalid workbook: '.$label);
}

$path=tempnam(sys_get_temp_dir(),'kp-xlsx-structure-');
if($path===false)throw new RuntimeException('Cannot create temporary file');
try{
    Xlsx::write($path,[['sku','quantity'],['00123','2']]);
    verify(Xlsx::read($path)===[['sku','quantity'],['00123','2']],'writer round-trip preserves leading zero');
    $header='<row r="1"><c r="A1" t="inlineStr"><is><t>sku</t></is></c><c r="B1" t="inlineStr"><is><t>quantity</t></is></c></row>';
    $a2='<c r="A2" t="inlineStr"><is><t>00123</t></is></c>';
    $b2='<c r="B2"><v>2</v></c>';
    workbook($path,$header.'<row>'.$a2.$b2.'</row>');
    verify(Xlsx::read($path)===[['sku','quantity'],['00123','2']],'optional row number inferred from consistent addresses');
    workbook($path,$header.'<row r="2"/><row r="4"><c r="A4" t="inlineStr"><is><t>00123</t></is></c><c r="B4"><v>2</v></c></row>');
    verify(Xlsx::read($path)===[['sku','quantity'],['00123','2']],'ordered gaps and empty rows retain prior compact-row semantics');
    workbook($path,$header.'<row r="2"><c r="B2"><v>2</v></c>'.$a2.'</row>');
    verify(Xlsx::read($path)===[['sku','quantity'],['00123','2']],'column address, not XML order, determines placement');
    workbook($path,$header.'<row r="1048576"><c r="A1048576"><v>1</v></c></row>');
    verify(Xlsx::read($path)===[['sku','quantity'],['1']],'last valid Excel row does not allocate missing rows');
    rejectWorkbook($path,$header.'<row r="3">'.$a2.$b2.'</row>','adresleri uyuşmuyor','declared row and cell mismatch');
    rejectWorkbook($path,$header.'<row>'.$a2.'<c r="B3"><v>2</v></c></row>','adresleri uyuşmuyor','mixed inferred row');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'</row><row r="2">'.$b2.'</row>','Yinelenen veya sırasız','duplicate logical row');
    rejectWorkbook($path,$header.'<row r="3"><c r="A3"><v>1</v></c></row><row r="2">'.$a2.'</row>','Yinelenen veya sırasız','reversed logical rows');
    rejectWorkbook($path,$header.'<row r="0"/>','satır adresi','zero row');
    rejectWorkbook($path,$header.'<row r="02"/>','satır adresi','noncanonical row');
    rejectWorkbook($path,$header.'<row r="1048577"/>','satır adresi','out-of-range declared row');
    rejectWorkbook($path,$header.'<row><c r="A1048577"><v>1</v></c></row>','satır adresi','out-of-range cell row');
    rejectWorkbook($path,$header.'<row r="99999999999999999999999999999"/>','satır adresi','overflowing row address');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.$a2.'</row>','yinelenen hücre','existing duplicate cell denial');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'<c r="B2"><f>1+1</f><v>2</v></c></row>','Formül','existing formula denial');
    rejectWorkbook($path,'<sheetData>'.$header.'</sheetData><sheetData/>','tablo yapısı','duplicate sheetData',true);
    rejectWorkbook($path,'<sheetData>'.$header.'<wrapper><row r="2">'.$a2.'</row></wrapper></sheetData>','satır yapısı','nested row denial',true);
    rejectWorkbook($path,$header.'<row r="2"><wrapper>'.$a2.'</wrapper></row>','hücre yapısı','nested cell denial');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'<c r="B2"><v>2</v><v>9</v></c></row>','hücre değeri yapısı','duplicate scalar payload');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'<c r="B2"><wrapper><v>2</v></wrapper></c></row>','hücre değeri yapısı','nested scalar payload');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'<c r="B2"><v><wrapper>2</wrapper></v></c></row>','hücre değeri yapısı','scalar payload with child element');
    rejectWorkbook($path,$header.'<row r="2"><c r="A2" t="inlineStr"><is><t>00123</t></is><is><t>9</t></is></c>'.$b2.'</row>','hücre değeri yapısı','duplicate inline string payload');
    rejectWorkbook($path,$header.'<row r="2"><c r="A2" t="inlineStr"><is><t>00123</t></is><v>9</v></c>'.$b2.'</row>','hücre değeri yapısı','conflicting inline and scalar payload');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.'<c r="B2"><is><t>2</t></is></c></row>','hücre değeri yapısı','inline payload on numeric cell');
    rejectWorkbook($path,$header.'<row r="2">'.$a2.$b2.'</row><c r="C2"><v>9</v></c>','hücre yapısı','orphan cell outside row');
    workbook($path,$header.'<row r="2"><c r="A2" t="inlineStr"><is><r><t>00</t></r><r><t>123</t></r></is></c>'.$b2.'</row>');
    verify(Xlsx::read($path)===[['sku','quantity'],['00123','2']],'valid rich inline text retains all runs');
}finally{
    unlink($path);
}
echo "XLSX structure acceptance: 27 checks completed.".PHP_EOL;
