<?php
/**
 * Storico contabilità del committente (v120): le contabilità già fatte dal committente (per ASPI i «rapportini» del report
 * «Totale netto rendicontato per contratto»), conservate a parte perché senza competenza di mese e anno; il posto delle contabilità
 * del gestionale resta la prestazione.
 * - sto_cont_importazioni: ogni file importato (committente, nome, impronta, conteggi).
 * - sto_cont_odl: ordini di lavoro del committente (codice SAP, descrizione, contratto, autostrada, centro di esercizio),
 *   collegati all'ODL del gestionale (str_odl) e con il tipo di lavorazione suggerito dalla descrizione.
 * - sto_cont_rapportini: chiave = committente + codice del rapportino (es. R-28320); stato, impresa, impronta delle righe,
 *   collegamento al cantiere (certo: rapportino e ODL coincidono; quasi certo: coincide il rapportino; manuale).
 * - sto_cont_righe: righe del rapportino (articolo di contabilità, unità di misura, prezzo, quantità; l'importo è prezzo × quantità).
 * Importazione incrementale: un rapportino si riscrive solo se cambia l'impronta (stato, impresa, righe); quelli che non sono nel file restano.
 */
if (!defined('PREVISTO')) exit;

const STO_STATI_CHIUSI = ['Chiuso', 'Rendicontato', 'Lavorazione Conclusa', 'Cancellato'];
/** Tipi di lavorazione suggeriti: nome => espressione cercata nella descrizione dell'ordine di lavoro (si assegna solo se ne corrisponde uno). */
const STO_TIPI_LAV = [
    'Ripristino barriere' => '/BARRIER|SICURVIA|GUARD.?RAIL|ATTENUATOR|CUSPIDE|INCIDENT|SINISTR|\bINC[\.\s]|BROH|TRIPLA ONDA|ONDA TRIPLA/',
    'Sostituzione new jersey' => '/JERSEY|\bNJ\b/',
    'Sfalcio banchina' => '/SFALC\w*\s+(\w+\s+){0,3}BANCH|BANCHIN\w*\s+(\w+\s+){0,2}SFALC/',
    'Sfalcio totale' => '/SFALC/',
    'Tosature aree di servizio' => '/TOSATUR/',
    'Potature e abbattimento piante' => '/POTATUR|ABBATTIM|PIANTE|ARBORE|ALBER/',
    'Diserbo' => '/DISERB/',
    'Pulizia rete' => '/PULIZIA\s+(\w+\s+){0,2}RETE|PUL\.?\s*RETE/',
    'Pulizia meccanizzata' => '/MECCANIZZ|SPAZZATRIC/',
    'Pulizia piazzole e aree di servizio' => '/VUOTATUR|PIAZZOL|SPAZZAMENT|CESTIN|\bCBS\b|AREA GIOCHI/',
    'Pulizia margini e spartitraffico' => '/PUL\w*\.?\s+(\w+\s+){0,2}MARGIN|MARGINE|SPARTITRAFFICO/',
    'Spurgo pozzetti, canalette e fossi' => '/SPURG|POZZETT|CANALETT|FOSS[OI]|TOMBIN|CUNETT|CADITOI/',
    'Ripristino recinzione' => '/RECINZION/',
    'Segnaletica' => '/SEGNALETIC|CARTELL|DELINEATOR|SEGN\.|BANDE RUMOROSE/',
    'Ripristino pavimentazione' => '/BUCH|PAVIMENTAZ|CONGLOMERAT|ASFALT/',
    'Opere civili e fabbricati' => '/FABBRICAT|OPERE CIVILI|CORDOL|MURO|MURET/',
    'Disgaggio' => '/DISGAGG/',
    'Bonifica e rimozione rifiuti' => '/BONIFIC|RIFIUT|ETERNIT|AMIANTO|SMALTIMENT/',
    'Noleggio cassoni' => '/CASSON/',
    'Assistenza e guardiania' => '/ASSISTENZ|GUARDIANI|SORVEGLIANZ/',
    'Lavaggio' => '/LAVAGG/',
    'Servizio invernale' => '/\bNEVE\b|SPARGIMENT|ANTIGELO|SALATUR/',
    'Frane e scarpate' => '/FRANA|FRANE|SCARPAT\w*\s+(\w+\s+){0,2}RIPRIST/',
];

