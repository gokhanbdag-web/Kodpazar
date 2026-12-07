<?php
declare(strict_types=1);
namespace KodPazar\Modules;

interface WebhookAdapter extends Adapter
{
    /**
     * Verify the exact raw bytes using the provider's documented authentication,
     * timestamp/replay rules and account binding. Return null if invalid.
     * Successful output: ['event_id'=>string, 'payload'=>array].
     */
    public function verifyWebhook(array $credentials,array $headers,string $rawBody): ?array;
}
