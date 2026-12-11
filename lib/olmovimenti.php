<?php
/**
 * v328: coda «da attribuire». Le righe di costo e di ricavo delle registrazioni fatte direttamente in Odoo (non nate dal gestionale: fatture SDI senza pro forma,
 * ammortamenti, paghe, registrazioni manuali), dalla data di avvio del collegamento, arrivano nel gestionale (ol_movimenti, copia in sola lettura)
 * e l'amministrazione le attribuisce a divisione, voce e centro di analitica (ol_attribuzioni), anche dividendo una riga su più centri.
 * La proposta (dal conto generale, dall'ultima attribuzione del fornitore, da targa o codice cantiere nel testo) va sempre confermata.
 * L'attribuzione confermata scrive l'analitica della divisione (an_teste tipo «odoo», una per riga Odoo e divisione) con le stesse regole dei documenti (mesi chiusi → rettifiche).
 * Le attribuzioni sostituite restano (sostituita_il): nulla si cancella.
 */

const OLM_TIPI_CONTO = ['income' => 'ricavo', 'income_other' => 'ricavo', 'expense' => 'costo', 'expense_depreciation' => 'costo', 'expense_direct_cost' => 'costo'];
const OLM_STATI = ['da_attribuire' => 'Da attribuire', 'attribuito' => 'Attribuito', 'da_rivedere' => 'Da rivedere (cambiato in Odoo)', 'escluso' => 'Escluso dall\'analitica'];

/** Schema 198: righe arrivate da Odoo, attribuzioni, voce analitica proposta per conto generale, testate di analitica «odoo». */
function olm_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_movimenti (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, azienda_id INT NOT NULL, odoo_line_id INT NOT NULL, odoo_move_id INT NOT NULL,
        registrazione VARCHAR(80) NOT NULL DEFAULT '', tipo_odoo VARCHAR(20) NOT NULL DEFAULT '', data DATE NOT NULL, stato_odoo VARCHAR(12) NOT NULL DEFAULT 'posted',
        partner_odoo_id INT NULL, partner VARCHAR(200) NOT NULL DEFAULT '', fornitore_id INT NULL, cliente_id INT NULL,
        conto_odoo_id INT NOT NULL, conto VARCHAR(160) NOT NULL DEFAULT '', pdc_id INT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', riferimento VARCHAR(120) NOT NULL DEFAULT '',
        natura ENUM('costo', 'ricavo') NOT NULL, importo DECIMAL(14,2) NOT NULL, stato ENUM('da_attribuire', 'attribuito', 'da_rivedere', 'escluso') NOT NULL DEFAULT 'da_attribuire',
        nota VARCHAR(500) NOT NULL DEFAULT '', arrivato DATETIME NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(120) NOT NULL DEFAULT '',
        UNIQUE KEY u_olm_riga (db, odoo_line_id), KEY k_olm_stato (azienda_id, stato, data), KEY k_olm_forn (fornitore_id, pdc_id), KEY k_olm_cli (cliente_id, pdc_id),
        CONSTRAINT fk_olm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_olm_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id), CONSTRAINT fk_olm_cli FOREIGN KEY (cliente_id) REFERENCES clienti(id),
        CONSTRAINT fk_olm_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id),
        CONSTRAINT ck_olm_sogg CHECK (fornitore_id IS NULL OR cliente_id IS NULL), CONSTRAINT ck_olm_escl CHECK (stato <> 'escluso' OR CHAR_LENGTH(TRIM(nota)) >= 5)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_attribuzioni (id INT AUTO_INCREMENT PRIMARY KEY, movimento_id INT NOT NULL, divisione_id INT NOT NULL, vds_id INT NULL, cdc_id INT NULL,
        importo DECIMAL(14,2) NOT NULL, origine ENUM('manuale', 'conto', 'fornitore', 'testo') NOT NULL DEFAULT 'manuale',
        creato DATETIME NOT NULL, creato_da VARCHAR(120) NOT NULL, sostituita_il DATETIME NULL, sostituita_da VARCHAR(120) NOT NULL DEFAULT '',
        KEY k_ola_mov (movimento_id, sostituita_il), KEY k_ola_cdc (cdc_id), KEY k_ola_vds (vds_id),
        CONSTRAINT fk_ola_mov FOREIGN KEY (movimento_id) REFERENCES ol_movimenti(id) ON DELETE RESTRICT,
        CONSTRAINT fk_ola_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id), CONSTRAINT fk_ola_vds FOREIGN KEY (vds_id) REFERENCES an_vds(id), CONSTRAINT fk_ola_cdc FOREIGN KEY (cdc_id) REFERENCES an_cdc(id),
        CONSTRAINT ck_ola_imp CHECK (importo <> 0)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS an_conti_vds (divisione_id INT NOT NULL, pdc_id INT NOT NULL, vds_id INT NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(120) NOT NULL DEFAULT '',
        PRIMARY KEY (divisione_id, pdc_id), KEY k_acv_vds (vds_id), CONSTRAINT fk_acv_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id),
        CONSTRAINT fk_acv_pdc FOREIGN KEY (pdc_id) REFERENCES pdc(id), CONSTRAINT fk_acv_vds FOREIGN KEY (vds_id) REFERENCES an_vds(id)) $T");
    if (!colonna_esiste('an_teste', 'ol_movimento_id')) $pdo->exec("ALTER TABLE an_teste MODIFY tipo ENUM('documento','manuale','ribalto','import','odoo') NOT NULL DEFAULT 'documento',
        ADD ol_movimento_id INT NULL, ADD UNIQUE KEY uk_ant_olm (ol_movimento_id, divisione_id), ADD CONSTRAINT fk_ant_olm FOREIGN KEY (ol_movimento_id) REFERENCES ol_movimenti(id)");
}

