<?php
declare(strict_types=1);

use KodPazar\\Core\\Database;

/** Reproduces the legacy latin1 connections.name collation in the Hub admin label query. */
function hubAdminCollationFixture(Database $db): void
{
    $db->pdo->exec("CREATE TEMPORARY TABLE kp_hub_connection_collation_fixture (
        connection_id BIGINT NOT NULL,
        binding_id BIGINT NOT NULL,
        sector_id BIGINT NOT NULL,
        name VARCHAR(190) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL
    ) ENGINE=InnoDB");
    $db->execute("INSERT INTO kp_hub_connection_collation_fixture(connection_id,binding_id,sector_id,name) VALUES(?,?,?,?)",[17,23,31,"Legacy connection"]);
    $row=$db->one("SELECT CONCAT('#',connection_id,' · bağ ',binding_id,' · sektör ',sector_id,' · ',CONVERT(name USING utf8mb4) COLLATE utf8mb4_unicode_ci) AS label FROM kp_hub_connection_collation_fixture WHERE connection_id=?", [17]);
    if(($row['label']??null)!=="#17 · bağ 23 · sektör 31 · Legacy connection") {
        throw new RuntimeException('Hub admin latin1-to-utf8mb4 label conversion returned unexpected content.');
    }
    fwrite(STDOUT,"PASS Hub admin legacy latin1 connection collation\n");
    $db->pdo->exec("DROP TEMPORARY TABLE kp_hub_connection_collation_fixture");
}
