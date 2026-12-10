<?php
declare(strict_types=1);
namespace KodPazar\Modules;
interface Adapter {
    /** Return a normalized result; throw on failure. All remote mutations need idempotency/reconciliation. */
    public function execute(string $operation,array $credentials,array $payload,string $idempotencyKey): array;
}
