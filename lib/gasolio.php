<?php
/**
 * Registro gasolio (divisione Strade): cisterne (fisse, mobili, distributori esterni), movimenti (carichi, erogazioni ai mezzi, travasi
 * nelle cisterne mobili, cali), giacenze misurate, badge degli operatori; controllo dei consumi (anche con il GPS di Record) e adempimenti:
 * rimborso accise del gasolio commerciale (trimestrale), consuntivo annuale del deposito alle Dogane, comunicazione annuale dell'erogato
 * alla Provincia di Trento. I dati arrivano dall'Excel del software delle pompe o, dalla v248, direttamente da Titano (lib/gastitano.php, origine «software»).
 */
if (!defined('PREVISTO')) exit;

const GAS_TIPI_MOV = ['carico' => 'Carico (fornitore)', 'erogazione' => 'Erogazione', 'trasferimento' => 'Travaso in cisterna mobile', 'calo' => 'Calo tecnico', 'rettifica' => 'Rettifica'];
const GAS_ANOMALIE = [
    'km_indietro'  => ['Km inferiori al rifornimento precedente', 2],
    'km_mancanti'  => ['Km o ore motore non indicati', 1],
    'litri_errati' => ['Litri fuori scala (errore di battitura?)', 3],
    'serbatoio'    => ['Litri oltre la capacità del serbatoio', 3],
    'consumo_alto' => ['Consumo oltre il doppio del solito', 3],
    'ravvicinati'  => ['Rifornimenti ravvicinati senza km percorsi', 2],
    'gps_km'       => ['Km dichiarati diversi dal contachilometri GPS', 2],
    'gps_lontano'  => ['Il GPS non ha portato il mezzo alla cisterna quel giorno', 3],
    'gps_fermo'    => ['Il GPS non registra viaggi del mezzo quel giorno', 1],
];

