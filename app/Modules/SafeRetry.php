<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/**
 * Adapters may throw this ONLY when the operation was not transmitted or
 * provider idempotency guarantees repeating the exact same key is safe.
 */
final class SafeRetry extends \RuntimeException {}
