<?php
/**
 * Copia completa del database (struttura e dati) compressa in $dirDb; restano le ultime 30.
 * Usata da aggiorna.php (azione backup_db) e prima di ogni azzeramento di dati.
 */
declare(strict_types=1);

function backup_db_esegui(PDO $pdo, string $dirDb, string $schema, string $nota = ''): array
{
    @set_time_limit(600); @ini_set('memory_limit', '512M');
    if (!is_dir($dirDb) && !@mkdir($dirDb, 0750, true)) throw new RuntimeException('Impossibile creare la cartella dei backup del database.');
    if (!is_file("$dirDb/.htaccess")) @file_put_contents("$dirDb/.htaccess", "Require all denied\n");
    $nome = 'db_' . gmdate('Ymd_His') . '_schema' . $schema . ($nota !== '' ? '_' . preg_replace('/[^a-z0-9]+/i', '-', $nota) : '') . '.sql.gz';
    $gz = gzopen("$dirDb/$nome.tmp", 'wb6');
    if (!$gz) throw new RuntimeException('Impossibile scrivere il backup del database.');
    gzwrite($gz, "-- Backup IgsaFacility " . gmdate('Y-m-d H:i:s') . " UTC, schema $schema\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $tab = []; $righe = 0;
    try {
        $elenco = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($elenco as [$t]) {
            $cr = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n$cr;\n");
            $n = 0; $buf = [];
            $q = $pdo->query("SELECT * FROM `$t`", PDO::FETCH_NUM);
            foreach ($q as $r) {
                $buf[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
                if (count($buf) >= 200) { gzwrite($gz, "INSERT INTO `$t` VALUES\n" . implode(",\n", $buf) . ";\n"); $buf = []; }
                $n++;
            }
            $q->closeCursor();
            if ($buf) gzwrite($gz, "INSERT INTO `$t` VALUES\n" . implode(",\n", $buf) . ";\n");
            gzwrite($gz, "\n");
            $tab[$t] = $n; $righe += $n;
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- fine backup\n");
    } finally {
        gzclose($gz);
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
    if (!@rename("$dirDb/$nome.tmp", "$dirDb/$nome")) throw new RuntimeException('Backup del database non completato.');
    $L = glob("$dirDb/db_*.sql.gz") ?: []; sort($L);
    foreach (array_slice($L, 0, max(0, count($L) - 30)) as $vecchio) @unlink($vecchio);   // tiene gli ultimi 30
    return ['file' => $nome, 'byte' => filesize("$dirDb/$nome"), 'sha1' => sha1_file("$dirDb/$nome"), 'tabelle' => count($tab), 'righe' => $righe, 'conteggi' => $tab];
}