/** v109: tabelle del registro gasolio. */
function gas_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_cisterne (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, codice VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL,
        tipo ENUM('fissa','mobile','esterno') NOT NULL DEFAULT 'fissa', capacita DECIMAL(10,1) NULL, codice_ditta VARCHAR(20) NOT NULL DEFAULT '', matricola VARCHAR(40) NOT NULL DEFAULT '',
        indirizzo VARCHAR(200) NOT NULL DEFAULT '', comune VARCHAR(100) NOT NULL DEFAULT '', provincia CHAR(2) NOT NULL DEFAULT '', lat DECIMAL(10,7) NULL, lon DECIMAL(10,7) NULL, raggio SMALLINT NOT NULL DEFAULT 500,
        centro_costo_id INT NULL, dogane TINYINT(1) NOT NULL DEFAULT 0, toll_deficienza DECIMAL(6,3) NOT NULL DEFAULT 0.830, toll_eccedenza DECIMAL(6,3) NOT NULL DEFAULT 5.000,
        scad_verifica DATE NULL, attiva TINYINT(1) NOT NULL DEFAULT 1, note TEXT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_gci (azienda_id, codice), CONSTRAINT fk_gci_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_gci_cdc FOREIGN KEY (centro_costo_id) REFERENCES centri_costo(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_alias (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo ENUM('cisterna','mezzo') NOT NULL, testo VARCHAR(160) NOT NULL,
        cisterna_id INT NULL, mezzo_id INT NULL, attrezzatura_id INT NULL, UNIQUE KEY u_gal (azienda_id, tipo, testo), CONSTRAINT fk_gal_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_gal_ci FOREIGN KEY (cisterna_id) REFERENCES gas_cisterne(id) ON DELETE CASCADE, CONSTRAINT fk_gal_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE CASCADE,
        CONSTRAINT fk_gal_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_badge (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, badge VARCHAR(20) NOT NULL, nome VARCHAR(120) NOT NULL DEFAULT '', dipendente_id INT NULL,
        attivo TINYINT(1) NOT NULL DEFAULT 1, UNIQUE KEY u_gbd (azienda_id, badge), CONSTRAINT fk_gbd_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_gbd_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_movimenti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, cisterna_id INT NOT NULL, data DATE NOT NULL, ora TIME NULL,
        tipo ENUM('carico','erogazione','trasferimento','calo','rettifica') NOT NULL, litri DECIMAL(10,2) NOT NULL, mezzo_id INT NULL, attrezzatura_id INT NULL, cisterna_dest_id INT NULL,
        destinatario VARCHAR(160) NOT NULL DEFAULT '', badge_id INT NULL, dipendente_id INT NULL, km INT UNSIGNED NULL, ore_motore DECIMAL(9,1) NULL,
        fornitore_id INT NULL, fornitore VARCHAR(160) NOT NULL DEFAULT '', das VARCHAR(40) NOT NULL DEFAULT '', documento VARCHAR(60) NOT NULL DEFAULT '', ordine VARCHAR(40) NOT NULL DEFAULT '',
        prezzo DECIMAL(9,4) NULL, note VARCHAR(500) NOT NULL DEFAULT '', anomalie VARCHAR(255) NOT NULL DEFAULT '', origine ENUM('manuale','excel','software') NOT NULL DEFAULT 'manuale',
        chiave CHAR(40) NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_gmv_ch (azienda_id, chiave), KEY k_gmv_data (azienda_id, data), KEY k_gmv_ci (cisterna_id, data), KEY k_gmv_mz (mezzo_id, data), KEY k_gmv_dest (cisterna_dest_id, data),
        CONSTRAINT fk_gmv_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_gmv_ci FOREIGN KEY (cisterna_id) REFERENCES gas_cisterne(id),
        CONSTRAINT fk_gmv_dest FOREIGN KEY (cisterna_dest_id) REFERENCES gas_cisterne(id), CONSTRAINT fk_gmv_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE SET NULL,
        CONSTRAINT fk_gmv_at FOREIGN KEY (attrezzatura_id) REFERENCES attrezzature(id) ON DELETE SET NULL, CONSTRAINT fk_gmv_bd FOREIGN KEY (badge_id) REFERENCES gas_badge(id) ON DELETE SET NULL,
        CONSTRAINT fk_gmv_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE SET NULL, CONSTRAINT fk_gmv_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_misure (id INT AUTO_INCREMENT PRIMARY KEY, cisterna_id INT NOT NULL, data DATE NOT NULL, litri DECIMAL(10,2) NOT NULL, note VARCHAR(255) NOT NULL DEFAULT '',
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY u_gms (cisterna_id, data), CONSTRAINT fk_gms_ci FOREIGN KEY (cisterna_id) REFERENCES gas_cisterne(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mezzi_gasolio (mezzo_id INT PRIMARY KEY, serbatoio DECIMAL(7,1) NULL, unita ENUM('km','ore') NOT NULL DEFAULT 'km', consumo_rif DECIMAL(7,2) NULL,
        accise TINYINT(1) NOT NULL DEFAULT 0, titolo_possesso VARCHAR(160) NOT NULL DEFAULT '', possesso_dal DATE NULL, possesso_al DATE NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        CONSTRAINT fk_mgs_mz FOREIGN KEY (mezzo_id) REFERENCES mezzi(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_dichiarazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo ENUM('accise','dogane','trento') NOT NULL, anno SMALLINT NOT NULL,
        periodo TINYINT NOT NULL DEFAULT 0, cisterna_id INT NULL, stato ENUM('bozza','inviata') NOT NULL DEFAULT 'bozza', dati MEDIUMTEXT NULL, protocollo VARCHAR(60) NOT NULL DEFAULT '', inviata DATE NULL,
        note TEXT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_gdc (azienda_id, tipo, anno, periodo), CONSTRAINT fk_gdc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_gdc_ci FOREIGN KEY (cisterna_id) REFERENCES gas_cisterne(id) ON DELETE SET NULL) $T");
}

/* ---------------- anagrafiche ---------------- */

/** Chiave per riconoscere una cisterna dal testo del software delle pompe («CISTERNA S. MICHELE POMPA 4 SX» = «S.MICHELE POMPA 4 SX», «TRASPO 258 LT - MATR. 22980» = «MAT.22980-258LT»). */
function gas_chiave_pompa(string $t): string
{
    $u = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $t)));
    if (preg_match('/MATR?\.?\s*(\d{3,6})/', $u, $m)) return 'MAT' . $m[1];
    $u = preg_replace('/^CISTERNA\s+/', '', $u);
    if (str_contains($u, 'CASTEL D') || str_contains($u, "CA' BRUSA")) return 'CASTEL D AZZANO';
    if (str_contains($u, 'Q8')) return 'Q8';
    if (preg_match('/S\.?\s*MICHELE/', $u)) return 'S.MICHELE';
    return preg_replace('/[^A-Z0-9]+/', ' ', $u);
}
/** Cisterne note dai registri e dalle comunicazioni (si creano alla prima importazione se mancano): chiave => dati. */
const GAS_CISTERNE_NOTE = [
    'S.MICHELE'       => ['RAV', "Ravenna - Via Sant'Egidio (pompa 4 SX)", 'fissa', null, 'IT00RAY00858M', 'Ravenna', 'RA', 1],
    'FIESSO'          => ['FIE', 'Fiesso Umbertiano', 'fissa', null, 'IT00ROY00544F', 'Fiesso Umbertiano', 'RO', 1],
    'ROMAGNANO SESIA' => ['ROM', 'Romagnano Sesia', 'fissa', null, '', 'Romagnano Sesia', 'NO', 0],
    'OLGIATE'         => ['OLG', 'Olgiate', 'fissa', null, '', 'Olgiate Olona', 'VA', 0],
    'CASTEL D AZZANO' => ['VER', "Verona - Str. di Ca' Brusà, Castel d'Azzano", 'fissa', null, '', "Castel d'Azzano", 'VR', 0],
    'ALFONSINE'       => ['ALF', 'Alfonsine', 'fissa', null, '', 'Alfonsine', 'RA', 0],
    'VALSAMOGGIA'     => ['VAL', 'Valsamoggia', 'fissa', null, '', 'Valsamoggia', 'BO', 0],
    'MAT17625'        => ['M17625', 'Brennero - cisterna mobile matr. 17625', 'mobile', 626, '', 'Trento', 'TN', 0],
    'Q8'              => ['Q8', 'Stazione di servizio Q8', 'esterno', null, '', '', '', 0],
];
/** Trova (o crea, se $crea) la cisterna di un testo del software; ritorna [id, creata]. */
function gas_cisterna(int $az, string $testo, bool $crea, string $chi, array &$cache): array
{
    $t = trim($testo); if ($t === '') return [null, false];
    if (array_key_exists($t, $cache)) return [$cache[$t], false];
    $pdo = db();
    $st = $pdo->prepare("SELECT cisterna_id FROM gas_alias WHERE azienda_id = ? AND tipo = 'cisterna' AND testo = ?"); $st->execute([$az, $t]);
    if ($id = $st->fetchColumn()) return [$cache[$t] = (int)$id, false];
    $k = gas_chiave_pompa($t); $nota = GAS_CISTERNE_NOTE[$k] ?? null;
    $cod = $nota[0] ?? (preg_match('/^MAT(\d+)/', $k, $m) ? 'M' . $m[1] : mb_substr(preg_replace('/[^A-Z0-9]/', '', $k), 0, 20));
    $st = $pdo->prepare('SELECT id FROM gas_cisterne WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $id = (int)$st->fetchColumn();
    $creata = false;
    if (!$id) {
        if (!$crea) return [$cache[$t] = -1, true];   // nella prova: sarebbe creata
        $tipo = $nota[2] ?? (preg_match('/^MAT|MOBILE|TANK|ROSSA|TRASPO/', $k . ' ' . mb_strtoupper($t)) ? 'mobile' : 'fissa');
        $cap = $nota[3] ?? (preg_match('/(\d{3,5})\s*LT/i', $t, $m) ? (float)$m[1] : null);
        $pdo->prepare('INSERT INTO gas_cisterne (azienda_id, codice, nome, tipo, capacita, codice_ditta, matricola, comune, provincia, dogane, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
            ->execute([$az, $cod, $nota[1] ?? maiusc_ragione($t), $tipo, $cap, $nota[4] ?? '', preg_match('/^MAT(\d+)/', $k, $m) ? $m[1] : '', $nota[5] ?? '', $nota[6] ?? '', $nota[7] ?? 0, $chi]);
        $id = (int)$pdo->lastInsertId(); $creata = true;
    }
    $pdo->prepare("INSERT IGNORE INTO gas_alias (azienda_id, tipo, testo, cisterna_id) VALUES (?, 'cisterna', ?, ?)")->execute([$az, $t, $id]);
    return [$cache[$t] = $id, $creata];
}
/** Categorie di Project misurate a km (autocarri, autovetture, motocicli, rimorchi); le altre (macchine operatrici, escavatori, pale, carrelli…) a ore motore. */
const GAS_CAT_KM = ['AC', 'AV', 'MO', 'RS'];
function gas_unita(?string $cat, ?array $g): string { if ($g && !empty($g['unita_impostata'])) return $g['unita']; return in_array(substr((string)$cat, 0, 2), GAS_CAT_KM, true) || $cat === null || $cat === '' ? 'km' : 'ore'; }
/** Targa scritta senza spazi (AB123CD) per confrontare. */
function gas_targa(string $t): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t)); }

/* ---------------- importazione dall'Excel del software delle pompe ---------------- */

/**
 * Righe del registro (DATA, TIPO MOVIMENTO, OPERATORE, TARGA E MODELLO, CODICE PROJECT, KM, QUANTITA' EROGATA, RESIDUO, POMPA/DEPOSITO, €/LT).
 * Ogni riga ha una chiave: reimportare lo stesso file non duplica nulla. $scrivi = false: solo il rapporto (prova).
 */
function gas_importa(int $az, array $righe, bool $scrivi, string $chi): array
{
    $pdo = db(); $n = ['righe' => count($righe), 'nuovi' => 0, 'gia' => 0, 'misure' => 0, 'scartate' => 0, 'cisterneNuove' => [], 'senzaMezzo' => [], 'badgeNuovi' => 0, 'perTipo' => []];
    $C = []; $occ = [];
    // mezzi e attrezzature per codice Project e targa
    $MP = $MT = $AP = [];
    foreach ($pdo->query("SELECT id, codice_project, targa FROM mezzi WHERE azienda_id = $az") as $r) { if ($r['codice_project']) $MP[ltrim($r['codice_project'], "'")] = (int)$r['id']; if ($r['targa']) $MT[gas_targa($r['targa'])] = (int)$r['id']; }
    foreach ($pdo->query("SELECT id, codice_project FROM attrezzature WHERE azienda_id = $az AND codice_project IS NOT NULL") as $r) $AP[ltrim($r['codice_project'], "'")] = (int)$r['id'];
    $AL = []; foreach ($pdo->query("SELECT testo, mezzo_id, attrezzatura_id FROM gas_alias WHERE azienda_id = $az AND tipo = 'mezzo'") as $r) $AL[$r['testo']] = $r;
    $BD = []; foreach ($pdo->query("SELECT id, badge, dipendente_id FROM gas_badge WHERE azienda_id = $az") as $r) $BD[$r['badge']] = $r;
    $DIP = []; foreach ($pdo->query("SELECT id, nominativo_norm FROM dipendenti WHERE azienda_id = $az") as $r) $DIP[$r['nominativo_norm']][] = (int)$r['id'];
    $FO = []; foreach ($pdo->query("SELECT id, ragione_sociale FROM fornitori WHERE azienda_id = $az") as $r) $FO[] = [mb_strtoupper(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $r['ragione_sociale'])), (int)$r['id']];
    $chiavi = array_flip($pdo->query("SELECT chiave FROM gas_movimenti WHERE azienda_id = $az AND chiave IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    // v248: movimenti già arrivati da Titano (origine «software»): la stessa operazione nell'Excel non si importa una seconda volta
    $SW = []; foreach ($pdo->query("SELECT data, cisterna_id, litri, tipo FROM gas_movimenti WHERE azienda_id = $az AND origine = 'software'") as $x) { $k = $x['data'] . '|' . $x['cisterna_id'] . '|' . number_format((float)$x['litri'], 2, '.', '') . '|' . ($x['tipo'] === 'carico' ? 'C' : 'R'); $SW[$k] = ($SW[$k] ?? 0) + 1; }
    $ins = $pdo->prepare('INSERT INTO gas_movimenti (azienda_id, cisterna_id, data, ora, tipo, litri, mezzo_id, attrezzatura_id, cisterna_dest_id, destinatario, badge_id, dipendente_id, km, fornitore_id, fornitore, das, documento, ordine, prezzo, note, origine, chiave, creato, creato_da)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $mis = $pdo->prepare('INSERT INTO gas_misure (cisterna_id, data, litri, note, creato, creato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE litri = VALUES(litri)');
    if ($scrivi) $pdo->beginTransaction();
    try {
        foreach ($righe as $r) {
            $data = substr((string)($r['data'] ?? ''), 0, 10); $tipoX = mb_strtolower(trim((string)($r['tipo'] ?? ''))); $dest = trim((string)($r['mezzo'] ?? ''));
            $pompa = trim((string)($r['pompa'] ?? '')); $litri = round((float)str_replace(',', '.', (string)($r['litri'] ?? 0)), 2);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || $pompa === '') { $n['scartate']++; continue; }
            [$ci, $nuova] = gas_cisterna($az, $pompa, $scrivi, $chi, $C); if ($nuova) $n['cisterneNuove'][gas_chiave_pompa($pompa)][$pompa] = 1;
            if (stripos($dest, 'GIACENZA') === 0) {   // giacenza di inizio anno: misura della cisterna
                if (($r['residuo'] ?? '') !== '' && $r['residuo'] !== null) { $n['misure']++; if ($scrivi && $ci > 0) $mis->execute([$ci, $data, round((float)$r['residuo'], 2), mb_substr($dest, 0, 255), $chi]); }
                continue;
            }
            if (!in_array($tipoX, ['rifornimento', 'carico'], true)) { $n['scartate']++; continue; }
            $op = trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', (string)($r['operatore'] ?? ''))));
            $k = sha1(implode('|', [$data, $tipoX, gas_chiave_pompa($pompa), $dest, (string)($r['codice'] ?? ''), (string)($r['km'] ?? ''), $litri, $op]));
            $occ[$k] = ($occ[$k] ?? 0) + 1; $chiave = sha1($k . '#' . $occ[$k]);   // righe identiche nello stesso file: si tengono tutte
            if (isset($chiavi[$chiave])) { $n['gia']++; continue; }
            $ks = $data . '|' . $ci . '|' . number_format($litri, 2, '.', '') . '|' . ($tipoX === 'carico' ? 'C' : 'R'); if (!empty($SW[$ks])) { $SW[$ks]--; $n['gia']++; continue; }
            // operatore e badge
            $badgeId = $dipId = null;
            if ($op !== '') { $nome = trim(preg_replace('/\(Badge\s*\d+\)/i', '', $op)); $dk = norm_nome($nome); $dipId = count($DIP[$dk] ?? []) === 1 ? $DIP[$dk][0] : null;
                if (preg_match('/Badge\s*(\d+)/i', $op, $m)) { $b = ltrim($m[1], '0') ?: '0';
                    if (!isset($BD[$b])) { $n['badgeNuovi']++; $BD[$b] = ['id' => null, 'badge' => $b, 'dipendente_id' => $dipId];
                        if ($scrivi) { $pdo->prepare('INSERT INTO gas_badge (azienda_id, badge, nome, dipendente_id) VALUES (?, ?, ?, ?)')->execute([$az, $b, mb_substr(maiusc_nome($nome), 0, 120), $dipId]); $BD[$b]['id'] = (int)$pdo->lastInsertId(); } }
                    $badgeId = $BD[$b]['id']; $dipId = $dipId ?? ($BD[$b]['dipendente_id'] ? (int)$BD[$b]['dipendente_id'] : null); } }
            $v = ['tipo' => 'erogazione', 'mezzo' => null, 'attr' => null, 'dest' => null, 'forn' => null, 'fornT' => '', 'das' => '', 'doc' => '', 'ord' => '', 'km' => null];
            if ($tipoX === 'carico') {
                $v['tipo'] = 'carico';
                if (preg_match('/ORDINE\s+(\S+)/i', $dest, $m)) $v['ord'] = $m[1];
                if (preg_match('/DAS\s*N\.?\s*(\S+)/i', $dest, $m) && !str_contains($m[1], '…') && !str_contains($m[1], '...')) $v['das'] = mb_substr($m[1], 0, 40);
                if (preg_match('/DOCUMENTO\s+(\S+)/i', $dest, $m) && !preg_match('/^[.…]+$/u', $m[1])) $v['doc'] = mb_substr($m[1], 0, 60);
                if (preg_match('/RIFORNIMENTO\s+(?:CISTERNA\s+)?(.+?)\s+-\s+DAS/i', $dest, $m)) { $v['fornT'] = mb_substr(trim($m[1]), 0, 160); $fu = mb_strtoupper(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $v['fornT']));
                    $w = preg_split('/\s+/', trim($fu)); $w = implode(' ', array_slice($w, 0, 2));
                    foreach ($FO as [$rs, $fid]) if ($w !== '' && str_starts_with(trim($rs), $w)) { $v['forn'] = $fid; break; } }
            } else {
                $cod = trim((string)($r['codice'] ?? '')); $dk = gas_chiave_pompa($dest);
                if (preg_match('/^MAT\d+$/', $dk) && (str_starts_with(mb_strtoupper($dest), 'MAT') || str_contains(mb_strtoupper($dest), 'TRASPO')) && !preg_match('/ESCAV|IDROPUL|MINI|PALA|RULLO/i', $dest)) {   // travaso in cisterna mobile
                    [$cd, $nd] = gas_cisterna($az, $dest, $scrivi, $chi, $C); if ($nd) $n['cisterneNuove'][gas_chiave_pompa($dest)][$dest] = 1; $v['tipo'] = 'trasferimento'; $v['dest'] = $cd > 0 ? $cd : null;
                } elseif (preg_match('/^CIST\.|TANK/i', $dest)) {
                    [$cd, $nd] = gas_cisterna($az, $dest, $scrivi, $chi, $C); if ($nd) $n['cisterneNuove'][gas_chiave_pompa($dest)][$dest] = 1; $v['tipo'] = 'trasferimento'; $v['dest'] = $cd > 0 ? $cd : null;
                } else {
                    if (isset($AL[$dest])) { $v['mezzo'] = $AL[$dest]['mezzo_id'] ? (int)$AL[$dest]['mezzo_id'] : null; $v['attr'] = $AL[$dest]['attrezzatura_id'] ? (int)$AL[$dest]['attrezzatura_id'] : null; }
                    elseif ($cod !== '' && isset($MP[$cod])) $v['mezzo'] = $MP[$cod];
                    elseif ($cod !== '' && isset($AP[$cod])) $v['attr'] = $AP[$cod];
                    else { $tg = gas_targa(strtok($dest, ' _') ?: ''); if (isset($MT[$tg])) $v['mezzo'] = $MT[$tg]; }
                    if (!$v['mezzo'] && !$v['attr']) $n['senzaMezzo'][$dest] = ($n['senzaMezzo'][$dest] ?? 0) + 1;
                    $km = (int)round((float)($r['km'] ?? 0)); $v['km'] = $km > 0 ? $km : null;
                }
            }
            $n['nuovi']++; $n['perTipo'][$v['tipo']] = ($n['perTipo'][$v['tipo']] ?? 0) + 1;
            if ($scrivi) { $pz = isset($r['prezzo']) && is_numeric($r['prezzo']) && (float)$r['prezzo'] > 0 && (float)$r['prezzo'] < 10 ? round((float)$r['prezzo'], 4) : null;
                $ins->execute([$az, $ci, $data, null, $v['tipo'], $litri, $v['mezzo'], $v['attr'], $v['dest'], mb_substr($dest, 0, 160), $badgeId, $dipId, $v['km'], $v['forn'], $v['fornT'], $v['das'], $v['doc'], $v['ord'], $pz, '', 'excel', $chiave, $chi]); }
        }
        if ($scrivi) $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    arsort($n['senzaMezzo']); $n['nSenzaMezzo'] = array_sum($n['senzaMezzo']); $n['senzaMezzo'] = array_slice($n['senzaMezzo'], 0, 40, true); $n['cisterneNuove'] = array_map(fn($k, $v) => ['chiave' => $k, 'nome' => GAS_CISTERNE_NOTE[$k][1] ?? array_key_first($v), 'testi' => array_keys($v)], array_keys($n['cisterneNuove']), $n['cisterneNuove']);
    return $n;
}

/* ---------------- controlli ---------------- */

/** Distanza in metri tra due punti. */
function gas_dist(float $a, float $b, float $c, float $d): float { $r = 6371000; $x = deg2rad($c - $a); $y = deg2rad($d - $b); $h = sin($x / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($c)) * sin($y / 2) ** 2; return 2 * $r * asin(min(1, sqrt($h))); }

/**
 * Ricalcola le anomalie delle erogazioni ai mezzi dal $dal al $al: km (indietro, mancanti, diversi dal contachilometri GPS), serbatoio, consumo rispetto al solito
 * del mezzo (mediana dei 12 mesi o consumo di riferimento), rifornimenti ravvicinati, posizione GPS del mezzo rispetto alla cisterna e viaggi del giorno.
 */
function gas_controlla(int $az, string $dal, string $al): array
{
    $pdo = db(); $da12 = date('Y-m-d', strtotime("$dal -12 months"));
    $CI = []; foreach ($pdo->query("SELECT id, tipo, lat, lon, raggio, capacita FROM gas_cisterne WHERE azienda_id = $az") as $c) $CI[(int)$c['id']] = $c;
    $MG = []; foreach ($pdo->query("SELECT x.id, x.categoria_project cat, g.serbatoio, g.unita, g.consumo_rif, g.mezzo_id unita_impostata FROM mezzi x LEFT JOIN mezzi_gasolio g ON g.mezzo_id = x.id WHERE x.azienda_id = $az") as $g) $MG[(int)$g['id']] = $g;
    $up = $pdo->prepare('UPDATE gas_movimenti SET anomalie = ? WHERE id = ?'); $tot = []; $cambiate = 0;
    $segna = function (int $id, array $a) use ($up, &$tot, &$cambiate) { $up->execute([implode(',', $a), $id]); foreach ($a as $x) $tot[$x] = ($tot[$x] ?? 0) + 1; $cambiate++; };
    // litri fuori scala su erogazioni senza mezzo e travasi (capacità della cisterna ricevente)
    $q = $pdo->prepare("SELECT id, tipo, litri, cisterna_dest_id FROM gas_movimenti WHERE azienda_id = ? AND data BETWEEN ? AND ? AND (tipo = 'trasferimento' OR (tipo = 'erogazione' AND mezzo_id IS NULL))"); $q->execute([$az, $dal, $al]);
    foreach ($q as $r) { $cap = $r['cisterna_dest_id'] ? (float)($CI[(int)$r['cisterna_dest_id']]['capacita'] ?? 0) : 0;
        $segna((int)$r['id'], (float)$r['litri'] > ($cap ? $cap * 1.05 : 1500) ? ['litri_errati'] : []); }
    $st = $pdo->prepare("SELECT id, cisterna_id, data, litri, mezzo_id, km FROM gas_movimenti WHERE azienda_id = ? AND tipo = 'erogazione' AND mezzo_id IS NOT NULL AND data BETWEEN ? AND ? ORDER BY mezzo_id, data, km IS NULL, km, id");
    $st->execute([$az, $da12, $al]); $per = []; foreach ($st as $r) $per[(int)$r['mezzo_id']][] = $r;
    // GPS: viaggi del giorno per mezzo (odometro di fine giornata, posizioni di partenza e arrivo)
    $G = []; $q = $pdo->prepare('SELECT mezzo_id, data, km_fine, lat_inizio, lon_inizio, lat_fine, lon_fine FROM str_gps WHERE azienda_id = ? AND mezzo_id IS NOT NULL AND data BETWEEN ? AND ?'); $q->execute([$az, date('Y-m-d', strtotime("$dal -7 days")), $al]);
    foreach ($q as $g) { $x = &$G[(int)$g['mezzo_id']][$g['data']]; $x['n'] = ($x['n'] ?? 0) + 1; if ($g['km_fine'] !== null) $x['odo'] = max($x['odo'] ?? 0, (float)$g['km_fine']); $x['p'][] = [$g['lat_inizio'], $g['lon_inizio']]; $x['p'][] = [$g['lat_fine'], $g['lon_fine']]; unset($x); }
    foreach ($per as $mz => $L) {
        $g = $MG[$mz] ?? null; $u = gas_unita($g['cat'] ?? null, $g); $min = $u === 'km' ? 50 : 5; $fat = $u === 'km' ? 100 : 1;   // l/100 km oppure l/ora
        $cons = []; $prev = null; foreach ($L as $r) { if ($r['km'] && $prev && $prev['km'] && $r['km'] - $prev['km'] >= $min && $r['km'] - $prev['km'] < 5000) $cons[] = (float)$r['litri'] / ($r['km'] - $prev['km']) * $fat; if ($r['km']) $prev = $r; }
        sort($cons); $med = $g['consumo_rif'] ?? ($cons ? $cons[intdiv(count($cons), 2)] : null);
        $gpsVicino = function (string $d) use ($G, $mz) { for ($i = -3; $i <= 3; $i++) if (isset($G[$mz][date('Y-m-d', strtotime("$d $i days"))])) return true; return false; };   // il GPS del mezzo funzionava in quei giorni
        $prev = null; $prevAny = null;
        foreach ($L as $r) {
            if ($r['data'] >= $dal) { $a = [];
                $lim = !empty($g['serbatoio']) ? (float)$g['serbatoio'] * 1.05 : 1500;
                if ((float)$r['litri'] > $lim) $a[] = !empty($g['serbatoio']) && (float)$r['litri'] < 1500 ? 'serbatoio' : 'litri_errati';
                if (!$r['km']) $a[] = 'km_mancanti';
                if ($r['km'] && $prev && $r['km'] < $prev['km']) $a[] = 'km_indietro';
                if ($r['km'] && $prev && $prev['km'] && $r['km'] > $prev['km']) { $d = $r['km'] - $prev['km'];
                    if ($d >= $min && $med && count($cons) >= 4 && (float)$r['litri'] / $d * $fat > $med * 2) $a[] = 'consumo_alto';
                    if ($d < $min / 5 && $prevAny && $prevAny['data'] === $r['data'] && (float)$r['litri'] > 20) $a[] = 'ravvicinati'; }
                if ($gpsVicino($r['data'])) { $gd = $G[$mz][$r['data']] ?? null;
                    if (!$gd) $a[] = 'gps_fermo';
                    else {
                        if ($u === 'km' && $r['km'] && isset($gd['odo']) && abs($r['km'] - $gd['odo']) > max(150, $gd['odo'] * 0.03)) $a[] = 'gps_km';
                        $c = $CI[(int)$r['cisterna_id']] ?? null;
                        if ($c && $c['tipo'] === 'fissa' && $c['lat'] !== null) { $vicino = false;
                            foreach ($gd['p'] as [$la, $lo]) if ($la !== null && gas_dist((float)$la, (float)$lo, (float)$c['lat'], (float)$c['lon']) <= max(300, (int)$c['raggio'])) { $vicino = true; break; }
                            if (!$vicino) $a[] = 'gps_lontano'; }
                    } }
                $segna((int)$r['id'], $a);
            }
            if ($r['km'] && (float)$r['litri'] < 1500) $prev = $r; $prevAny = $r;
        }
    }
    return ['controllate' => $cambiate, 'anomalie' => $tot];
}

/* ---------------- consumi e bilanci ---------------- */

/**
 * Consumi per mezzo nel periodo: litri erogati, km dichiarati (dal rifornimento precedente al periodo all'ultimo del periodo), km del GPS,
 * litri/100 km con i km dichiarati e con quelli del GPS, riferimento (consumo del mezzo o mediana dei mezzi della stessa categoria), scostamento.
 */
function gas_consumi(int $az, string $dal, string $al): array
{
    $pdo = db(); $o = [];
    $st = $pdo->prepare("SELECT mezzo_id, data, litri, km, anomalie FROM gas_movimenti WHERE azienda_id = ? AND tipo = 'erogazione' AND mezzo_id IS NOT NULL AND data BETWEEN ? AND ? ORDER BY mezzo_id, data, km IS NULL, km, id");
    $st->execute([$az, date('Y-m-d', strtotime("$dal -12 months")), $al]); $per = []; foreach ($st as $r) $per[(int)$r['mezzo_id']][] = $r;
    if (!$per) return [];
    $ids = implode(',', array_keys($per));
    $gps = []; foreach ($pdo->query("SELECT mezzo_id, SUM(km) km, COUNT(DISTINCT data) gg FROM str_gps WHERE azienda_id = $az AND mezzo_id IN ($ids) AND data BETWEEN " . $pdo->quote($dal) . " AND " . $pdo->quote($al) . " GROUP BY mezzo_id") as $r) $gps[(int)$r['mezzo_id']] = $r;
    $MZ = []; foreach ($pdo->query("SELECT x.id, x.codice, x.targa, x.descrizione, x.categoria_project cat, g.consumo_rif, g.unita, g.serbatoio, g.mezzo_id unita_impostata FROM mezzi x LEFT JOIN mezzi_gasolio g ON g.mezzo_id = x.id WHERE x.id IN ($ids)") as $r) $MZ[(int)$r['id']] = $r;
    foreach ($per as $id => $L) { $m = $MZ[$id] ?? null; if (!$m) continue;
        $u = gas_unita($m['cat'], $m); $fat = $u === 'km' ? 100 : 1; $max = $u === 'km' ? 3000 : 300;
        // consumo sui tratti tra due rifornimenti con contatore coerente: litri del secondo rifornimento / km (o ore) del tratto
        $lt = 0.0; $n = 0; $nan = 0; $lv = 0.0; $dv = 0; $ls = 0.0; $ds = 0; $prev = null;   // periodo e storico (12 mesi prima)
        foreach ($L as $r) { $in = $r['data'] >= $dal;
            if ($in) { $lt += (float)$r['litri']; $n++; if ($r['anomalie'] !== '') $nan++; }
            if ($r['km'] && (float)$r['litri'] < 1500) { if ($prev && $r['km'] > $prev['km'] && $r['km'] - $prev['km'] <= $max) { if ($in) { $lv += (float)$r['litri']; $dv += $r['km'] - $prev['km']; } else { $ls += (float)$r['litri']; $ds += $r['km'] - $prev['km']; } } $prev = $r; } }
        if (!$n) continue;
        $kmg = $u === 'km' && isset($gps[$id]) && $gps[$id]['km'] !== null ? round((float)$gps[$id]['km']) : null;
        $o[] = ['mezzoId' => $id, 'codice' => $m['codice'], 'targa' => $m['targa'], 'descrizione' => $m['descrizione'], 'categoria' => $m['cat'], 'unita' => $u, 'litri' => round($lt, 1), 'rifornimenti' => $n,
            'kmDichiarati' => $dv ?: null, 'litriTratti' => round($lv, 1), 'kmGps' => $kmg, 'giorniGps' => isset($gps[$id]) ? (int)$gps[$id]['gg'] : 0,
            'l100' => $dv ? round($lv / $dv * $fat, 2) : null, 'l100Gps' => $kmg ? round($lt / $kmg * 100, 1) : null, 'rif' => $m['consumo_rif'] !== null ? (float)$m['consumo_rif'] : null,
            'storico' => $ds >= ($u === 'km' ? 500 : 30) ? round($ls / $ds * $fat, 2) : null, 'anomalie' => $nan];
    }
    // riferimento di categoria: mediana dei mezzi della stessa categoria e unità (solo mezzi con almeno 300 km o 20 ore nei tratti)
    $cat = []; foreach ($o as $x) if ($x['l100'] && $x['categoria'] && $x['kmDichiarati'] >= ($x['unita'] === 'km' ? 300 : 20)) $cat[$x['categoria'] . '|' . $x['unita']][] = $x['l100'];
    foreach ($cat as &$v) { sort($v); $v = count($v) >= 3 ? $v[intdiv(count($v), 2)] : null; } unset($v);
    foreach ($o as &$x) { $x['rifCategoria'] = $cat[$x['categoria'] . '|' . $x['unita']] ?? null; $ref = $x['rif'] ?? $x['storico'] ?? $x['rifCategoria']; $x['riferimento'] = $ref; $v = $x['l100'];
        $x['scostamento'] = $ref && $v && $x['kmDichiarati'] >= ($x['unita'] === 'km' ? 300 : 20) ? round(($v - $ref) / $ref * 100) : null; } unset($x);
    usort($o, fn($a, $b) => ($b['scostamento'] ?? -999) <=> ($a['scostamento'] ?? -999));
    return $o;
}
/**
 * Bilancio di una cisterna (registro di carico e scarico): rimanenza iniziale (misura effettiva alla vigilia del periodo, altrimenti contabile), carichi
 * (fornitori e travasi ricevuti), erogato (ai mezzi e travasi alle cisterne mobili), cali, rimanenza contabile ed effettiva (ultima misura), differenza e tolleranze.
 */
function gas_bilancio(int $cid, string $dal, string $al): array
{
    $pdo = db(); $c = $pdo->query("SELECT * FROM gas_cisterne WHERE id = $cid")->fetch(); if (!$c) errore('Cisterna non trovata.');
    $mis = fn(string $d) => $pdo->query("SELECT data, litri FROM gas_misure WHERE cisterna_id = $cid AND data = " . $pdo->quote($d))->fetch();
    $vig = date('Y-m-d', strtotime("$dal -1 day")); $m0 = $mis($vig);
    $mov = function (string $a, string $b) use ($pdo, $cid) {
        $r = $pdo->query("SELECT SUM(CASE WHEN tipo = 'carico' AND cisterna_id = $cid THEN litri ELSE 0 END) car, SUM(CASE WHEN tipo = 'trasferimento' AND cisterna_dest_id = $cid THEN litri ELSE 0 END) tin,
            SUM(CASE WHEN tipo = 'erogazione' AND cisterna_id = $cid THEN litri ELSE 0 END) ero, SUM(CASE WHEN tipo = 'trasferimento' AND cisterna_id = $cid THEN litri ELSE 0 END) tout,
            SUM(CASE WHEN tipo = 'calo' AND cisterna_id = $cid THEN litri ELSE 0 END) cali, SUM(CASE WHEN tipo = 'rettifica' AND cisterna_id = $cid THEN litri ELSE 0 END) ret
            FROM gas_movimenti WHERE (cisterna_id = $cid OR cisterna_dest_id = $cid) AND data BETWEEN " . $pdo->quote($a) . ' AND ' . $pdo->quote($b))->fetch(); return array_map('floatval', $r); };
    if ($m0) $ini = (float)$m0['litri'];
    else { $u = $pdo->query("SELECT data, litri FROM gas_misure WHERE cisterna_id = $cid AND data < " . $pdo->quote($dal) . ' ORDER BY data DESC LIMIT 1')->fetch();
        if ($u) { $x = $mov(date('Y-m-d', strtotime($u['data'] . ' +1 day')), $vig); $ini = (float)$u['litri'] + $x['car'] + $x['tin'] - $x['ero'] - $x['tout'] - $x['cali'] + $x['ret']; } else $ini = 0.0; }
    $x = $mov($dal, $al); $fine = $pdo->query("SELECT data, litri FROM gas_misure WHERE cisterna_id = $cid AND data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al) . ' ORDER BY data DESC LIMIT 1')->fetch();
    $carico = $x['car'] + $x['tin']; $erogato = $x['ero'] + $x['tout']; $cont = $ini + $carico - $erogato - $x['cali'] + $x['ret'];
    $eff = $fine && $fine['data'] === $al ? (float)$fine['litri'] : null; $diff = $eff !== null ? $eff - $cont : null;
    $tDef = $erogato * (float)$c['toll_deficienza'] / 1000; $tEcc = $erogato * (float)$c['toll_eccedenza'] / 1000;
    return ['cisterna' => ['id' => (int)$c['id'], 'codice' => $c['codice'], 'nome' => $c['nome'], 'tipo' => $c['tipo'], 'codiceDitta' => $c['codice_ditta'], 'capacita' => $c['capacita'] !== null ? (float)$c['capacita'] : null],
        'dal' => $dal, 'al' => $al, 'iniziale' => round($ini, 2), 'inizialeMisurata' => (bool)$m0, 'carichi' => round($x['car'], 2), 'travasiRicevuti' => round($x['tin'], 2), 'totaleCarico' => round($ini + $carico, 2),
        'erogato' => round($x['ero'], 2), 'travasiFatti' => round($x['tout'], 2), 'cali' => round($x['cali'], 2), 'rettifiche' => round($x['ret'], 2), 'totaleScarico' => round($erogato + $x['cali'], 2),
        'contabile' => round($cont, 2), 'effettiva' => $eff, 'differenza' => $diff !== null ? round($diff, 2) : null, 'tolleranzaDeficienza' => round($tDef, 2), 'tolleranzaEccedenza' => round($tEcc, 2),
        'esito' => $diff === null ? 'manca la misura di fine periodo' : ($diff < -$tDef ? 'deficienza oltre la tolleranza' : ($diff > $tEcc ? 'eccedenza oltre la tolleranza' : 'entro le tolleranze')),
        'ultimaMisura' => $fine ? ['data' => $fine['data'], 'litri' => (float)$fine['litri']] : null];
}

/* ---------------- adempimenti ---------------- */

/** Scadenze degli adempimenti di un anno: accise per trimestre (fine del mese dopo), consuntivo Dogane (28 febbraio dell'anno dopo), Trento (31 marzo dell'anno dopo). */
function gas_scadenze(int $anno): array
{
    return ['accise' => [1 => "$anno-04-30", 2 => "$anno-07-31", 3 => "$anno-10-31", 4 => ($anno + 1) . '-01-31'], 'dogane' => ($anno + 1) . '-02-28', 'trento' => ($anno + 1) . '-03-31'];
}
/**
 * Rimborso accise del gasolio commerciale (trimestre): mezzi segnati «accise» (≥ 7,5 t), per mese: titolo di possesso, litri, km, luoghi di rifornimento
 * (cisterne con i litri), come il prospetto «Cartel1» e l'elenco dei mezzi «Allegato 1». I veicoli Euro 4 o inferiori sono segnalati (esclusi dal beneficio 2026).
 */
function gas_accise(int $az, int $anno, int $trim): array
{
    $pdo = db(); $mesi = [];
    $M = $pdo->query("SELECT x.id, x.targa, x.descrizione, x.marca_modello, x.euro, COALESCE(" . sprintf(OFF_SQL_TITOLO, 'x.id') . ", '') titolo_possesso, g.possesso_dal, g.possesso_al FROM mezzi x JOIN mezzi_gasolio g ON g.mezzo_id = x.id WHERE x.azienda_id = $az AND g.accise = 1 ORDER BY x.targa")->fetchAll();
    for ($i = 0; $i < 3; $i++) { $mm = ($trim - 1) * 3 + 1 + $i; $da = sprintf('%04d-%02d-01', $anno, $mm); $a = date('Y-m-t', strtotime($da)); $righe = [];
        foreach ($M as $m) { $id = (int)$m['id']; $dal = max($da, (string)($m['possesso_dal'] ?? $da)); $al = $m['possesso_al'] ? min($a, $m['possesso_al']) : $a; if ($dal > $al) continue;
            $L = $pdo->query("SELECT c.nome, c.tipo, SUM(m.litri) l FROM gas_movimenti m JOIN gas_cisterne c ON c.id = m.cisterna_id WHERE m.mezzo_id = $id AND m.tipo = 'erogazione' AND m.data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al) . ' GROUP BY c.id ORDER BY l DESC')->fetchAll();
            $k = $pdo->query("SELECT MAX(km) - (SELECT MAX(km) FROM gas_movimenti WHERE mezzo_id = $id AND tipo = 'erogazione' AND data < " . $pdo->quote($dal) . ") FROM gas_movimenti WHERE mezzo_id = $id AND tipo = 'erogazione' AND data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al))->fetchColumn();
            $kmg = $pdo->query("SELECT SUM(km) FROM str_gps WHERE mezzo_id = $id AND data BETWEEN " . $pdo->quote($dal) . ' AND ' . $pdo->quote($al))->fetchColumn();
            $tot = array_sum(array_map(fn($x) => (float)$x['l'], $L));
            $righe[] = ['targa' => $m['targa'], 'titolo' => $m['titolo_possesso'], 'dal' => $dal, 'al' => $al, 'litri' => round($tot, 1), 'litriPrivato' => round(array_sum(array_map(fn($x) => $x['tipo'] === 'esterno' ? 0 : (float)$x['l'], $L)), 1),
                'km' => $k !== null && $k !== false && (int)$k >= 0 ? (int)$k : null, 'kmGps' => $kmg !== null && $kmg !== false ? (int)round((float)$kmg) : null,
                'luoghi' => $L ? implode('; ', array_map(fn($x) => $x['nome'] . ' (' . number_format((float)$x['l'], 1, ',', '.') . ' lt)', $L)) : '', 'nota' => $L ? '' : 'Nessun rifornimento registrato nel periodo',
                'euro' => $m['euro'], 'escluso' => preg_match('/^\s*(euro\s*)?[0-4]\s*$/i', (string)$m['euro']) ? 1 : 0]; }
        $mesi[] = ['mese' => $mm, 'dal' => $da, 'al' => $a, 'righe' => $righe]; }
    return ['anno' => $anno, 'trimestre' => $trim, 'scadenza' => gas_scadenze($anno)['accise'][$trim], 'mezzi' => array_map(fn($m) => ['targa' => $m['targa'], 'modello' => $m['marca_modello'] ?: $m['descrizione'], 'titolo' => $m['titolo_possesso'], 'dal' => $m['possesso_dal'], 'al' => $m['possesso_al'], 'euro' => $m['euro']], $M), 'mesi' => $mesi];
}
/** Consuntivo annuale del deposito per le Dogane: riepilogo (a…i), carichi con DAS e documento, scarichi per settimana, cali. */
function gas_dogane(int $cid, int $anno): array
{
    $pdo = db(); $B = gas_bilancio($cid, "$anno-01-01", "$anno-12-31");
    $car = $pdo->query("SELECT data, litri, fornitore, das, documento, ordine FROM gas_movimenti WHERE tipo = 'carico' AND cisterna_id = $cid AND YEAR(data) = $anno ORDER BY data, id")->fetchAll();
    $sett = $pdo->query("SELECT DATE_SUB(data, INTERVAL WEEKDAY(data) DAY) lun, SUM(litri) l FROM gas_movimenti WHERE cisterna_id = $cid AND tipo IN ('erogazione','trasferimento') AND YEAR(data) = $anno GROUP BY lun ORDER BY lun")->fetchAll();
    $cali = $pdo->query("SELECT data, litri, note FROM gas_movimenti WHERE cisterna_id = $cid AND tipo = 'calo' AND YEAR(data) = $anno ORDER BY data")->fetchAll();
    return ['anno' => $anno, 'scadenza' => gas_scadenze($anno)['dogane'], 'bilancio' => $B,
        'carichi' => array_map(fn($r) => ['data' => $r['data'], 'litri' => (float)$r['litri'], 'descrizione' => trim('Rifornimento cisterna ' . $r['fornitore'] . ($r['das'] ? ' - DAS n. ' . $r['das'] : '') . ($r['documento'] ? ' - fattura o altro documento ' . $r['documento'] : '')), 'ordine' => $r['ordine']], $car),
        'scarichi' => array_map(fn($r) => ['dal' => max("$anno-01-01", $r['lun']), 'al' => min("$anno-12-31", date('Y-m-d', strtotime($r['lun'] . ' +6 days'))), 'litri' => round((float)$r['l'], 2)], $sett),
        'cali' => array_map(fn($r) => ['data' => $r['data'], 'litri' => (float)$r['litri'], 'note' => $r['note']], $cali)];
}
/** Comunicazione annuale dell'erogato alla Provincia autonoma di Trento: litri erogati nell'anno dagli impianti in provincia di Trento. */
function gas_trento(int $az, int $anno): array
{
    $pdo = db(); $o = [];
    foreach ($pdo->query("SELECT id, codice, nome, tipo, matricola, capacita, comune FROM gas_cisterne WHERE azienda_id = $az AND provincia = 'TN' ORDER BY codice") as $c) { $id = (int)$c['id'];
        $l = (float)$pdo->query("SELECT COALESCE(SUM(litri), 0) FROM gas_movimenti WHERE cisterna_id = $id AND tipo = 'erogazione' AND YEAR(data) = $anno")->fetchColumn();
        $car = (float)$pdo->query("SELECT COALESCE(SUM(litri), 0) FROM gas_movimenti WHERE ((cisterna_id = $id AND tipo = 'carico') OR (cisterna_dest_id = $id AND tipo = 'trasferimento')) AND YEAR(data) = $anno")->fetchColumn();
        $mesi = []; foreach ($pdo->query("SELECT MONTH(data) m, SUM(litri) l FROM gas_movimenti WHERE cisterna_id = $id AND tipo = 'erogazione' AND YEAR(data) = $anno GROUP BY m") as $r) $mesi[(int)$r['m']] = round((float)$r['l'], 1);
        $o[] = ['cisterna' => $c['nome'], 'codice' => $c['codice'], 'matricola' => $c['matricola'], 'capacita' => $c['capacita'] !== null ? (float)$c['capacita'] : null, 'comune' => $c['comune'], 'erogato' => round($l, 1), 'caricato' => round($car, 1), 'mesi' => $mesi]; }
    return ['anno' => $anno, 'scadenza' => gas_scadenze($anno)['trento'], 'impianti' => $o];
}
/** Data AAAA-MM-GG valida oppure null (filtri e campi facoltativi). */
function data_o_null($v): ?string { $s = substr(trim((string)($v ?? '')), 0, 10); return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $s : null; }