function sto_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_importazioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NOT NULL, file VARCHAR(200) NOT NULL DEFAULT '',
        impronta CHAR(40) NOT NULL DEFAULT '', quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', righe INT NOT NULL DEFAULT 0, nuovi INT NOT NULL DEFAULT 0, aggiornati INT NOT NULL DEFAULT 0,
        invariati INT NOT NULL DEFAULT 0, articoli_nuovi INT NOT NULL DEFAULT 0, chiusa DATETIME NULL,
        KEY k_stoi (azienda_id, committente_id), CONSTRAINT fk_stoi_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_stoi_cli FOREIGN KEY (committente_id) REFERENCES clienti(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_odl (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NOT NULL, codice VARCHAR(20) NOT NULL, descrizione VARCHAR(600) NOT NULL DEFAULT '',
        contratto VARCHAR(20) NOT NULL DEFAULT '', autostrada VARCHAR(6) NOT NULL DEFAULT '', centro VARCHAR(6) NOT NULL DEFAULT '', odl_id INT NULL, tipo_lavorazione_id INT NULL,
        UNIQUE KEY uk_stoo (committente_id, codice), KEY k_stoo_tl (tipo_lavorazione_id), KEY k_stoo_odl (odl_id),
        CONSTRAINT fk_stoo_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_stoo_cli FOREIGN KEY (committente_id) REFERENCES clienti(id),
        CONSTRAINT fk_stoo_odl FOREIGN KEY (odl_id) REFERENCES str_odl(id) ON DELETE SET NULL, CONSTRAINT fk_stoo_tl FOREIGN KEY (tipo_lavorazione_id) REFERENCES str_tipi_lavorazione(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_rapportini (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, committente_id INT NOT NULL, codice VARCHAR(20) NOT NULL, odl_id INT NOT NULL,
        impresa VARCHAR(80) NOT NULL DEFAULT '', stato VARCHAR(30) NOT NULL DEFAULT '', cantiere_id INT NULL, collegamento ENUM('certo','quasi_certo','manuale') NULL, impronta CHAR(40) NOT NULL,
        importazione_id INT NOT NULL, aggiornato DATETIME NOT NULL,
        UNIQUE KEY uk_stor (committente_id, codice), KEY k_stor_k (cantiere_id), KEY k_stor_odl (odl_id), KEY k_stor_imp (importazione_id),
        CONSTRAINT fk_stor_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_stor_cli FOREIGN KEY (committente_id) REFERENCES clienti(id),
        CONSTRAINT fk_stor_odl FOREIGN KEY (odl_id) REFERENCES sto_cont_odl(id), CONSTRAINT fk_stor_k FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE SET NULL,
        CONSTRAINT fk_stor_imp FOREIGN KEY (importazione_id) REFERENCES sto_cont_importazioni(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sto_cont_righe (rapportino_id INT NOT NULL, riga SMALLINT NOT NULL, odl_id INT NOT NULL, articolo_id INT NOT NULL, um VARCHAR(12) NOT NULL DEFAULT '',
        prezzo DECIMAL(14,4) NOT NULL DEFAULT 0, quantita DECIMAL(14,3) NOT NULL DEFAULT 0, PRIMARY KEY (rapportino_id, riga), KEY k_stog_art (articolo_id), KEY k_stog_odl (odl_id),
        CONSTRAINT fk_stog_r FOREIGN KEY (rapportino_id) REFERENCES sto_cont_rapportini(id) ON DELETE CASCADE, CONSTRAINT fk_stog_odl FOREIGN KEY (odl_id) REFERENCES sto_cont_odl(id),
        CONSTRAINT fk_stog_art FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    sto_vista($pdo);
}
/** Stato del cantiere secondo il committente: solo dai collegamenti certi o manuali; chiuso se tutti i suoi rapportini sono chiusi. */
function sto_vista(PDO $pdo): void
{
    $in = implode(',', array_map(fn($s) => $pdo->quote($s), STO_STATI_CHIUSI));
    $pdo->exec("CREATE OR REPLACE VIEW v_sto_cantieri AS SELECT r.cantiere_id, COUNT(*) AS rapportini, GROUP_CONCAT(r.codice ORDER BY r.codice SEPARATOR ', ') AS codici,
        GROUP_CONCAT(DISTINCT r.stato ORDER BY r.stato SEPARATOR ', ') AS stati, IF(SUM(r.stato NOT IN ($in)) = 0, 1, 0) AS chiuso
        FROM sto_cont_rapportini r WHERE r.cantiere_id IS NOT NULL AND r.collegamento IN ('certo', 'manuale') GROUP BY r.cantiere_id");
}

/* ---------------- importazione ---------------- */
function sto_importa_inizio(int $az, int $cli, string $file, string $impronta, string $chi): int
{
    db()->prepare('INSERT INTO sto_cont_importazioni (azienda_id, committente_id, file, impronta, quando, utente) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $cli, mb_substr($file, 0, 200), substr($impronta, 0, 40), mb_substr($chi, 0, 60)]);
    return (int)db()->lastInsertId();
}
/**
 * Un lotto di rapportini: [['codice' => 'R-28320', 'stato' => 'Chiuso', 'impresa' => '…', 'righe' => [[contratto, odl, descrizione odl, voce, descrizione voce, prezzo, quantità, um, autostrada, centro], …]], …].
 * Restituisce i conteggi del lotto.
 */
function sto_importa_lotto(int $impId, array $L, string $chi): array
{
    $imp = db()->query("SELECT * FROM sto_cont_importazioni WHERE id = $impId")->fetch(); if (!$imp || $imp['chiusa']) errore('Importazione non trovata o già chiusa.');
    $az = (int)$imp['azienda_id']; $cli = (int)$imp['committente_id']; $div = divisione_di($az, 'strade');
    $n = ['righe' => 0, 'nuovi' => 0, 'aggiornati' => 0, 'invariati' => 0, 'articoli' => 0];
    $pdo = db(); $pdo->beginTransaction();
    $art = []; $artC = $pdo->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ?');
    $odl = []; $odlS = $pdo->prepare('SELECT id, descrizione, contratto, autostrada, centro FROM sto_cont_odl WHERE committente_id = ? AND codice = ?');
    $odlI = $pdo->prepare('INSERT INTO sto_cont_odl (azienda_id, committente_id, codice, descrizione, contratto, autostrada, centro) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $odlU = $pdo->prepare('UPDATE sto_cont_odl SET descrizione = ?, contratto = ?, autostrada = ?, centro = ? WHERE id = ?');
    $rS = $pdo->prepare('SELECT id, impronta FROM sto_cont_rapportini WHERE committente_id = ? AND codice = ?');
    $rI = $pdo->prepare('INSERT INTO sto_cont_rapportini (azienda_id, committente_id, codice, odl_id, impresa, stato, impronta, importazione_id, aggiornato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
    $rU = $pdo->prepare('UPDATE sto_cont_rapportini SET odl_id = ?, impresa = ?, stato = ?, impronta = ?, importazione_id = ?, aggiornato = UTC_TIMESTAMP() WHERE id = ?');
    $gD = $pdo->prepare('DELETE FROM sto_cont_righe WHERE rapportino_id = ?');
    $gI = $pdo->prepare('INSERT INTO sto_cont_righe (rapportino_id, riga, odl_id, articolo_id, um, prezzo, quantita) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $s = fn($v, $l) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $l);
    $num = fn($v) => is_numeric($v) ? (float)$v : (float)str_replace(',', '.', str_replace('.', '', (string)$v));
    foreach ($L as $R) {
        $cod = $s($R['codice'] ?? '', 20); if ($cod === '' || empty($R['righe'])) continue;
        // righe in ordine canonico: l'impronta non dipende dall'ordinamento del file
        $G = [];
        foreach ((array)$R['righe'] as $x) {
            $x = array_values((array)$x);
            $G[] = ['contratto' => $s($x[0] ?? '', 20), 'odl' => $s($x[1] ?? '', 20), 'odlDesc' => $s($x[2] ?? '', 600), 'voce' => $s($x[3] ?? '', 40), 'voceDesc' => (string)($x[4] ?? ''),
                'prezzo' => round($num($x[5] ?? 0), 4), 'qta' => round($num($x[6] ?? 0), 3), 'um' => $s($x[7] ?? '', 12), 'aut' => $s($x[8] ?? '', 6), 'ce' => $s($x[9] ?? '', 6)];
        }
        $G = array_values(array_filter($G, fn($g) => $g['voce'] !== '' && $g['odl'] !== ''));
        if (!$G) continue;
        usort($G, fn($a, $b) => [$a['odl'], $a['voce'], $a['um'], $a['prezzo'], $a['qta']] <=> [$b['odl'], $b['voce'], $b['um'], $b['prezzo'], $b['qta']]);
        $stato = $s($R['stato'] ?? '', 30); $impresa = $s($R['impresa'] ?? '', 80);
        $imprR = sha1(json_encode([$stato, $impresa, array_map(fn($g) => [$g['contratto'], $g['odl'], $g['odlDesc'], $g['voce'], $g['prezzo'], $g['qta'], $g['um'], $g['aut'], $g['ce']], $G)], JSON_UNESCAPED_UNICODE));
        $n['righe'] += count($G);
        $rS->execute([$cli, $cod]); $ex = $rS->fetch();
        if ($ex && $ex['impronta'] === $imprR) { $n['invariati']++; continue; }
        // ordini di lavoro (dati più frequenti nel rapportino per quell'ordine)
        $odlId = [];
        foreach ($G as $g) if (!isset($odlId[$g['odl']])) {
            $k = $g['odl'];
            if (!isset($odl[$k])) { $odlS->execute([$cli, $k]); $o = $odlS->fetch();
                if (!$o) { $odlI->execute([$az, $cli, $k, $g['odlDesc'], $g['contratto'], $g['aut'], $g['ce']]); $odl[$k] = (int)$pdo->lastInsertId(); }
                else { if ([$o['descrizione'], $o['contratto'], $o['autostrada'], $o['centro']] !== [$g['odlDesc'], $g['contratto'], $g['aut'], $g['ce']]) $odlU->execute([$g['odlDesc'], $g['contratto'], $g['aut'], $g['ce'], $o['id']]); $odl[$k] = (int)$o['id']; } }
            $odlId[$k] = $odl[$k];
        }
        $prin = array_count_values(array_column($G, 'odl')); arsort($prin); $odlR = $odlId[array_key_first($prin)];
        if ($ex) { $rU->execute([$odlR, $impresa, $stato, $imprR, $impId, $ex['id']]); $rid = (int)$ex['id']; $gD->execute([$rid]); $n['aggiornati']++; }
        else { $rI->execute([$az, $cli, $cod, $odlR, $impresa, $stato, $imprR, $impId]); $rid = (int)$pdo->lastInsertId(); $n['nuovi']++; }
        foreach ($G as $i => $g) {
            $v = $g['voce'];
            if (!isset($art[$v])) { $artC->execute([$az, $v]); $a = (int)$artC->fetchColumn();
                if (!$a) { $a = art_voce_crea($az, $v, $g['voceDesc'] !== '' ? $g['voceDesc'] : $v, $g['um'], $chi, $div); $n['articoli']++; } $art[$v] = $a; }
            $gI->execute([$rid, $i + 1, $odlId[$g['odl']], $art[$v], $g['um'], $g['prezzo'], $g['qta']]);
        }
    }
    $pdo->prepare('UPDATE sto_cont_importazioni SET righe = righe + ?, nuovi = nuovi + ?, aggiornati = aggiornati + ?, invariati = invariati + ?, articoli_nuovi = articoli_nuovi + ? WHERE id = ?')
        ->execute([$n['righe'], $n['nuovi'], $n['aggiornati'], $n['invariati'], $n['articoli'], $impId]);
    $pdo->commit();
    return $n;
}
/** Fine dell'importazione: collegamenti ai cantieri e agli ODL, tipi di lavorazione; restituisce il riepilogo. */
function sto_importa_chiudi(int $impId): array
{
    $imp = db()->query("SELECT * FROM sto_cont_importazioni WHERE id = $impId")->fetch(); if (!$imp) errore('Importazione non trovata.');
    $az = (int)$imp['azienda_id']; $cli = (int)$imp['committente_id'];
    $c = sto_collega($az, $cli); $t = sto_classifica($az, $cli);
    db()->prepare('UPDATE sto_cont_importazioni SET chiusa = UTC_TIMESTAMP() WHERE id = ?')->execute([$impId]);
    return ['importazione' => db()->query("SELECT * FROM sto_cont_importazioni WHERE id = $impId")->fetch(), 'collegamenti' => $c, 'tipi' => $t];
}

/* ---------------- collegamenti ---------------- */
/** Numero del codice (R-28320 → 28320; 000020626390 → 20626390). */
function sto_num(string $s): string { $s = trim(str_replace("\xC2\xA0", ' ', $s)); $s = preg_replace('/^R-/i', '', $s); return ltrim(trim($s), '0'); }
/**
 * Collega i rapportini ai cantieri del committente (codice del committente del cantiere = numero del rapportino) e gli ODL del committente
 * a quelli del gestionale. Certo: un solo cantiere con quel rapportino e lo stesso ODL; quasi certo: un solo cantiere con quel rapportino
 * (ODL diverso o mancante). I collegamenti manuali non si toccano.
 */
function sto_collega(int $az, int $cli): array
{
    $pdo = db(); $n = ['certo' => 0, 'quasi_certo' => 0, 'nessuno' => 0, 'ambigui' => 0, 'odl' => 0];
    $K = [];
    $st = $pdo->prepare("SELECT k.id, k.codice_committente cc, k.descrizione, o.codice_committente occ FROM v_cantieri_strade k LEFT JOIN str_odl o ON o.id = k.odl_id WHERE k.azienda_id = ? AND k.cliente_id = ? AND k.codice_committente <> ''");
    $st->execute([$az, $cli]);
    foreach ($st as $k) $K[sto_num($k['cc'])][] = $k;
    $up = $pdo->prepare('UPDATE sto_cont_rapportini SET cantiere_id = ?, collegamento = ? WHERE id = ?');
    $st = $pdo->prepare("SELECT r.id, r.codice, r.cantiere_id, r.collegamento, o.codice odl FROM sto_cont_rapportini r JOIN sto_cont_odl o ON o.id = r.odl_id WHERE r.committente_id = ? AND (r.collegamento IS NULL OR r.collegamento <> 'manuale')");
    $st->execute([$cli]);
    foreach ($st->fetchAll() as $r) {
        $L = $K[sto_num($r['codice'])] ?? []; $o = sto_num($r['odl']);
        $ok = array_values(array_filter($L, fn($k) => $o !== '' && sto_num((string)$k['occ']) === $o));
        if (count($ok) === 1) { $kid = (int)$ok[0]['id']; $q = 'certo'; }
        elseif (count($L) === 1 && !$ok) { $kid = (int)$L[0]['id']; $q = trim((string)$L[0]['occ']) === '' && $o !== '' && str_contains((string)$L[0]['descrizione'], $o) ? 'certo' : 'quasi_certo'; }
        else { $kid = null; $q = null; $n[count($L) > 1 ? 'ambigui' : 'nessuno']++; }
        if ($q) $n[$q]++;
        if ((int)$r['cantiere_id'] !== (int)$kid || $r['collegamento'] !== $q) $up->execute([$kid, $q, $r['id']]);
    }
    // ODL del committente ↔ ODL del gestionale (codice del committente)
    $O = []; $st = $pdo->prepare("SELECT id, codice_committente FROM str_odl WHERE azienda_id = ? AND committente_id = ? AND codice_committente <> ''"); $st->execute([$az, $cli]);
    foreach ($st as $x) $O[sto_num($x['codice_committente'])][] = (int)$x['id'];
    $up = $pdo->prepare('UPDATE sto_cont_odl SET odl_id = ? WHERE id = ?');
    $st = $pdo->prepare('SELECT id, codice, odl_id FROM sto_cont_odl WHERE committente_id = ?'); $st->execute([$cli]);
    foreach ($st->fetchAll() as $x) { $m = $O[sto_num($x['codice'])] ?? []; $id = count($m) === 1 ? $m[0] : null; if ($id) $n['odl']++; if ((int)$x['odl_id'] !== (int)$id) $up->execute([$id, $x['id']]); }
    return $n;
}

/* ---------------- tipi di lavorazione ---------------- */
/** Tipi suggeriti dalla descrizione (uno solo se il testo è chiaro; più di uno se ambiguo). */
function sto_tipi_testo(string $t): array
{
    $t = mb_strtoupper($t); $h = [];
    foreach (STO_TIPI_LAV as $n => $re) if (preg_match($re . 'u', $t)) $h[] = $n;
    if (in_array('Sfalcio banchina', $h, true)) $h = array_values(array_diff($h, ['Sfalcio totale']));
    // incidenti sulle barriere: smaltimento, spartitraffico e segnaletica sono parte del ripristino
    if (in_array('Ripristino barriere', $h, true) && preg_match('/INCIDENT|SINISTR/u', $t) && !array_diff($h, ['Ripristino barriere', 'Bonifica e rimozione rifiuti', 'Pulizia margini e spartitraffico', 'Segnaletica'])) $h = ['Ripristino barriere'];
    if ($h === ['Pulizia rete', 'Ripristino recinzione']) $h = ['Pulizia rete'];
    return $h;
}
/** Id dei tipi di lavorazione dell'azienda (li crea, con i nomi suggeriti, se mancano). */
function sto_tipi_id(int $az): array
{
    $T = db()->query("SELECT nome, id FROM str_tipi_lavorazione WHERE azienda_id = $az")->fetchAll(PDO::FETCH_KEY_PAIR);
    $ins = db()->prepare('INSERT INTO str_tipi_lavorazione (azienda_id, nome, ordine, attivo) VALUES (?, ?, ?, 1)'); $o = (int)db()->query("SELECT COALESCE(MAX(ordine), 0) FROM str_tipi_lavorazione WHERE azienda_id = $az")->fetchColumn();
    foreach (array_keys(STO_TIPI_LAV) as $n) if (!isset($T[$n])) { $o += 10; $ins->execute([$az, $n, $o]); $T[$n] = (int)db()->lastInsertId(); }
    return array_map('intval', $T);
}
/**
 * Tipo di lavorazione: sugli ODL del committente dalla descrizione (solo se il tipo è uno); sui cantieri senza tipo, collegati in modo
 * certo o quasi certo, se tutti i loro ODL hanno lo stesso tipo. I cantieri che hanno già un tipo non si toccano.
 */
function sto_classifica(int $az, int $cli): array
{
    $pdo = db(); $T = sto_tipi_id($az); $n = ['odl' => 0, 'odlAmbigui' => 0, 'cantieri' => 0];
    $up = $pdo->prepare('UPDATE sto_cont_odl SET tipo_lavorazione_id = ? WHERE id = ?');
    $st = $pdo->prepare('SELECT id, descrizione, tipo_lavorazione_id FROM sto_cont_odl WHERE committente_id = ?'); $st->execute([$cli]);
    foreach ($st->fetchAll() as $o) { $h = sto_tipi_testo((string)$o['descrizione']); $id = count($h) === 1 ? $T[$h[0]] : null; if ($id) $n['odl']++; elseif ($h) $n['odlAmbigui']++;
        if ((int)$o['tipo_lavorazione_id'] !== (int)$id) $up->execute([$id, $o['id']]); }
    $st = $pdo->prepare("SELECT r.cantiere_id, GROUP_CONCAT(DISTINCT IFNULL(o.tipo_lavorazione_id, 0)) t FROM sto_cont_rapportini r JOIN sto_cont_righe g ON g.rapportino_id = r.id JOIN sto_cont_odl o ON o.id = g.odl_id
        JOIN cantieri_strade s ON s.cantiere_id = r.cantiere_id WHERE r.committente_id = ? AND r.collegamento IN ('certo', 'quasi_certo', 'manuale') AND s.tipo_lavorazione_id IS NULL GROUP BY r.cantiere_id");
    $st->execute([$cli]); $up = $pdo->prepare('UPDATE cantieri_strade SET tipo_lavorazione_id = ? WHERE cantiere_id = ? AND tipo_lavorazione_id IS NULL');
    foreach ($st->fetchAll() as $x) { $t = explode(',', (string)$x['t']); if (count($t) === 1 && (int)$t[0]) { $up->execute([(int)$t[0], $x['cantiere_id']]); $n['cantieri']++; } }
    return $n;
}

/* ---------------- proposta per la contabilità ---------------- */
/** Autostrada del committente in forma breve (A01 → A1) per confrontarla con quella del cantiere. */
function sto_aut(string $s): string { return preg_match('/^([A-Z]+)0*(\d+)/', strtoupper(trim($s)), $m) ? $m[1] . $m[2] : strtoupper(trim($s)); }
/**
 * Articoli più usati nello storico per il tipo di lavorazione del cantiere: per ogni articolo, in quanti rapportini compare (%), quantità tipica
 * (mediana per rapportino), unità di misura e prezzo più frequenti; prezzo del listino del cantiere se c'è.
 * Opzioni: stessa autostrada del cantiere, solo i rapportini chiusi/rendicontati.
 */
function sto_proposta(array $k, bool $stessaAut = false): array
{
    $az = (int)$k['azienda_id']; $tl = (int)($k['tipo_lavorazione_id'] ?? 0); $fonte = 'cantiere';
    if (!$tl) {   // senza tipo sul cantiere: dalla descrizione del cantiere, se è chiara
        $h = sto_tipi_testo((string)$k['descrizione'] . ' ' . (string)($k['descrizione_lunga'] ?? '')); if (count($h) === 1) { $tl = sto_tipi_id($az)[$h[0]] ?? 0; $fonte = 'descrizione'; }
    }
    if (!$tl) return ['tipo' => null, 'rapportini' => 0, 'articoli' => [], 'messaggio' => 'Indica il tipo di lavorazione del cantiere: lo storico propone gli articoli più usati in quel tipo di lavorazione.'];
    $tipo = (string)db()->query("SELECT nome FROM str_tipi_lavorazione WHERE id = $tl")->fetchColumn();
    $aut = '';
    if ($stessaAut) {   // autostrada del cantiere o, se manca, quella dei suoi rapportini nello storico
        if (!empty($k['autostrada_id'])) $aut = sto_aut((string)db()->query('SELECT codice FROM str_autostrade WHERE id = ' . (int)$k['autostrada_id'])->fetchColumn());
        if ($aut === '') $aut = sto_aut((string)db()->query('SELECT o.autostrada FROM sto_cont_rapportini r JOIN sto_cont_odl o ON o.id = r.odl_id WHERE r.cantiere_id = ' . (int)$k['id'] . " AND o.autostrada <> '' LIMIT 1")->fetchColumn());
    }
    // rapportini dello stesso tipo: ODL classificato con quel tipo, o rapportino collegato a un cantiere di quel tipo
    $R = db()->query("SELECT r.id, o.autostrada FROM sto_cont_rapportini r JOIN sto_cont_odl o ON o.id = r.odl_id LEFT JOIN cantieri_strade s ON s.cantiere_id = r.cantiere_id
        WHERE r.azienda_id = $az AND r.stato <> 'Cancellato' AND (o.tipo_lavorazione_id = $tl OR (r.collegamento IS NOT NULL AND s.tipo_lavorazione_id = $tl))")->fetchAll();
    if ($aut !== '') $R = array_values(array_filter($R, fn($r) => sto_aut((string)$r['autostrada']) === $aut));
    $N = count($R); if (!$N) return ['tipo' => $tipo, 'fonte' => $fonte, 'rapportini' => 0, 'articoli' => [], 'messaggio' => 'Nello storico non ci sono contabilità di questo tipo di lavorazione' . ($aut ? " sull'autostrada $aut" : '') . '.'];
    $A = []; $ids = implode(',', array_column($R, 'id'));
    foreach (db()->query("SELECT g.rapportino_id, g.articolo_id, g.um, g.prezzo, SUM(g.quantita) q FROM sto_cont_righe g WHERE g.rapportino_id IN ($ids) GROUP BY g.rapportino_id, g.articolo_id, g.um, g.prezzo") as $g) {
        $a = (int)$g['articolo_id']; $A[$a]['r'][(int)$g['rapportino_id']] = ($A[$a]['r'][(int)$g['rapportino_id']] ?? 0) + (float)$g['q'];
        $A[$a]['um'][$g['um']] = ($A[$a]['um'][$g['um']] ?? 0) + 1; if ((float)$g['prezzo'] > 0) $A[$a]['p'][(string)(float)$g['prezzo']] = ($A[$a]['p'][(string)(float)$g['prezzo']] ?? 0) + 1;
    }
    uasort($A, fn($x, $y) => count($y['r']) <=> count($x['r']));
    $A = array_slice($A, 0, 60, true);
    $l = str_listino_cantiere($k); $LP = [];
    if ($l && $A) foreach (db()->query('SELECT articolo_id AS voce_id, prezzo FROM listino_righe WHERE listino_id = ' . (int)$l['id'] . ' AND articolo_id IN (' . implode(',', array_keys($A)) . ')') as $x) $LP[(int)$x['voce_id']] = (float)$x['prezzo'];
    $INFO = $A ? db()->query('SELECT id, codice, descrizione, descrizione_estesa, um FROM articoli WHERE id IN (' . implode(',', array_keys($A)) . ')')->fetchAll(PDO::FETCH_UNIQUE) : [];
    $out = [];
    foreach ($A as $id => $x) {
        $q = array_values($x['r']); sort($q); $m = count($q); $med = $m % 2 ? $q[intdiv($m, 2)] : ($q[$m / 2 - 1] + $q[$m / 2]) / 2;
        arsort($x['um']); $p = $x['p'] ?? []; arsort($p); $i = $INFO[$id] ?? ['codice' => '?', 'descrizione' => '', 'descrizione_estesa' => null, 'um' => ''];
        $out[] = ['articoloId' => $id, 'codice' => $i['codice'], 'descrizione' => $i['descrizione_estesa'] ?: $i['descrizione'], 'um' => (string)array_key_first($x['um']) ?: $i['um'],
            'rapportini' => count($x['r']), 'percentuale' => round(100 * count($x['r']) / $N, 1), 'quantita' => round($med, 3),
            'prezzoStorico' => $p ? (float)array_key_first($p) : null, 'prezzoListino' => $LP[$id] ?? null];
    }
    return ['tipo' => $tipo, 'fonte' => $fonte, 'autostrada' => $aut, 'rapportini' => $N, 'articoli' => $out, 'listino' => $l ? $l['codice'] : null];
}
