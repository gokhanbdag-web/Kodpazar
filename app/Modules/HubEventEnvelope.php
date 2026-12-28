<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** H06 signed event envelope. The signing seed is domain-separated from the installation key. */
final class HubEventEnvelope
{
    private static function keypair(array $config): string
    {
        $master=base64_decode((string)($config['key']??''),true);
        if($master===false||strlen($master)!==SODIUM_CRYPTO_SIGN_SEEDBYTES)throw new \RuntimeException('Hub event signing key unavailable.');
        $seed=sodium_crypto_generichash('kodpazar/hub/h06/event-signing/v1',$master,SODIUM_CRYPTO_SIGN_SEEDBYTES);
        return sodium_crypto_sign_seed_keypair($seed);
    }

    public static function publicKey(array $config): string
    {
        return sodium_crypto_sign_publickey(self::keypair($config));
    }

    public static function keyId(array $config): string
    {
        return hash('sha256',self::publicKey($config));
    }

    private static function bytes(array $event): string
    {
        return json_encode(['kodpazar.hub.event.v1',$event],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    private static function valid(array $event,bool $digestRequired): bool
    {
        $required=['version','event_id','app_id','tenant_id','connection_id','stream_name','sequence','event_type','occurred_at','payload'];
        if($digestRequired)$required[]='payload_digest';
        if(array_keys($event)!==$required||($event['version']??null)!==1||
            !is_string($event['event_id']??null)||!preg_match('/\A[a-f0-9]{32}\z/D',$event['event_id'])||
            !is_int($event['app_id']??null)||$event['app_id']<1||!is_int($event['tenant_id']??null)||$event['tenant_id']<1||
            !is_int($event['connection_id']??null)||$event['connection_id']<1||!is_string($event['stream_name']??null)||
            !preg_match('/\A[a-z0-9][a-z0-9._:-]{0,79}\z/D',$event['stream_name'])||
            !is_int($event['sequence']??null)||$event['sequence']<1||!is_string($event['event_type']??null)||
            !preg_match('/\A[a-z][a-z0-9._-]{1,99}\z/D',$event['event_type'])||
            !is_string($event['occurred_at']??null)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D',$event['occurred_at'])||
            !is_array($event['payload']??null))return false;
        if($digestRequired&&(!is_string($event['payload_digest']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$event['payload_digest'])))return false;
        return true;
    }

    public static function create(array $config,array $event): array
    {
        if(!self::valid($event,false))throw new \InvalidArgumentException('Invalid H06 event envelope.');
        $payload=json_encode($event['payload'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($payload)>65536)throw new \InvalidArgumentException('H06 event payload too large.');
        $event['payload_digest']=hash('sha256',$payload);
        $pair=self::keypair($config);
        return ['event'=>$event,'signature'=>base64_encode(sodium_crypto_sign_detached(self::bytes($event),sodium_crypto_sign_secretkey($pair))),
            'key_id'=>hash('sha256',sodium_crypto_sign_publickey($pair)),'public_key'=>base64_encode(sodium_crypto_sign_publickey($pair))];
    }

    /** Verify against an independently pinned installation key fingerprint; never trust an inline key alone. */
    public static function verifyPinned(array $event,string $signature,string $publicKey,string $expectedKeyId): bool
    {
        $key=base64_decode($publicKey,true);
        return $key!==false&&strlen($key)===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES&&
            preg_match('/\\A[a-f0-9]{64}\\z/D',$expectedKeyId)===1&&
            hash_equals($expectedKeyId,hash('sha256',$key))&&self::verify($event,$signature,$publicKey);
    }

    public static function verify(array $event,string $signature,string $publicKey): bool
    {
        if(!self::valid($event,true))return false;
        $payload=json_encode($event['payload'],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        // Keep verifier limits identical to the producer: never hash or accept an oversized envelope.
        if(strlen($payload)>65536||!hash_equals($event['payload_digest'],hash('sha256',$payload)))return false;
        $sig=base64_decode($signature,true);$key=base64_decode($publicKey,true);
        return $sig!==false&&strlen($sig)===SODIUM_CRYPTO_SIGN_BYTES&&$key!==false&&strlen($key)===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES&&
            sodium_crypto_sign_verify_detached($sig,self::bytes($event),$key);
    }
}
