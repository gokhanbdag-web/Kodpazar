<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class WebhookEndpoint
{
    public static function validate(string $url): array
    {
        if(strlen($url)>1000||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new \InvalidArgumentException('Geçersiz webhook URL.');
        $parts=parse_url($url);
        $host=strtolower($parts['host']??'');
        if(!$parts||($parts['scheme']??'')!=='https'||isset($parts['user'],$parts['pass'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||isset($parts['query'])||($parts['port']??443)!==443||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)||strlen($host)>253||str_ends_with($host,'.local')||str_ends_with($host,'.internal')||str_ends_with($host,'.localhost'))throw new \InvalidArgumentException('Webhook herkese açık HTTPS alan adı, 443 portu ve sorgusuz yol kullanmalıdır.');
        return ['host'=>$host,'url'=>'https://'.$host.($parts['path']??'/')];
    }

    public static function publicIp(string $ip): bool
    {
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return false;
        $n=unpack('N',inet_pton($ip))[1];
        foreach(['0.0.0.0/8','100.64.0.0/10','169.254.0.0/16','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4'] as $cidr){
            [$base,$bits]=explode('/',$cidr);$base=unpack('N',inet_pton($base))[1];
            $mask=(0xffffffff<<(32-(int)$bits))&0xffffffff;
            if(($n&$mask)===($base&$mask))return false;
        }
        return true;
    }

    public static function resolve(string $host,?callable $resolver=null): string
    {
        $addresses=$resolver?$resolver($host):gethostbynamel($host);
        if(!is_array($addresses)||!$addresses)throw new \RuntimeException('Webhook DNS unavailable.');
        foreach($addresses as $ip)if(!is_string($ip)||!self::publicIp($ip))throw new \RuntimeException('Webhook resolves to a non-public address.');
        return $addresses[0];
    }

    public static function post(string $url,string $body,array $headers): int
    {
        $endpoint=self::validate($url);
        $ip=self::resolve($endpoint['host']);
        $ch=curl_init($endpoint['url']);
        if(!$ch)throw new \RuntimeException('HTTP client unavailable.');
        $received=0;
        try{
            curl_setopt_array($ch,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_RESOLVE=>[$endpoint['host'].':443:'.$ip],
                CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>10,CURLOPT_NOSIGNAL=>true,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$received){$received+=strlen($chunk);return $received<=65536?strlen($chunk):0;},
            ]);
            if(curl_exec($ch)===false)return 0;
            return (int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        }finally{curl_close($ch);}
    }
}
