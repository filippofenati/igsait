<?php
/**
 * Copia completa del database (struttura e dati) compressa in $dirDb; restano le ultime BACKUP_DB_TENERE (v311: 10).
 * Usata da aggiorna.php (azione backup_db) e prima di ogni azzeramento di dati. Dalla v192 è cifrata (lib/backup_cifra.php).
 */
declare(strict_types=1);

if (!defined('BACKUP_DB_TENERE')) define('BACKUP_DB_TENERE', 10);   // v311: copie del database conservate (prima 30)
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
        // viste (v_…): dopo le tabelle, nell'ordine in cui si usano l'una con l'altra, senza l'utente che le ha create (al ripristino le crea chi ripristina)
        $V = backup_db_viste($pdo);
        foreach ($V as $v => $sql) gzwrite($gz, "DROP TABLE IF EXISTS `$v`;\nDROP VIEW IF EXISTS `$v`;\n$sql;\n\n");
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- fine backup\n");
    } finally {
        gzclose($gz);
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
    if (!@rename("$dirDb/$nome.tmp", "$dirDb/$nome")) throw new RuntimeException('Backup del database non completato.');
    // v192: la copia si cifra subito (sul server resta solo la versione cifrata); anche le copie rimaste in chiaro
    require_once __DIR__ . '/backup_cifra.php';
    $nome = basename(backup_cifra_file("$dirDb/$nome"));
    backup_cifra_esistenti(dirname($dirDb));
    $L = glob("$dirDb/db_*.sql.gz*") ?: []; sort($L);
    foreach (array_slice($L, 0, max(0, count($L) - BACKUP_DB_TENERE)) as $vecchio) @unlink($vecchio);   // tiene gli ultimi BACKUP_DB_TENERE
    return ['file' => $nome, 'byte' => filesize("$dirDb/$nome"), 'sha1' => sha1_file("$dirDb/$nome"), 'tabelle' => count($tab), 'viste' => count($V), 'righe' => $righe, 'conteggi' => $tab];
}
/** Viste del database: nome => CREATE VIEW senza DEFINER, ordinate in modo che ogni vista venga dopo quelle che usa. */
function backup_db_viste(PDO $pdo): array
{
    $D = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_NUM) as [$v]) {
        $c = (string)$pdo->query("SHOW CREATE VIEW `$v`")->fetch(PDO::FETCH_NUM)[1];
        $D[$v] = preg_replace('/^CREATE\s+(ALGORITHM=\w+\s+)?(DEFINER=\S+\s+)?(SQL SECURITY \w+\s+)?VIEW/i', 'CREATE VIEW', $c);
    }
    $O = []; $resto = $D;
    while ($resto) {
        $fatto = false;
        foreach ($resto as $v => $sql) {
            $usa = array_filter(array_keys($resto), fn($w) => $w !== $v && str_contains($sql, "`$w`"));
            if (!$usa) { $O[$v] = $sql; unset($resto[$v]); $fatto = true; }
        }
        if (!$fatto) { $O += $resto; break; }   // dipendenze circolari (non dovrebbero esserci): nell'ordine trovato
    }
    return $O;
}
