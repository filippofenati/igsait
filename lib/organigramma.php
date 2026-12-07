<?php
/**
 * Organigramma e nomine (v198, schema 125).
 * - org_esterni: persone esterne all'azienda (RSPP o medico competente esterni, revisori, consulenti), facoltativamente legate a un fornitore.
 * - org_schemi: organigrammi dell'azienda: uno aziendale (uffici) e uno della sicurezza per ogni area.
 * - org_nodi: caselle dell'organigramma ad albero (padre), di tipo ufficio o ruolo; una casella può essere legata a un tipo di nomina
 *   (vi compaiono da sole le persone con quella nomina valida per l'azienda o per l'area dell'organigramma).
 * - org_nodi_persone: persone nella casella (dipendente o esterno), con responsabile e mansione.
 * - nomine_tipi / nomine / nomine_aree: elenco delle nomine (RSPP, medico competente, RLS, revisori…) con date, scadenza, ambito (azienda o aree)
 *   e documento della nomina (allegati, tipo «nomina»).
 */
declare(strict_types=1);

/** Tipi di nomina proposti a ogni azienda (si possono cambiare): codice => [nome, ambito di base, durata in mesi]. */
const NOMINE_TIPI_BASE = [
    'DDL' => ['Datore di lavoro', 'azienda', null], 'DIR' => ['Dirigente per la sicurezza', 'area', null], 'PRE' => ['Preposto', 'area', null],
    'RSPP' => ['Responsabile del servizio di prevenzione e protezione (RSPP)', 'azienda', null], 'ASPP' => ['Addetto al servizio di prevenzione e protezione (ASPP)', 'area', null],
    'MC' => ['Medico competente', 'azienda', 36], 'RLS' => ['Rappresentante dei lavoratori per la sicurezza (RLS)', 'area', 36],
    'APS' => ['Addetto al primo soccorso', 'area', 36], 'AAI' => ['Addetto antincendio ed evacuazione', 'area', 60], 'CEM' => ['Coordinatore delle emergenze', 'area', null],
    'REV' => ['Revisore legale', 'azienda', 36], 'SIN' => ['Sindaco (collegio sindacale)', 'azienda', 36], 'ODV' => ['Organismo di vigilanza (231)', 'azienda', 36],
    'DPO' => ['Responsabile della protezione dei dati (DPO)', 'azienda', null], 'RTA' => ['Responsabile tecnico / direttore tecnico', 'azienda', null],
    'PCS' => ['Persona competente per il controllo degli accessori di sollevamento', 'azienda', null],
];