/* ---------- arrivo da Odoo ---------- */
/** Azienda del gestionale dall'azienda di Odoo (mappa del collegamento). */
function olm_azienda(int $company): int
{
    static $M = null; if ($M === null) { $M = []; foreach (json_decode(impostazione('odoo_aziende', '{}'), true) ?: [] as $az => $c) $M[(int)$c] = (int)$az; }
    return $M[$company] ?? 0;
}
/** Riga del gestionale abbinata a un id Odoo (conversioni: database del collegamento o di riferimento). */
function olm_da_odoo(string $e, int $odooId, array $T): int
{
    if (!$odooId) return 0; $c = CV_ENT[$e]['col'];
    $st = db()->prepare("SELECT $c FROM cv_$e WHERE sistema = 'odoo' AND odoo_id = ? AND db IN (?, ?) AND valido_al IS NULL ORDER BY db = ? DESC LIMIT 1");
    $st->execute([$odooId, $T['db'], $T['rif'] ?: $T['db'], $T['db']]); return (int)$st->fetchColumn();
}
/**
 * Legge da Odoo le registrazioni non nate dal gestionale cambiate dall'ultimo giro (write_date) e ne copia le righe di costo e ricavo.
 * Riga nuova → da attribuire; riga attribuita cambiata (importo, conto, data) o tornata in bozza → da rivedere. Nessuna riga si cancella.
 */
