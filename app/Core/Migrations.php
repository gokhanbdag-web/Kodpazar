<?php
declare(strict_types=1);
namespace KodPazar\Core;

final class Migrations
{
    public function __construct(private Database $db, private string $mode) {}

    private function definitions(): array
    {
        $definitions = ['1.1.0-core' => KP_ROOT.'/db/migrations/1.1.0-core.sql','1.2.0-core' => KP_ROOT.'/db/migrations/1.2.0-core.sql','1.3.0-core' => KP_ROOT.'/db/migrations/1.3.0-core.sql','1.4.0-core' => KP_ROOT.'/db/migrations/1.4.0-core.sql','1.5.0-core' => KP_ROOT.'/db/migrations/1.5.0-core.sql','1.6.0-core' => KP_ROOT.'/db/migrations/1.6.0-core.sql','1.7.0-core' => KP_ROOT.'/db/migrations/1.7.0-core.sql','2.0.0-core' => KP_ROOT.'/db/migrations/2.0.0-core.sql','2.1.0-core' => KP_ROOT.'/db/migrations/2.1.0-core.sql','2.2.0-core' => KP_ROOT.'/db/migrations/2.2.0-core.sql','2.4.0-core' => KP_ROOT.'/db/migrations/2.4.0-core.sql','2.6.0-core' => KP_ROOT.'/db/migrations/2.6.0-core.sql','2.7.0-core' => KP_ROOT.'/db/migrations/2.7.0-core.sql','2.9.0-core' => KP_ROOT.'/db/migrations/2.9.0-core.sql','3.0.0-core' => KP_ROOT.'/db/migrations/3.0.0-core.sql','3.1.0-core' => KP_ROOT.'/db/migrations/3.1.0-core.sql','3.2.0-core' => KP_ROOT.'/db/migrations/3.2.0-core.sql','3.3.0-core' => KP_ROOT.'/db/migrations/3.3.0-core.sql','3.4.0-core' => KP_ROOT.'/db/migrations/3.4.0-core.sql','3.5.0-core' => KP_ROOT.'/db/migrations/3.5.0-core.sql','3.6.0-core' => KP_ROOT.'/db/migrations/3.6.0-core.sql','3.7.0-core' => KP_ROOT.'/db/migrations/3.7.0-core.sql','3.8.0-core' => KP_ROOT.'/db/migrations/3.8.0-core.sql','3.9.0-core' => KP_ROOT.'/db/migrations/3.9.0-core.sql','3.10.0-core' => KP_ROOT.'/db/migrations/3.10.0-core.sql','3.11.0-core' => KP_ROOT.'/db/migrations/3.11.0-core.sql','3.12.0-core' => KP_ROOT.'/db/migrations/3.12.0-core.sql','3.13.0-core' => KP_ROOT.'/db/migrations/3.13.0-core.sql','3.14.0-core' => KP_ROOT.'/db/migrations/3.14.0-core.sql','3.15.0-core' => KP_ROOT.'/db/migrations/3.15.0-core.sql','3.16.0-core' => KP_ROOT.'/db/migrations/3.16.0-core.sql','3.17.0-core' => KP_ROOT.'/db/migrations/3.17.0-core.sql','3.18.0-core' => KP_ROOT.'/db/migrations/3.18.0-core.sql','3.19.0-core' => KP_ROOT.'/db/migrations/3.19.0-core.sql','3.21.0-core' => KP_ROOT.'/db/migrations/3.21.0-core.sql','3.22.0-core' => KP_ROOT.'/db/migrations/3.22.0-core.sql','3.23.0-core' => KP_ROOT.'/db/migrations/3.23.0-core.sql','3.24.0-core' => KP_ROOT.'/db/migrations/3.24.0-core.sql','3.25.0-core' => KP_ROOT.'/db/migrations/3.25.0-core.sql','3.26.0-core' => KP_ROOT.'/db/migrations/3.26.0-core.sql','3.27.0-core' => KP_ROOT.'/db/migrations/3.27.0-core.sql','3.28.0-core' => KP_ROOT.'/db/migrations/3.28.0-core.sql','3.29.0-core' => KP_ROOT.'/db/migrations/3.29.0-core.sql','3.30.0-core' => KP_ROOT.'/db/migrations/3.30.0-core.sql','3.31.0-core' => KP_ROOT.'/db/migrations/3.31.0-core.sql','3.32.0-core' => KP_ROOT.'/db/migrations/3.32.0-core.sql','3.33.0-core' => KP_ROOT.'/db/migrations/3.33.0-core.sql','3.34.0-core' => KP_ROOT.'/db/migrations/3.34.0-core.sql','3.35.0-core' => KP_ROOT.'/db/migrations/3.35.0-core.sql','3.36.0-core' => KP_ROOT.'/db/migrations/3.36.0-core.sql','3.37.0-core' => KP_ROOT.'/db/migrations/3.37.0-core.sql','3.38.0-core' => KP_ROOT.'/db/migrations/3.38.0-core.sql','3.39.0-core' => KP_ROOT.'/db/migrations/3.39.0-core.sql','3.40.0-core' => KP_ROOT.'/db/migrations/3.40.0-core.sql','3.41.0-core' => KP_ROOT.'/db/migrations/3.41.0-core.sql'];
        if($this->mode===Mode::SAAS){$definitions['1.8.0-saas']=KP_ROOT.'/db/migrations/1.8.0-saas.sql';$definitions['1.9.0-saas']=KP_ROOT.'/db/migrations/1.9.0-saas.sql';$definitions['2.3.0-saas']=KP_ROOT.'/db/migrations/2.3.0-saas.sql';$definitions['2.5.0-saas']=KP_ROOT.'/db/migrations/2.5.0-saas.sql';$definitions['2.8.0-saas']=KP_ROOT.'/db/migrations/2.8.0-saas.sql';$definitions['3.17.0-saas']=KP_ROOT.'/db/migrations/3.17.0-saas.sql';$definitions['3.20.0-saas']=KP_ROOT.'/db/migrations/3.20.0-saas.sql';}
        // Apply identity rename after all historical migrations referencing users(id).
        $definitions['3.42.0-core']=KP_ROOT.'/db/migrations/3.42.0-core.sql';
        $definitions['3.43.0-core']=KP_ROOT.'/db/migrations/3.43.0-core.sql';
        $definitions['3.44.0-core']=KP_ROOT.'/db/migrations/3.44.0-core.sql';
        $definitions['3.45.0-core']=KP_ROOT.'/db/migrations/3.45.0-core.sql';
        $definitions['3.46.0-core']=KP_ROOT.'/db/migrations/3.46.0-core.sql';
        $definitions['3.47.0-core']=KP_ROOT.'/db/migrations/3.47.0-core.sql';
        $definitions['3.48.0-core']=KP_ROOT.'/db/migrations/3.48.0-core.sql';
        if($this->mode===Mode::SAAS)$definitions['3.49.0-saas']=KP_ROOT.'/db/migrations/3.49.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.50.0-saas']=KP_ROOT.'/db/migrations/3.50.0-saas.sql';
        $definitions['3.51.0-core']=KP_ROOT.'/db/migrations/3.51.0-core.sql';
        $definitions['3.52.0-core']=KP_ROOT.'/db/migrations/3.52.0-core.sql';
        $definitions['3.53.0-core']=KP_ROOT.'/db/migrations/3.53.0-core.sql';
        $definitions['3.54.0-core']=KP_ROOT.'/db/migrations/3.54.0-core.sql';
        if($this->mode===Mode::SAAS)$definitions['3.55.0-saas']=KP_ROOT.'/db/migrations/3.55.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.56.0-saas']=KP_ROOT.'/db/migrations/3.56.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.57.0-saas']=KP_ROOT.'/db/migrations/3.57.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.58.0-saas']=KP_ROOT.'/db/migrations/3.58.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.59.0-saas']=KP_ROOT.'/db/migrations/3.59.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.60.0-saas']=KP_ROOT.'/db/migrations/3.60.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.61.0-saas']=KP_ROOT.'/db/migrations/3.61.0-saas.sql';
        if($this->mode===Mode::SAAS)$definitions['3.62.0-saas']=KP_ROOT.'/db/migrations/3.62.0-saas.sql';
        $definitions['3.63.0-core']=KP_ROOT.'/db/migrations/3.63.0-core.sql';
        $definitions['3.64.0-core']=KP_ROOT.'/db/migrations/3.64.0-core.sql';
        $definitions['3.65.0-core']=KP_ROOT.'/db/migrations/3.65.0-core.sql';
        $definitions['3.66.0-core']=KP_ROOT.'/db/migrations/3.66.0-core.sql';
        $definitions['3.67.0-core']=KP_ROOT.'/db/migrations/3.67.0-core.sql';
        $definitions['3.68.0-core']=KP_ROOT.'/db/migrations/3.68.0-core.sql';
        $definitions['3.69.0-core']=KP_ROOT.'/db/migrations/3.69.0-core.sql';
        $definitions['3.70.0-core']=KP_ROOT.'/db/migrations/3.70.0-core.sql';
        $definitions['3.71.0-core']=KP_ROOT.'/db/migrations/3.71.0-core.sql';
        $definitions['3.72.0-core']=KP_ROOT.'/db/migrations/3.72.0-core.sql';
        $definitions['3.73.0-core']=KP_ROOT.'/db/migrations/3.73.0-core.sql';
        $definitions['3.74.0-core']=KP_ROOT.'/db/migrations/3.74.0-core.sql';
        $definitions['3.75.0-core']=KP_ROOT.'/db/migrations/3.75.0-core.sql';
        $definitions['3.76.0-core']=KP_ROOT.'/db/migrations/3.76.0-core.sql';
        $definitions['3.77.0-core']=KP_ROOT.'/db/migrations/3.77.0-core.sql';
        $definitions['3.78.0-core']=KP_ROOT.'/db/migrations/3.78.0-core.sql';
        $definitions['3.79.0-core']=KP_ROOT.'/db/migrations/3.79.0-core.sql';
        $definitions['3.80.0-core']=KP_ROOT.'/db/migrations/3.80.0-core.sql';
        if($this->mode===Mode::SAAS)$definitions['3.81.0-saas']=KP_ROOT.'/db/migrations/3.81.0-saas.sql';
        $definitions['3.82.0-core']=KP_ROOT.'/db/migrations/3.82.0-core.sql';
        $definitions['3.83.0-core']=KP_ROOT.'/db/migrations/3.83.0-core.sql';
        if($this->mode===Mode::SAAS)$definitions['3.86.0-saas']=KP_ROOT.'/db/migrations/3.86.0-saas.sql';
        $definitions['3.87.0-core']=KP_ROOT.'/db/migrations/3.87.0-core.sql';
        $definitions['3.88.0-core']=KP_ROOT.'/db/migrations/3.88.0-core.sql';
        $definitions['3.89.0-core']=KP_ROOT.'/db/migrations/3.89.0-core.sql';
        $definitions['3.90.0-core']=KP_ROOT.'/db/migrations/3.90.0-core.sql';
        $definitions['3.91.0-core']=KP_ROOT.'/db/migrations/3.91.0-core.sql';
        $definitions['3.92.0-core']=KP_ROOT.'/db/migrations/3.92.0-core.sql';
        $definitions['3.93.0-core']=KP_ROOT.'/db/migrations/3.93.0-core.sql';
        $definitions['3.94.0-core']=KP_ROOT.'/db/migrations/3.94.0-core.sql';
        $definitions['3.95.0-core']=KP_ROOT.'/db/migrations/3.95.0-core.sql';
        $definitions['3.96.0-core']=KP_ROOT.'/db/migrations/3.96.0-core.sql';
        $definitions['3.97.0-core']=KP_ROOT.'/db/migrations/3.97.0-core.sql';
        $definitions['3.98.0-core']=KP_ROOT.'/db/migrations/3.98.0-core.sql';
        $definitions['3.99.0-core']=KP_ROOT.'/db/migrations/3.99.0-core.sql';
        $definitions['3.100.0-core']=KP_ROOT.'/db/migrations/3.100.0-core.sql';
        $definitions['3.101.0-core']=KP_ROOT.'/db/migrations/3.101.0-core.sql';
        return $definitions;
    }

    private function allowMultipleCustodyClaims(): void
    {
        $indexes=$this->db->all("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) columns_list FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='provider_cancellation_shipment_holds' GROUP BY INDEX_NAME,NON_UNIQUE");
        $columns='tenant_id,shipment_kind,shipment_id,item_id';$lookup=false;$unique=[];
        foreach($indexes as $index)if($index['columns_list']===$columns){
            if((int)$index['NON_UNIQUE']===1)$lookup=true;
            else $unique[]=$index['INDEX_NAME'];
        }
        if(!$lookup)$this->db->pdo->exec('CREATE INDEX kp_custody_package_lookup ON provider_cancellation_shipment_holds(tenant_id,shipment_kind,shipment_id,item_id)');
        foreach($unique as $name){
            if(!preg_match('/^[A-Za-z0-9_]+$/D',$name)||$name==='PRIMARY')throw new \RuntimeException('Unexpected custody index.');
            $this->db->pdo->exec('ALTER TABLE provider_cancellation_shipment_holds DROP INDEX '.chr(96).$name.chr(96));
        }
    }

    public function pending(): array
    {
        $applied = array_column($this->db->all('SELECT version FROM schema_versions'),'version');
        $definitions=$this->definitions();
        // The installer commits the base marker with the initial principal. An
        // empty or damaged ledger is not permission to run incremental DDL.
        if(!in_array('1.0.0',$applied,true)||array_diff($applied,['1.0.0'],array_keys($definitions))){
            throw new HttpError(503,'Veritabanı bu Core sürümüyle uyumlu değil.');
        }
        return array_diff_key($definitions,array_fill_keys($applied,true));
    }

    public function apply(): array
    {
        Mode::validate($this->mode);
        $lock = fopen(Config::directory().'/migration.lock','c');
        if (!$lock || !flock($lock,LOCK_EX)) {
            throw new \RuntimeException('Migration lock unavailable.');
        }
        try {
            // Validate and retain every pending SQL file before any migration
            // handler or implicitly committing DDL can change the database.
            $scripts = [];
            foreach ($this->pending() as $version => $file) {
                $sql = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
                if ($sql === false || trim($sql, " \t\n\r;") === '') {
                    throw new \RuntimeException('Migration file unavailable or empty: '.$version);
                }
                $scripts[$version] = $sql;
            }
            $done = [];
            foreach ($scripts as $version => $sql) {
                if($version==='3.42.0-core') (new AccountIdentityMigration($this->db))->apply();
                if($version==='3.54.0-core') (new PerformanceIndexes($this->db))->apply();
                if($version==='3.69.0-core') (new ProviderObservationGuards($this->db))->install();
                if($version==='3.72.0-core')$this->allowMultipleCustodyClaims();
                if($version==='3.59.0-saas') (new \KodPazar\Domain\PublicSitePreviewSeed($this->db))->apply();
                if($version==='3.60.0-saas') (new \KodPazar\Domain\PublicSiteMediaRefresh($this->db))->apply();
                if($version==='3.61.0-saas') (new \KodPazar\Domain\PublicSiteBrandSeed($this->db))->apply();
                if($version==='3.62.0-saas') (new \KodPazar\Domain\PublicSiteBrandCompletion($this->db))->apply();
                if($version==='3.86.0-saas') (new \KodPazar\Domain\PublicSiteMigration($this->db))->apply();
                // MySQL DDL implicitly commits. Migration statements must be restartable.
                foreach (explode(';',$sql) as $statement) {
                    $statement=trim($statement);
                    // PHP-backed migrations have a SELECT 1 sentinel, not executable DDL.
                    // PDO::exec on a result-producing statement can leave MySQL's cursor active.
                    if($statement===''||strcasecmp($statement,'SELECT 1')===0)continue;
                    $this->db->pdo->exec($statement);
                }
                $this->db->execute('INSERT INTO schema_versions(version) VALUES(?)',[$version]);
                $done[] = $version;
            }
            return $done;
        } finally {
            flock($lock,LOCK_UN);
            fclose($lock);
        }
    }
}
