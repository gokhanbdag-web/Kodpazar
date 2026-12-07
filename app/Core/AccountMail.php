<?php
declare(strict_types=1);
namespace KodPazar\Core;

/** Deployment supplies a local authenticated MTA and a fixed sender address. */
final class AccountMail
{
    public static function enabled(): bool
    {
        $sender=(string)getenv('KODPAZAR_MAIL_FROM');
        return filter_var($sender,FILTER_VALIDATE_EMAIL)!==false&&function_exists('mail');
    }

    public static function send(string $recipient,string $subject,string $body): bool
    {
        if(!self::enabled()||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$recipient.$subject))return false;
        return mail($recipient,$subject,$body,[
            'From'=>(string)getenv('KODPAZAR_MAIL_FROM'),
            'Content-Type'=>'text/plain; charset=UTF-8',
        ]);
    }
}
