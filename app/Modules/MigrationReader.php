<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/**
 * Trusted, separately authorized local reader. Read-only source contract; never accepts target credentials.
 * Adapter-specific I/O, source licensing, read-only accounts and file/parser protection are its responsibility.
 */
interface MigrationReader
{
    /** product, version, source_id, method, capabilities, groups, read_only, snapshot_digest. */
    public function manifest(): array;

    /** records [{id, fields}], next_cursor (opaque string or null); no raw credentials. */
    public function page(string $group,?string $cursor,int $limit): array;
}
