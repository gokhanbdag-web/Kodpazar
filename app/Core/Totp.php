<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Totp
{
    private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generate(): string
    {
        $bits='';
        foreach(str_split(random_bytes(20)) as $byte)$bits.=str_pad(decbin(ord($byte)),8,'0',STR_PAD_LEFT);
        $out='';
        foreach(str_split($bits,5) as $chunk)$out.=self::ALPHABET[bindec($chunk)];
        return $out;
    }

    public static function code(string $secret,int $counter): string
    {
        if(!preg_match('/^[A-Z2-7]{32}$/D',$secret)||$counter<0)throw new \InvalidArgumentException('Invalid TOTP input.');
        $bits='';
        foreach(str_split($secret) as $char)$bits.=str_pad(decbin(strpos(self::ALPHABET,$char)),5,'0',STR_PAD_LEFT);
        $key='';
        foreach(str_split($bits,8) as $chunk)$key.=chr(bindec($chunk));
        $hash=hash_hmac('sha1',pack('N2',intdiv($counter,4294967296),$counter%4294967296),$key,true);
        $offset=ord($hash[19])&15;
        $value=unpack('N',substr($hash,$offset,4))[1]&0x7fffffff;
        return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
    }

    public static function match(string $secret,string $code,int $time,int $last=-1): ?int
    {
        if(!preg_match('/^\d{6}$/D',$code))return null;
        $counter=intdiv($time,30);
        foreach([$counter-1,$counter,$counter+1] as $candidate)
            if($candidate>=0&&$candidate>$last&&hash_equals(self::code($secret,$candidate),$code))return $candidate;
        return null;
    }
}
