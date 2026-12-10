<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** Transform only the provided connection state; no remote side effects or database access. */
interface StateMigrationAdapter extends Adapter
{
    public function migrateState(array $state,int $fromVersion,int $toVersion): array;
}