/** v125: tabelle dell'organigramma e delle nomine. */
function org_tabelle(PDO $pdo, string $T): void
{
    $chi = "creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT ''";
    $pdo->exec("CREATE TABLE IF NOT EXISTS org_esterni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, nominativo VARCHAR(160) NOT NULL, qualifica VARCHAR(120) NOT NULL DEFAULT '',
        fornitore_id INT NULL, email VARCHAR(160) NOT NULL DEFAULT '', telefono VARCHAR(40) NOT NULL DEFAULT '', note VARCHAR(500) NOT NULL DEFAULT '', attivo TINYINT(1) NOT NULL DEFAULT 1, $chi,
        KEY k_orge_az (azienda_id), CONSTRAINT fk_orge_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_orge_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL,
        CONSTRAINT ck_b_org_esterni_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS org_schemi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo ENUM('aziendale', 'sicurezza') NOT NULL, area_id INT NULL,
        nome VARCHAR(160) NOT NULL, note VARCHAR(1000) NOT NULL DEFAULT '', $chi,
        UNIQUE KEY uk_orgs_area (azienda_id, tipo, area_id), CONSTRAINT fk_orgs_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_orgs_area FOREIGN KEY (area_id) REFERENCES aree(id),
        CONSTRAINT ck_orgs_tipo CHECK ((tipo = 'aziendale' AND area_id IS NULL) OR (tipo = 'sicurezza' AND area_id IS NOT NULL))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS nomine_tipi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(10) NOT NULL, nome VARCHAR(160) NOT NULL,
        ambito ENUM('azienda', 'area') NOT NULL DEFAULT 'azienda', durata_mesi SMALLINT NULL, ordine SMALLINT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, $chi,
        UNIQUE KEY uk_nomt (azienda_id, codice), CONSTRAINT fk_nomt_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT ck_nomt_durata CHECK (durata_mesi IS NULL OR durata_mesi BETWEEN 1 AND 600), CONSTRAINT ck_b_nomine_tipi_attivo CHECK (attivo IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS org_nodi (id INT AUTO_INCREMENT PRIMARY KEY, schema_id INT NOT NULL, padre_id INT NULL, tipo ENUM('ufficio', 'ruolo') NOT NULL DEFAULT 'ufficio',
        nome VARCHAR(160) NOT NULL, descrizione VARCHAR(500) NOT NULL DEFAULT '', nomina_tipo_id INT NULL, ordine SMALLINT NOT NULL DEFAULT 0, $chi,
        KEY k_orgn_s (schema_id, padre_id, ordine), CONSTRAINT fk_orgn_s FOREIGN KEY (schema_id) REFERENCES org_schemi(id) ON DELETE CASCADE,
        CONSTRAINT fk_orgn_p FOREIGN KEY (padre_id) REFERENCES org_nodi(id) ON DELETE CASCADE, CONSTRAINT fk_orgn_nt FOREIGN KEY (nomina_tipo_id) REFERENCES nomine_tipi(id)) $T");   // eliminando una casella il programma sposta prima le sottocaselle al padre
    $pdo->exec("CREATE TABLE IF NOT EXISTS org_nodi_persone (id INT AUTO_INCREMENT PRIMARY KEY, nodo_id INT NOT NULL, dipendente_id INT NULL, esterno_id INT NULL,
        responsabile TINYINT(1) NOT NULL DEFAULT 0, mansione VARCHAR(120) NOT NULL DEFAULT '', ordine SMALLINT NOT NULL DEFAULT 0,
        UNIQUE KEY uk_orgp_dip (nodo_id, dipendente_id), UNIQUE KEY uk_orgp_est (nodo_id, esterno_id),
        CONSTRAINT fk_orgp_n FOREIGN KEY (nodo_id) REFERENCES org_nodi(id) ON DELETE CASCADE, CONSTRAINT fk_orgp_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id),
        CONSTRAINT fk_orgp_est FOREIGN KEY (esterno_id) REFERENCES org_esterni(id),
        CONSTRAINT ck_orgp_uno CHECK ((dipendente_id IS NULL) <> (esterno_id IS NULL)), CONSTRAINT ck_b_org_nodi_persone_responsabile CHECK (responsabile IN (0, 1))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS nomine (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo_id INT NOT NULL, dipendente_id INT NULL, esterno_id INT NULL,
        ambito ENUM('azienda', 'area') NOT NULL DEFAULT 'azienda', data_nomina DATE NOT NULL, scadenza DATE NULL, cessata_il DATE NULL, note VARCHAR(1000) NOT NULL DEFAULT '', $chi,
        KEY k_nom_az (azienda_id, tipo_id), KEY k_nom_scad (scadenza),
        CONSTRAINT fk_nom_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_nom_t FOREIGN KEY (tipo_id) REFERENCES nomine_tipi(id),
        CONSTRAINT fk_nom_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id), CONSTRAINT fk_nom_est FOREIGN KEY (esterno_id) REFERENCES org_esterni(id),
        CONSTRAINT ck_nom_uno CHECK ((dipendente_id IS NULL) <> (esterno_id IS NULL)),
        CONSTRAINT ck_nom_date CHECK ((scadenza IS NULL OR scadenza >= data_nomina) AND (cessata_il IS NULL OR cessata_il >= data_nomina))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS nomine_aree (nomina_id INT NOT NULL, area_id INT NOT NULL, PRIMARY KEY (nomina_id, area_id), KEY k_noma_area (area_id),
        CONSTRAINT fk_noma_n FOREIGN KEY (nomina_id) REFERENCES nomine(id) ON DELETE CASCADE, CONSTRAINT fk_noma_a FOREIGN KEY (area_id) REFERENCES aree(id)) $T");
    // documento della nomina tra gli allegati
    $t = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'nomina'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'nomina') NOT NULL");
    foreach ($pdo->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) nomine_tipi_semina($pdo, (int)$az);
}
function nomine_tipi_semina(PDO $pdo, int $az): void
{
    $ins = $pdo->prepare("INSERT IGNORE INTO nomine_tipi (azienda_id, codice, nome, ambito, durata_mesi, ordine, creato_da) VALUES (?, ?, ?, ?, ?, ?, 'sistema')"); $o = 0;
    foreach (NOMINE_TIPI_BASE as $c => [$n, $a, $d]) $ins->execute([$az, $c, $n, $a, $d, $o += 10]);
}

/** Copia le caselle (e le persone) di un organigramma in un altro, mantenendo la struttura. */
function org_copia_nodi(int $da, int $a, string $chi): void
{
    $map = []; $pdo = db();
    foreach ($pdo->query("SELECT * FROM org_nodi WHERE schema_id = $da ORDER BY padre_id IS NOT NULL, id")->fetchAll() as $n) $L[] = $n;
    // in ordine: prima i padri (giro ripetuto finché tutti hanno il padre copiato)
    $rest = $L ?? []; $giri = 0;
    while ($rest && $giri++ < 50) { $ancora = [];
        foreach ($rest as $n) { if ($n['padre_id'] && !isset($map[(int)$n['padre_id']])) { $ancora[] = $n; continue; }
            $pdo->prepare('INSERT INTO org_nodi (schema_id, padre_id, tipo, nome, descrizione, nomina_tipo_id, ordine, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$a, $n['padre_id'] ? $map[(int)$n['padre_id']] : null, $n['tipo'], $n['nome'], $n['descrizione'], $n['nomina_tipo_id'], $n['ordine'], $chi]);
            $map[(int)$n['id']] = (int)$pdo->lastInsertId();
            $pdo->exec("INSERT INTO org_nodi_persone (nodo_id, dipendente_id, esterno_id, responsabile, mansione, ordine) SELECT {$map[(int)$n['id']]}, dipendente_id, esterno_id, responsabile, mansione, ordine FROM org_nodi_persone WHERE nodo_id = " . (int)$n['id']); }
        $rest = $ancora; }
}
/** Stato della nomina oggi: attiva, in_scadenza (entro 60 giorni), scaduta, cessata. */
function nomina_stato(array $n, ?string $oggi = null): string
{
    $oggi = $oggi ?: gmdate('Y-m-d');
    if ($n['cessata_il'] && $n['cessata_il'] <= $oggi) return 'cessata';
    if ($n['scadenza'] && $n['scadenza'] < $oggi) return 'scaduta';
    if ($n['scadenza'] && $n['scadenza'] <= gmdate('Y-m-d', strtotime($oggi . ' +60 days'))) return 'in_scadenza';
    return 'attiva';
}
/** Nomine dell'azienda con persona, aree, stato. $aree: solo quelle valide per l'azienda intera o per queste aree; $soloValide: niente scadute né cessate. */
function nomine_elenco(int $az, ?array $aree = null, bool $soloValide = false): array
{
    $A = []; foreach (db()->query("SELECT x.nomina_id, x.area_id, a.nome FROM nomine_aree x JOIN aree a ON a.id = x.area_id JOIN nomine n ON n.id = x.nomina_id WHERE n.azienda_id = $az") as $r)
        $A[(int)$r['nomina_id']][] = ['id' => (int)$r['area_id'], 'nome' => $r['nome']];
    $st = db()->prepare("SELECT n.*, t.codice tc, t.nome tn, t.ordine tord, CONCAT(d.cognome, ' ', d.nome) dn, d.utente_id du, e.nominativo en, e.qualifica eq,
        (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'nomina' AND x.ref_id = n.id) nall
        FROM nomine n JOIN nomine_tipi t ON t.id = n.tipo_id LEFT JOIN dipendenti d ON d.id = n.dipendente_id LEFT JOIN org_esterni e ON e.id = n.esterno_id
        WHERE n.azienda_id = ? ORDER BY t.ordine, t.nome, dn, en"); $st->execute([$az]);
    $out = [];
    foreach ($st as $n) {
        $s = nomina_stato($n); $ar = $A[(int)$n['id']] ?? [];
        if ($soloValide && in_array($s, ['scaduta', 'cessata'], true)) continue;
        if ($aree !== null && $n['ambito'] === 'area' && !array_intersect(array_column($ar, 'id'), $aree)) continue;
        $out[] = ['id' => (int)$n['id'], 'tipoId' => (int)$n['tipo_id'], 'tipoCodice' => $n['tc'], 'tipo' => $n['tn'], 'dipendenteId' => (int)($n['dipendente_id'] ?? 0), 'esternoId' => (int)($n['esterno_id'] ?? 0),
            'persona' => $n['dn'] ?? $n['en'] ?? '', 'esterno' => $n['esterno_id'] ? 1 : 0, 'qualifica' => $n['eq'] ?? '', 'ambito' => $n['ambito'], 'aree' => $ar,
            'dataNomina' => $n['data_nomina'], 'scadenza' => $n['scadenza'] ?? '', 'cessataIl' => $n['cessata_il'] ?? '', 'note' => $n['note'], 'stato' => $s, 'nAllegati' => (int)$n['nall'],
            'creatoDa' => $n['creato_da'], 'creato' => $n['creato']];
    }
    return $out;
}
/** Organigramma completo: caselle ad albero (lista con padre), persone, persone dalle nomine per le caselle legate a un tipo di nomina. */
function org_schema_json(array $s, bool $conNomine = true): array
{
    $sid = (int)$s['id'];
    $P = [];
    foreach (db()->query("SELECT p.*, CONCAT(d.cognome, ' ', d.nome) dn, d.stato ds, e.nominativo en, e.qualifica eq FROM org_nodi_persone p JOIN org_nodi n ON n.id = p.nodo_id
        LEFT JOIN dipendenti d ON d.id = p.dipendente_id LEFT JOIN org_esterni e ON e.id = p.esterno_id WHERE n.schema_id = $sid ORDER BY p.responsabile DESC, p.ordine, p.id") as $p)
        $P[(int)$p['nodo_id']][] = ['dipendenteId' => (int)($p['dipendente_id'] ?? 0), 'esternoId' => (int)($p['esterno_id'] ?? 0), 'nome' => $p['dn'] ?? $p['en'] ?? '',
            'esterno' => $p['esterno_id'] ? 1 : 0, 'qualifica' => $p['eq'] ?? '', 'responsabile' => (int)$p['responsabile'], 'mansione' => $p['mansione'], 'cessato' => ($p['ds'] ?? 'in_forza') === 'cessato' ? 1 : 0];
    $N = $conNomine ? nomine_elenco((int)$s['azienda_id'], $s['area_id'] ? [(int)$s['area_id']] : null, true) : [];
    $nodi = [];
    foreach (db()->query("SELECT n.*, t.nome tn FROM org_nodi n LEFT JOIN nomine_tipi t ON t.id = n.nomina_tipo_id WHERE n.schema_id = $sid ORDER BY n.padre_id IS NOT NULL, n.ordine, n.id") as $n) {
        // v228: nell'organigramma aziendale anche le nomine per area, con le aree tra parentesi (es. dirigente per la sicurezza di un'area)
        $dn = $n['nomina_tipo_id'] ? array_values(array_map(fn($x) => ['nome' => $x['persona'] . ($s['tipo'] === 'aziendale' && $x['ambito'] === 'area' && $x['aree'] ? ' (' . implode(', ', array_column($x['aree'], 'nome')) . ')' : ''),
                'esterno' => $x['esterno'], 'scadenza' => $x['scadenza'], 'stato' => $x['stato']],
            array_filter($N, fn($x) => $x['tipoId'] === (int)$n['nomina_tipo_id']))) : [];
        $nodi[] = ['id' => (int)$n['id'], 'padreId' => (int)($n['padre_id'] ?? 0), 'tipo' => $n['tipo'], 'nome' => $n['nome'], 'descrizione' => $n['descrizione'], 'ordine' => (int)$n['ordine'],
            'nominaTipoId' => (int)($n['nomina_tipo_id'] ?? 0), 'nominaTipo' => $n['tn'] ?? '', 'persone' => $P[(int)$n['id']] ?? [], 'daNomine' => $dn];
    }
    return ['id' => $sid, 'tipo' => $s['tipo'], 'areaId' => (int)($s['area_id'] ?? 0), 'nome' => $s['nome'], 'note' => $s['note'], 'nodi' => $nodi];
}
/** Aree delle divisioni dell'azienda (id => nome). */
function org_aree(int $az): array
{
    $st = db()->prepare('SELECT a.id, a.nome, d.nome dn FROM aree a JOIN divisioni d ON d.id = a.divisione_id WHERE d.azienda_id = ? ORDER BY d.ordine, a.nome'); $st->execute([$az]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'divisione' => $r['dn']], $st->fetchAll());
}
/** Aree di un dipendente: quella della divisione e quelle aggiuntive. */
function org_aree_dipendente(int $dip): array
{
    $A = array_map('intval', db()->query("SELECT area_id FROM dipendenti_divisioni WHERE dipendente_id = $dip AND area_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    if (tabella_esiste('str_dip_aree')) $A = array_merge($A, array_map('intval', db()->query("SELECT area_id FROM str_dip_aree WHERE dipendente_id = $dip")->fetchAll(PDO::FETCH_COLUMN)));
    return array_values(array_unique($A));
}
/** Una volta al giorno: avviso (campanella ed email) a chi gestisce l'organigramma per le nomine che scadono entro 60 o 30 giorni, oggi o sono scadute da una settimana. */
function org_avvisi(): void
{
    if (impostazione('org_avvisi_giorno', '') === gmdate('Y-m-d') || !tabella_esiste('nomine')) return;
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('org_avvisi_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d')]);
    $oggi = gmdate('Y-m-d'); $giorni = [60 => 'scade tra 60 giorni', 30 => 'scade tra 30 giorni', 0 => 'scade oggi', -7 => 'è scaduta da una settimana'];
    foreach (db()->query('SELECT id FROM aziende')->fetchAll(PDO::FETCH_COLUMN) as $az) {
        $msg = []; $nAz = (string)db()->query('SELECT nome FROM aziende WHERE id = ' . (int)$az)->fetchColumn();
        foreach (nomine_elenco((int)$az) as $n) { if ($n['cessataIl'] || !$n['scadenza']) continue;
            foreach ($giorni as $g => $t) if ($n['scadenza'] === gmdate('Y-m-d', strtotime("$oggi " . ($g >= 0 ? '+' : '') . "$g days"))) $msg[] = "{$n['tipo']} – {$n['persona']}: $t (" . date('d/m/Y', strtotime($n['scadenza'])) . ')'; }
        if (!$msg) continue;
        // destinatari: chi ha la modifica sull'organigramma in una divisione dell'azienda, e gli amministratori generali
        $U = [];
        foreach (db()->query("SELECT d.id, d.codice FROM divisioni d WHERE d.azienda_id = $az AND d.attivo = 1")->fetchAll() as $d) {
            $P = permessi_div((int)$d['id']);
            foreach (db()->query("SELECT ua.utente_id, ua.ruolo FROM utenti_accessi ua JOIN utenti u ON u.id = ua.utente_id WHERE u.attivo = 1 AND ua.divisione_id = " . (int)$d['id']) as $x)
                if (($P[$x['ruolo']]['organigramma'] ?? 'N') === 'M' && !funzione_spenta((int)$d['id'], $d['codice'], 'organigramma')) $U[(int)$x['utente_id']] = 1;
        }
        foreach (db()->query("SELECT id FROM utenti WHERE ruolo = 'admin' AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $i) $U[(int)$i] = 1;
        $testo = "Nomine in scadenza (" . $nAz . "):\n" . implode("\n", $msg);
        $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?)');
        foreach (array_keys($U) as $i) $ins->execute([$i, $az, '#organigr', mb_substr($testo, 0, 500)]);
        $em = array_filter(db()->query('SELECT email FROM utenti WHERE email <> \'\' AND id IN (' . implode(',', array_keys($U) ?: [0]) . ')')->fetchAll(PDO::FETCH_COLUMN), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($em) try { invia_email(implode(',', $em), 'Nomine in scadenza · ' . $nAz, $testo . "\n\nOrganigramma e nomine: " . (function_exists('url_app') ? url_app() : '') . '#organigr'); } catch (Throwable $e) { registra('email_errore', 'nomine: ' . mb_substr($e->getMessage(), 0, 200)); }
    }
}

/** v232: collegamenti certi tra utenti del programma e dipendenti (scheda del dipendente → Timbrature e programma → Utente del programma).
 *  Certo = nome dell'utente uguale a cognome + nome del dipendente (in qualsiasi ordine, senza accenti, spazi e maiuscole), un solo dipendente
 *  non potenziale e senza utente con quel nome nell'azienda, utente abilitato all'azienda e non ancora collegato a un dipendente dell'azienda.
 *  Poi un utente può essere collegato a un solo dipendente per azienda (indice unico). */
function dip_utenti_collega(PDO $pdo): void
{
    $nrm = fn(string $s) => preg_replace('/[^a-z]/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s));
    $log = [];
    foreach ($pdo->query('SELECT u.id, u.username, u.nome, a.azienda_id FROM utenti u JOIN utenti_aziende a ON a.utente_id = u.id WHERE u.attivo = 1')->fetchAll() as $u) {
        $az = (int)$u['azienda_id'];
        if ($pdo->query("SELECT 1 FROM dipendenti WHERE utente_id = {$u['id']} AND azienda_id = $az")->fetchColumn()) continue;
        $n = $nrm((string)$u['nome']); if (strlen($n) < 5) continue;
        $C = array_values(array_filter($pdo->query("SELECT id, cognome, nome, utente_id FROM dipendenti WHERE azienda_id = $az AND stato <> 'potenziale'")->fetchAll(),
            fn($d) => $nrm($d['cognome'] . $d['nome']) === $n || $nrm($d['nome'] . $d['cognome']) === $n));
        if (count($C) !== 1 || $C[0]['utente_id']) continue;
        $pdo->prepare('UPDATE dipendenti SET utente_id = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ? AND utente_id IS NULL')->execute([$u['id'], 'collegamento automatico utenti', $C[0]['id']]);
        $log[] = "{$u['username']} → {$C[0]['cognome']} {$C[0]['nome']} (dipendente {$C[0]['id']}, azienda $az)";
    }
    foreach ($log as $l) $pdo->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES ('sistema', 'dip_utente_collega', ?)")->execute([mb_substr($l, 0, 255)]);
    $doppi = $pdo->query('SELECT COUNT(*) FROM (SELECT azienda_id, utente_id FROM dipendenti WHERE utente_id IS NOT NULL GROUP BY azienda_id, utente_id HAVING COUNT(*) > 1) x')->fetchColumn();
    if (!(int)$doppi && !$pdo->query("SHOW INDEX FROM dipendenti WHERE Key_name = 'uk_dip_az_ut'")->fetch()) $pdo->exec('ALTER TABLE dipendenti ADD UNIQUE KEY uk_dip_az_ut (azienda_id, utente_id)');
}