function olm_sincronizza(array $T, string $chi): array
{
    $pdo = db(); $n = ['nuove' => 0, 'aggiornate' => 0, 'da_rivedere' => 0];
    $dal = impostazione('ol_dal_' . $T['db'], ''); if ($dal === '') return $n;
    $k = 'ol_mov_giro_' . $T['db']; $ultimo = impostazione($k, ''); $ora = gmdate('Y-m-d H:i:s');
    $dom = [['date', '>=', $dal], ['x_gest_testa_id', 'in', [0, false]]]; if ($ultimo !== '') $dom[] = ['write_date', '>=', $ultimo];
    if (impostazione('ol_campo_pn_' . $T['db'], '') === '1') $dom[] = ['x_gest_pn_id', 'in', [0, false]];   // v330: la prima nota mandata dal gestionale non è «da attribuire»
    $comp = array_values(array_filter(array_map('intval', json_decode(impostazione('odoo_aziende', '{}'), true) ?: []))); if ($comp) $dom[] = ['company_id', 'in', $comp];
    $ids = ol_x('account.move', 'search', [$dom], ['order' => 'id']);
    foreach (array_chunk($ids, 200) as $B) {
        $M = []; foreach (ol_x('account.move', 'read', [$B], ['fields' => ['name', 'move_type', 'state', 'date', 'ref', 'company_id', 'partner_id', 'reversed_entry_id', 'amount_untaxed']]) as $m) $M[(int)$m['id']] = $m;
        foreach ($M as $mid => $m) if (olm_nota_da_odoo($T, $m, $chi)) { unset($M[$mid]); $n['note_collegate'] = ($n['note_collegate'] ?? 0) + 1; }   // v329: nota legata a una fattura del gestionale
        $L = ol_x('account.move.line', 'search_read', [[['move_id', 'in', $B], ['account_type', 'in', array_keys(OLM_TIPI_CONTO)], ['display_type', 'not in', ['line_section', 'line_note']]]],
            ['fields' => ['move_id', 'account_id', 'account_type', 'partner_id', 'name', 'debit', 'credit', 'date']]);
        $visti = [];
        foreach ($L as $l) { $m = $M[(int)$l['move_id'][0]] ?? null; if (!$m) continue;
            $az = olm_azienda((int)($m['company_id'][0] ?? 0)); if (!$az) continue;
            $nat = OLM_TIPI_CONTO[$l['account_type']]; $imp = round($nat === 'costo' ? (float)$l['debit'] - (float)$l['credit'] : (float)$l['credit'] - (float)$l['debit'], 2);
            $p = $l['partner_id'] ?: $m['partner_id']; $pid = $p ? (int)$p[0] : 0;
            $forn = $nat === 'costo' ? olm_da_odoo('fornitori', $pid, $T) : 0; $cli = $nat === 'ricavo' ? olm_da_odoo('clienti', $pid, $T) : 0;
            $pdc = olm_da_odoo('conti', (int)$l['account_id'][0], $T);
            $v = ['db' => $T['db'], 'azienda_id' => $az, 'odoo_line_id' => (int)$l['id'], 'odoo_move_id' => (int)$m['id'], 'registrazione' => mb_substr((string)$m['name'], 0, 80), 'tipo_odoo' => (string)$m['move_type'],
                'data' => $l['date'] ?: $m['date'], 'stato_odoo' => (string)$m['state'], 'partner_odoo_id' => $pid ?: null, 'partner' => mb_substr($p ? (string)$p[1] : '', 0, 200), 'fornitore_id' => $forn ?: null, 'cliente_id' => $cli ?: null,
                'conto_odoo_id' => (int)$l['account_id'][0], 'conto' => mb_substr((string)$l['account_id'][1], 0, 160), 'pdc_id' => $pdc ?: null, 'descrizione' => mb_substr(trim((string)$l['name']), 0, 255),
                'riferimento' => mb_substr(trim((string)($m['ref'] ?: '')), 0, 120), 'natura' => $nat, 'importo' => $imp];
            $visti[(int)$l['id']] = 1;
            $st = $pdo->prepare('SELECT * FROM ol_movimenti WHERE db = ? AND odoo_line_id = ?'); $st->execute([$T['db'], (int)$l['id']]); $o = $st->fetch();
            if (!$o) { if ($m['state'] !== 'posted' || abs($imp) < 0.005) continue;
                $c = $v + ['stato' => 'da_attribuire', 'arrivato' => $ora, 'aggiornato' => $ora, 'aggiornato_da' => $chi];
                $pdo->prepare('INSERT INTO ol_movimenti (' . implode(', ', array_keys($c)) . ') VALUES (' . implode(', ', array_fill(0, count($c), '?')) . ')')->execute(array_values($c)); $n['nuove']++; continue; }
            $cambiato = abs((float)$o['importo'] - $imp) > 0.005 || (int)$o['conto_odoo_id'] !== $v['conto_odoo_id'] || $o['data'] !== $v['data'] || $o['stato_odoo'] !== $v['stato_odoo'];
            $stato = $o['stato'] === 'attribuito' && $cambiato ? 'da_rivedere' : $o['stato'];
            $set = $v + ['stato' => $stato, 'aggiornato' => $ora, 'aggiornato_da' => $chi]; unset($set['db'], $set['odoo_line_id']);
            $pdo->prepare('UPDATE ol_movimenti SET ' . implode(', ', array_map(fn($x) => "$x = ?", array_keys($set))) . ' WHERE id = ?')->execute(array_merge(array_values($set), [$o['id']]));
            $n['aggiornate']++; if ($stato === 'da_rivedere' && $o['stato'] !== 'da_rivedere') $n['da_rivedere']++;
        }
        // righe di costo/ricavo sparite dalla registrazione (cambiata in Odoo): da rivedere se attribuite, altrimenti si segnano a zero
        $st = $pdo->prepare('SELECT id, odoo_line_id, stato FROM ol_movimenti WHERE db = ? AND odoo_move_id IN (' . implode(',', array_map('intval', $B)) . ')'); $st->execute([$T['db']]);
        foreach ($st->fetchAll() as $o) if (!isset($visti[(int)$o['odoo_line_id']])) {
            $pdo->prepare("UPDATE ol_movimenti SET stato_odoo = 'tolta', stato = IF(stato = 'attribuito', 'da_rivedere', stato), aggiornato = ?, aggiornato_da = ? WHERE id = ?")->execute([$ora, $chi, $o['id']]); }
    }
    prova_imposta($k, $ora);
    return $n;
}

/**
 * v329: nota di credito registrata in Odoo che storna una fattura nata nel gestionale (campo «Storno di» di Odoo): il gestionale crea la sua nota (NC o NF)
 * confermata, legata alla fattura e ripartita come le sue righe (stessi cantieri e voci), e scrive in Odoo il proprio id. Le sue righe non vanno nella coda.
 */
function olm_nota_da_odoo(array $T, array $m, string $chi): int
{
    if (!in_array($m['move_type'], ['out_refund', 'in_refund'], true) || $m['state'] !== 'posted' || empty($m['reversed_entry_id'])) return 0;
    if (!colonna_esiste('md_teste', 'storno_di_id')) return 0;
    $pdo = db(); $st = $pdo->prepare('SELECT testa_id FROM ol_doc WHERE db = ? AND odoo_id = ?'); $st->execute([$T['db'], (int)$m['reversed_entry_id'][0]]); $f = (int)$st->fetchColumn(); if (!$f) return 0;
    $st = $pdo->prepare('SELECT testa_id FROM ol_doc WHERE db = ? AND odoo_id = ?'); $st->execute([$T['db'], (int)$m['id']]); if ($g = (int)$st->fetchColumn()) return $g;   // già collegata
    $h = $pdo->query("SELECT h.azienda_id, h.totale FROM md_teste h WHERE h.id = $f")->fetch(); if (!$h || (float)$h['totale'] == 0.0) return 0;
    $ratio = min(1.0, (float)$m['amount_untaxed'] / (float)$h['totale']); $gia = md_stornato($f); $R = []; $s = 0.0;
    $L = $pdo->query("SELECT id, importo FROM md_righe WHERE testa_id = $f AND importo IS NOT NULL ORDER BY ordine, id")->fetchAll(); $tot = round((float)$m['amount_untaxed'], 2);
    foreach ($L as $i => $r) { $q = $i === count($L) - 1 ? round($tot - $s, 2) : round((float)$r['importo'] * $ratio, 2); $res = round((float)$r['importo'] - ($gia[(int)$r['id']] ?? 0), 2);
        $q = min($q, $res); if (abs($q) >= 0.005) { $R[(int)$r['id']] = $q; $s += $q; } }
    if (!$R || abs(round($s, 2) - $tot) > 0.005) return 0;   // non torna con il residuo della fattura: resta nella coda da attribuire
    $pdo->beginTransaction(); $prima = $GLOBALS['ERRORE_ECCEZIONE'] ?? null; $GLOBALS['ERRORE_ECCEZIONE'] = true;   // un errore di validazione non interrompe il giro
    try {
        $id = md_storna((int)$h['azienda_id'], $f, $R, $chi, (string)$m['date'], '', mb_substr((string)($m['ref'] ?: $m['name']), 0, 80));
        md_conferma($id, $chi, true);
        $t = ol_testa($id); $verso = $m['move_type'] === 'out_refund' ? 'attiva' : 'passiva';
        $pdo->prepare("INSERT INTO ol_doc (db, testa_id, verso, odoo_id, stato, inviato, inviato_da, aggiornato, errore) VALUES (?, ?, ?, ?, 'posted', UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), '')")->execute([$T['db'], $id, $verso, (int)$m['id'], $chi]);
        ol_x('account.move', 'write', [[(int)$m['id']], ['x_gest_testa_id' => $id, 'x_gest_rif' => 'Gestionale ' . ol_rif_doc($t), 'x_gest_tipo' => (string)$t['tipo_cod'], 'x_gest_divisione' => (string)($t['div_nome'] ?? '')]]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $GLOBALS['ERRORE_ECCEZIONE'] = $prima; error_log('[odoo] nota ' . $m['name'] . ': ' . $e->getMessage()); return 0; }
    $GLOBALS['ERRORE_ECCEZIONE'] = $prima;
    registra('ol_nota_da_odoo', $m['name'] . " → testata $id (storno di $f)");
    return $id;
}

/* ---------- proposta e attribuzione ---------- */
/** Centro di analitica dalla targa di un mezzo o dal codice di un cantiere scritti nel testo. */
function olm_cdc_da_testo(string $testo, ?int $div): array
{
    $o = []; $t = strtoupper($testo);
    $W = array_values(array_filter(preg_split('/[^A-Z0-9]+/', $t))); $tg = [];   // targhe scritte unite o a pezzi («AB 123 CD»)
    foreach ($W as $i => $w) foreach ([$w, $w . ($W[$i + 1] ?? ''), $w . ($W[$i + 1] ?? '') . ($W[$i + 2] ?? '')] as $x) if (strlen($x) >= 5 && strlen($x) <= 8 && preg_match('/\d/', $x) && preg_match('/[A-Z]/', $x)) $tg[$x] = 1;
    $tg = array_keys($tg);
    if ($tg) { $st = db()->prepare("SELECT c.id, c.divisione_id, z.targa FROM mezzi z JOIN an_cdc c ON c.ref_id = z.id JOIN an_cdc_tipi k ON k.id = c.tipo_id AND k.fonte = 'mezzo' WHERE REPLACE(UPPER(z.targa), ' ', '') IN ("
        . implode(',', array_fill(0, count($tg), '?')) . ')' . ($div ? " AND c.divisione_id = $div" : '') . ' LIMIT 2'); $st->execute($tg); $R = $st->fetchAll();
        if (count($R) === 1) $o[] = ['cdc' => (int)$R[0]['id'], 'div' => (int)$R[0]['divisione_id'], 'perche' => 'targa ' . $R[0]['targa']]; }
    if (!$o && preg_match_all('/\b[A-Z0-9][A-Z0-9\-\/\.]{2,30}\b/', $t, $M)) {
        $tok = array_values(array_unique($M[0])); if ($tok) {
            $st = db()->prepare("SELECT c.id, c.divisione_id, x.codice FROM cantieri x JOIN an_cdc c ON c.ref_id = x.id JOIN an_cdc_tipi k ON k.id = c.tipo_id AND k.fonte = 'cantiere' WHERE UPPER(x.codice) IN ("
                . implode(',', array_fill(0, count($tok), '?')) . ')' . ($div ? " AND c.divisione_id = $div" : '') . ' LIMIT 2');
            $st->execute($tok); $R = $st->fetchAll(); if (count($R) === 1) $o[] = ['cdc' => (int)$R[0]['id'], 'div' => (int)$R[0]['divisione_id'], 'perche' => "cantiere {$R[0]['codice']}"]; } }
    return $o;
}
/** Proposta di attribuzione (da confermare): ultima attribuzione dello stesso fornitore/cliente e conto, voce del conto generale, centro dal testo. */
function olm_proposta(array $m): array
{
    $pdo = db(); $sogg = $m['fornitore_id'] ? 'fornitore_id = ' . (int)$m['fornitore_id'] : ($m['cliente_id'] ? 'cliente_id = ' . (int)$m['cliente_id'] : '');
    if ($sogg && $m['pdc_id']) {
        $u = $pdo->query("SELECT id, importo FROM ol_movimenti WHERE $sogg AND pdc_id = " . (int)$m['pdc_id'] . " AND stato = 'attribuito' AND id <> " . (int)$m['id'] . ' ORDER BY data DESC, id DESC LIMIT 1')->fetch();
        if ($u && abs((float)$u['importo']) >= 0.005) {
            $A = $pdo->query("SELECT divisione_id, vds_id, cdc_id, importo FROM ol_attribuzioni WHERE movimento_id = {$u['id']} AND sostituita_il IS NULL ORDER BY id")->fetchAll();
            if ($A) { $o = []; $s = 0.0; foreach ($A as $i => $a) { $q = $i === count($A) - 1 ? round((float)$m['importo'] - $s, 2) : round((float)$m['importo'] * (float)$a['importo'] / (float)$u['importo'], 2); $s += $q;
                    $o[] = ['divisioneId' => (int)$a['divisione_id'], 'vdsId' => (int)$a['vds_id'], 'cdcId' => (int)$a['cdc_id'], 'importo' => $q, 'origine' => 'fornitore']; }
                $perche = 'come l\'ultima registrazione dello stesso ' . ($m['fornitore_id'] ? 'fornitore' : 'cliente') . ' sullo stesso conto';
                $X = count($o) === 1 ? olm_cdc_da_testo($m['descrizione'] . ' ' . $m['riferimento'], $o[0]['divisioneId']) : [];   // centro scritto nel testo: vale più dell'ultimo
                if ($X) { $o[0]['cdcId'] = $X[0]['cdc']; $o[0]['origine'] = 'testo'; $perche .= ', ' . $X[0]['perche'] . ' dal testo'; }
                return ['righe' => $o, 'perche' => $perche]; } }
    }
    $T = olm_cdc_da_testo($m['descrizione'] . ' ' . $m['riferimento'] . ' ' . $m['partner'], null);
    $div = $T ? $T[0]['div'] : 0; $vds = 0; $perche = [];
    if ($m['pdc_id']) { $v = $pdo->query('SELECT divisione_id, vds_id FROM an_conti_vds WHERE pdc_id = ' . (int)$m['pdc_id'] . ($div ? " AND divisione_id = $div" : '') . ' ORDER BY aggiornato DESC LIMIT 1')->fetch();
        if ($v) { $vds = (int)$v['vds_id']; $div = $div ?: (int)$v['divisione_id']; $perche[] = 'voce del conto generale'; } }
    if ($T) $perche[] = $T[0]['perche'];
    if (!$div && !$vds) return ['righe' => [], 'perche' => ''];
    return ['righe' => [['divisioneId' => $div, 'vdsId' => $vds, 'cdcId' => $T[0]['cdc'] ?? 0, 'importo' => (float)$m['importo'], 'origine' => $T ? 'testo' : 'conto']], 'perche' => implode(' e ', $perche)];
}
/** Divisione con analitica (piano delle voci): oggi le Strade; per le altre l'attribuzione resta registrata e l'analitica si scrive quando avranno il piano. */
function olm_div_analitica(int $div): bool { return (bool)db()->query("SELECT COUNT(*) FROM an_vds WHERE divisione_id = $div")->fetchColumn(); }
/**
 * Conferma l'attribuzione di una riga arrivata da Odoo: righe (divisione, voce, centro, importo) che sommano l'importo al centesimo.
 * Le attribuzioni precedenti restano come sostituite; l'analitica delle divisioni coinvolte si riscrive (mesi chiusi → rettifiche).
 */
function olm_attribuisci(int $az, int $id, array $R, bool $ricorda, string $chi): array
{
    $pdo = db(); $st = $pdo->prepare('SELECT * FROM ol_movimenti WHERE id = ? AND azienda_id = ?'); $st->execute([$id, $az]); $m = $st->fetch(); if (!$m) errore('Registrazione non trovata.', 404);
    if ($m['stato_odoo'] !== 'posted') errore('In Odoo la registrazione non è più confermata: non si attribuisce.');
    $tot = 0.0; $L = [];
    foreach ($R as $r) { $d = (int)($r['divisioneId'] ?? 0); $v = (int)($r['vdsId'] ?? 0) ?: null; $c = (int)($r['cdcId'] ?? 0) ?: null; $i = round((float)($r['importo'] ?? 0), 2);
        if (abs($i) < 0.005) continue;
        $dv = $pdo->query("SELECT id, nome FROM divisioni WHERE id = $d AND azienda_id = $az")->fetch(); if (!$dv) errore('Scegli la divisione di ogni riga.');
        if (olm_div_analitica($d) && !$v) errore("Nella divisione {$dv['nome']} indica la voce di analitica.");
        if ($v && !$pdo->query("SELECT 1 FROM an_vds WHERE id = $v AND divisione_id = $d AND natura = " . $pdo->quote($m['natura']))->fetchColumn()) errore('La voce scelta non è della divisione o non è di ' . $m['natura'] . '.');
        if ($c && !$pdo->query("SELECT 1 FROM an_cdc WHERE id = $c AND divisione_id = $d")->fetchColumn()) errore('Il centro scelto non è della divisione.');
        $L[] = [$d, $v, $c, $i, in_array($r['origine'] ?? '', ['conto', 'fornitore', 'testo'], true) ? $r['origine'] : 'manuale']; $tot += $i; }
    if (!$L) errore('Indica almeno una riga di attribuzione.');
    if (abs(round($tot, 2) - (float)$m['importo']) > 0.005) errore('Le righe sommano ' . number_format($tot, 2, ',', '.') . ' €: devono fare ' . number_format((float)$m['importo'], 2, ',', '.') . ' € al centesimo.');
    $ora = gmdate('Y-m-d H:i:s'); $pdo->beginTransaction();
    try {
        $vecchie = array_map('intval', $pdo->query("SELECT DISTINCT divisione_id FROM ol_attribuzioni WHERE movimento_id = $id AND sostituita_il IS NULL")->fetchAll(PDO::FETCH_COLUMN));
        $pdo->prepare('UPDATE ol_attribuzioni SET sostituita_il = ?, sostituita_da = ? WHERE movimento_id = ? AND sostituita_il IS NULL')->execute([$ora, $chi, $id]);
        $ins = $pdo->prepare('INSERT INTO ol_attribuzioni (movimento_id, divisione_id, vds_id, cdc_id, importo, origine, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($L as [$d, $v, $c, $i, $o]) $ins->execute([$id, $d, $v, $c, $i, $o, $ora, $chi]);
        $pdo->prepare("UPDATE ol_movimenti SET stato = 'attribuito', nota = '', aggiornato = ?, aggiornato_da = ? WHERE id = ?")->execute([$ora, $chi, $id]);
        if ($ricorda && $m['pdc_id']) foreach ($L as [$d, $v]) if ($v) $pdo->prepare('INSERT INTO an_conti_vds (divisione_id, pdc_id, vds_id, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE vds_id = VALUES(vds_id), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')->execute([$d, (int)$m['pdc_id'], $v, $ora, $chi]);
        foreach (array_unique(array_merge($vecchie, array_column($L, 0))) as $d) olm_analitica($m, (int)$d, $chi);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return olm_riga($az, $id);
}
/** Analitica della riga Odoo per una divisione: testata «odoo» e righe dalle attribuzioni in vigore (solo divisioni con il piano delle voci). */
function olm_analitica(array $m, int $div, string $chi): void
{
    if (!olm_div_analitica($div)) return;
    $pdo = db(); $tid = (int)$pdo->query("SELECT id FROM an_teste WHERE ol_movimento_id = {$m['id']} AND divisione_id = $div")->fetchColumn();
    $A = $m['stato'] === 'escluso' ? [] : $pdo->query("SELECT * FROM ol_attribuzioni WHERE movimento_id = {$m['id']} AND divisione_id = $div AND sostituita_il IS NULL")->fetchAll();
    if (!$tid && !$A) return;
    $desc = mb_substr('Odoo ' . $m['registrazione'] . ' · ' . ($m['partner'] ?: $m['conto']), 0, 255);
    if (!$tid) { $pdo->prepare("INSERT INTO an_teste (azienda_id, divisione_id, tipo, ol_movimento_id, data_reg, descrizione, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, 'odoo', ?, ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$m['azienda_id'], $div, $m['id'], $m['data'], $desc, $chi, $chi]); $tid = (int)$pdo->lastInsertId(); }
    $y = (int)substr($m['data'], 0, 4); $mm = (int)substr($m['data'], 5, 2);
    $D = array_map(fn($a) => ['md_riga_id' => null, 'data_reg' => $m['data'], 'anno' => $y, 'mese' => $mm, 'livello' => 'definitivo', 'natura' => $m['natura'], 'vds_id' => $a['vds_id'] ? (int)$a['vds_id'] : null,
        'cdc_id' => $a['cdc_id'] ? (int)$a['cdc_id'] : null, 'quantita' => null, 'um' => '', 'importo' => (float)$a['importo'], 'giorni' => null, 'descrizione' => mb_substr($m['descrizione'] ?: $m['conto'], 0, 255)], $A);
    an_testa_scrivi($tid, $div, $D, (string)$m['data'], $chi);
}
/** Esclude dall'analitica una riga (es. costo non pertinente): nota obbligatoria; l'eventuale analitica già scritta si toglie (mesi chiusi: rettifica). */
function olm_escludi(int $az, int $id, string $nota, string $chi): array
{
    $nota = trim($nota); if (mb_strlen($nota) < 5) errore('Scrivi perché la registrazione non va in analitica.');
    $pdo = db(); $st = $pdo->prepare('SELECT * FROM ol_movimenti WHERE id = ? AND azienda_id = ?'); $st->execute([$id, $az]); $m = $st->fetch(); if (!$m) errore('Registrazione non trovata.', 404);
    $pdo->beginTransaction();
    try {
        $div = array_map('intval', $pdo->query("SELECT DISTINCT divisione_id FROM ol_attribuzioni WHERE movimento_id = $id AND sostituita_il IS NULL")->fetchAll(PDO::FETCH_COLUMN));
        $pdo->prepare('UPDATE ol_attribuzioni SET sostituita_il = UTC_TIMESTAMP(), sostituita_da = ? WHERE movimento_id = ? AND sostituita_il IS NULL')->execute([$chi, $id]);
        $pdo->prepare("UPDATE ol_movimenti SET stato = 'escluso', nota = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([mb_substr($nota, 0, 500), $chi, $id]);
        $m['stato'] = 'escluso'; foreach ($div as $d) olm_analitica($m, $d, $chi);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return olm_riga($az, $id);
}

/* ---------- elenco ---------- */
const OLM_PAG = 100;
function olm_riga(int $az, int $id): array { $L = olm_elenco($az, ['id' => $id]); return $L['righe'][0] ?? []; }
function olm_elenco(int $az, array $F): array
{
    $pdo = db(); $W = ['m.azienda_id = ?']; $P = [$az];
    if (!empty($F['id'])) { $W[] = 'm.id = ?'; $P[] = (int)$F['id']; }
    elseif (($F['stato'] ?? 'aperti') === 'aperti') $W[] = "m.stato IN ('da_attribuire', 'da_rivedere')";
    elseif (isset(OLM_STATI[$F['stato'] ?? ''])) { $W[] = 'm.stato = ?'; $P[] = $F['stato']; }
    if (($q = trim((string)($F['q'] ?? ''))) !== '') foreach (preg_split('/\s+/', $q) as $w) { $W[] = "CONCAT_WS(' ', m.registrazione, m.partner, m.conto, m.descrizione, m.riferimento) LIKE ?"; $P[] = "%$w%"; }
    $wh = implode(' AND ', $W); $pag = max(0, (int)($F['pag'] ?? 0));
    $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(m.importo), 0) FROM ol_movimenti m WHERE $wh"); $st->execute($P); [$tot, $somma] = $st->fetch(PDO::FETCH_NUM);
    $st = $pdo->prepare("SELECT m.* FROM ol_movimenti m WHERE $wh ORDER BY m.data, m.id LIMIT " . OLM_PAG . ' OFFSET ' . $pag * OLM_PAG); $st->execute($P); $M = $st->fetchAll();
    $A = []; if ($M) foreach ($pdo->query('SELECT a.*, d.nome dn, CONCAT(v.codice, \' \', v.nome) vn, ' . an_cdc_nome_sql('c', 't') . ' cn FROM ol_attribuzioni a JOIN divisioni d ON d.id = a.divisione_id LEFT JOIN an_vds v ON v.id = a.vds_id
        LEFT JOIN an_cdc c ON c.id = a.cdc_id LEFT JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE a.sostituita_il IS NULL AND a.movimento_id IN (' . implode(',', array_map(fn($m) => (int)$m['id'], $M)) . ') ORDER BY a.id') as $a)
        $A[(int)$a['movimento_id']][] = ['divisioneId' => (int)$a['divisione_id'], 'divisione' => $a['dn'], 'vdsId' => (int)$a['vds_id'], 'vds' => (string)$a['vn'], 'cdcId' => (int)$a['cdc_id'], 'cdc' => (string)$a['cn'], 'importo' => (float)$a['importo'], 'origine' => $a['origine'], 'da' => $a['creato_da'], 'il' => $a['creato']];
    $T = null; try { $T = ol_disponibile() ? ol_target() : null; } catch (Throwable $e) {}
    $cont = []; foreach ($pdo->query("SELECT stato, COUNT(*) n FROM ol_movimenti WHERE azienda_id = $az GROUP BY stato") as $r) $cont[$r['stato']] = (int)$r['n'];
    return ['totale' => (int)$tot, 'somma' => round((float)$somma, 2), 'pagina' => $pag, 'perPagina' => OLM_PAG, 'conteggi' => $cont, 'stati' => OLM_STATI,
        'righe' => array_map(function ($m) use ($A, $T) { $p = in_array($m['stato'], ['da_attribuire', 'da_rivedere'], true) ? olm_proposta($m) : null;
            return ['id' => (int)$m['id'], 'registrazione' => $m['registrazione'], 'tipoOdoo' => $m['tipo_odoo'], 'data' => $m['data'], 'statoOdoo' => $m['stato_odoo'], 'partner' => $m['partner'], 'fornitoreId' => (int)$m['fornitore_id'], 'clienteId' => (int)$m['cliente_id'],
                'conto' => $m['conto'], 'pdcId' => (int)$m['pdc_id'], 'descrizione' => $m['descrizione'], 'riferimento' => $m['riferimento'], 'natura' => $m['natura'], 'importo' => (float)$m['importo'], 'stato' => $m['stato'], 'nota' => $m['nota'],
                'attribuzioni' => $A[(int)$m['id']] ?? [], 'proposta' => $p, 'link' => $T ? $T['url'] . '/odoo/action-account.action_move_journal_line/' . (int)$m['odoo_move_id'] : ''];
        }, $M)];
}
/** Divisioni dell'azienda con voci e centri di analitica (per i menu dell'attribuzione). */
function olm_scelte(int $az): array
{
    $pdo = db(); $o = [];
    foreach ($pdo->query("SELECT id, nome FROM divisioni WHERE azienda_id = $az ORDER BY id") as $d) { $id = (int)$d['id'];
        $o[] = ['id' => $id, 'nome' => $d['nome'], 'analitica' => olm_div_analitica($id),
            'voci' => array_map(fn($v) => ['id' => (int)$v['id'], 'nome' => $v['codice'] . ' ' . $v['nome'], 'natura' => $v['natura']], $pdo->query("SELECT id, codice, nome, natura FROM an_vds WHERE divisione_id = $id AND attivo = 1 ORDER BY codice")->fetchAll()),
            'centri' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => (string)$c['n']], $pdo->query('SELECT c.id, ' . an_cdc_nome_sql('c', 't') . " n FROM an_cdc c JOIN an_cdc_tipi t ON t.id = c.tipo_id WHERE c.divisione_id = $id AND c.attivo = 1 ORDER BY n")->fetchAll())]; }
    return $o;
}
function olm_api(string $a): void
{
    $u = richiedi_amministratore(); $az = AZ();
    try {
        switch ($a) {
            case 'olm_elenco': json_out(olm_elenco($az, ['stato' => (string)($_GET['stato'] ?? 'aperti'), 'q' => (string)($_GET['q'] ?? ''), 'pag' => (int)($_GET['pag'] ?? 0)]));
            case 'olm_scelte': json_out(['divisioni' => olm_scelte($az)]);
            case 'olm_attribuisci': $in = input(); $r = olm_attribuisci($az, (int)($in['id'] ?? 0), (array)($in['righe'] ?? []), !empty($in['ricorda']), $u['username']); registra('olm_attribuisci', 'riga ' . ($in['id'] ?? '')); json_out(['ok' => true, 'riga' => $r]);
            case 'olm_escludi': $in = input(); $r = olm_escludi($az, (int)($in['id'] ?? 0), (string)($in['nota'] ?? ''), $u['username']); registra('olm_escludi', 'riga ' . ($in['id'] ?? '')); json_out(['ok' => true, 'riga' => $r]);
            case 'olm_aggiorna': $T = ol_target(); $r = olm_sincronizza($T, $u['username']); registra('olm_aggiorna', json_encode($r)); json_out(['ok' => true, 'esito' => $r]);
        }
    } catch (RuntimeException $e) { errore($e->getMessage()); }
}
