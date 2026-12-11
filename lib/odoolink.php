<?php
/* v318: collegamento operativo gestionale ↔ Odoo.
   - Pro forma attive (FT) e passive (FF) del gestionale → bozze di fattura in Odoo, con l'id della testata (x_gest_testa_id)
     e di ogni riga (x_gest_riga_id), cliente o fornitore, IVA, termini di pagamento, CIG e CUP.
   - L'amministrazione le evade in Odoo: le attive si confermano (numero fiscale) e vanno allo SDI; le passive si abbinano
     alla fattura arrivata dallo SDI con il campo «Pro forma del gestionale» (proposto dal gestionale, confermato in Odoo).
   - Ritorno nel gestionale ogni 15 minuti o a richiesta: numero e data fiscali, stato, stato SDI, scadenze, incassi e pagamenti.
   - Fatture registrate in Odoo senza collegamento: elenco per le quadrature.
   Nell'ambiente di prova si usa solo il database Odoo dimostrativo (config «odoo_demo», scritta dalla produzione);
   in produzione il collegamento resta spento finché l'amministratore non lo attiva (impostazione ol_attivo).
   Nel gestionale le tabelle ol_* tengono solo i riferimenti e la copia di ciò che decide Odoo (mai inserito a mano). */

const OL_GIRO_OGNI = 900;   // ritorno automatico da Odoo: ogni 15 minuti
const OL_TIPI = ['FT' => 'attiva', 'FF' => 'passiva'];   // famiglie (v326: VI, VF, … sono FT; FA, FP, … sono FF)
const OL_SDI = ['' => '', 'requires_user_signature' => 'da firmare', 'being_sent' => 'in invio', 'processing' => 'in invio', 'forward_attempt' => 'in consegna',
    'forwarded' => 'consegnata', 'forward_failed' => 'non consegnata', 'accepted_by_pa_partner' => 'accettata dalla PA', 'rejected_by_pa_partner' => 'rifiutata dalla PA',
    'accepted_by_pa_partner_after_expiry' => 'accettata (decorrenza termini)', 'rejected' => 'scartata dallo SDI'];
const OL_STATI = ['draft' => 'bozza in Odoo', 'posted' => 'registrata', 'cancel' => 'annullata'];
const OL_PAG = ['not_paid' => 'da incassare/pagare', 'in_payment' => 'in pagamento', 'paid' => 'saldata', 'partial' => 'saldata in parte', 'reversed' => 'stornata', 'blocked' => 'bloccata', 'invoicing_legacy' => 'storico'];

function ol_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_doc (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, testa_id INT NOT NULL, verso VARCHAR(8) NOT NULL, odoo_id INT NULL, proforma_id INT NULL,
        numero VARCHAR(64) NOT NULL DEFAULT '', data DATE NULL, stato VARCHAR(12) NOT NULL DEFAULT '', pag_stato VARCHAR(20) NOT NULL DEFAULT '', sdi_stato VARCHAR(40) NOT NULL DEFAULT '',
        imponibile DECIMAL(14,2) NULL, totale DECIMAL(14,2) NULL, residuo DECIMAL(14,2) NULL, inviato DATETIME NOT NULL, inviato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, errore VARCHAR(500) NOT NULL DEFAULT '',
        UNIQUE KEY uk_old (db, testa_id), KEY k_old_o (db, odoo_id), CONSTRAINT fk_old_t FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE,
        CONSTRAINT ck_old_v CHECK (verso IN ('attiva', 'passiva'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_righe (db VARCHAR(100) NOT NULL, riga_id INT NOT NULL, odoo_line_id INT NOT NULL, PRIMARY KEY (db, riga_id),
        CONSTRAINT fk_olr_r FOREIGN KEY (riga_id) REFERENCES md_righe(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_scadenze (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, testa_id INT NOT NULL, odoo_line_id INT NOT NULL, scadenza DATE NULL,
        importo DECIMAL(14,2) NOT NULL, residuo DECIMAL(14,2) NOT NULL, UNIQUE KEY uk_ols (db, odoo_line_id), KEY k_ols (db, testa_id),
        CONSTRAINT fk_ols_t FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_pagamenti (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, testa_id INT NOT NULL, odoo_partial_id INT NOT NULL, data DATE NULL,
        importo DECIMAL(14,2) NOT NULL, documento VARCHAR(120) NOT NULL DEFAULT '', giornale VARCHAR(80) NOT NULL DEFAULT '', UNIQUE KEY uk_olp (db, odoo_partial_id), KEY k_olp (db, testa_id),
        CONSTRAINT fk_olp_t FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_orfani (db VARCHAR(100) NOT NULL, odoo_id INT NOT NULL, azienda_id INT NULL, tipo VARCHAR(12) NOT NULL, numero VARCHAR(64) NOT NULL DEFAULT '', data DATE NULL,
        partner VARCHAR(200) NOT NULL DEFAULT '', piva VARCHAR(32) NOT NULL DEFAULT '', totale DECIMAL(14,2) NULL, residuo DECIMAL(14,2) NULL, sdi_stato VARCHAR(40) NOT NULL DEFAULT '',
        aggiornato DATETIME NOT NULL, PRIMARY KEY (db, odoo_id)) $T");
    // v325: gli abbinamenti dei clienti e fornitori con Odoo sono nelle tabelle di conversione (cv_clienti, cv_fornitori)
}

/** Database Odoo del collegamento operativo: in prova solo quello dimostrativo, mai quello vero; in produzione solo se attivato. */
function ol_target(): array
{
    static $T = null; if ($T) return $T;
    if (amb_prova()) {
        $D = config()['odoo_demo'] ?? []; $u = rtrim((string)($D['url'] ?? ''), '/'); $db = (string)($D['db'] ?? '');
        if ($u === '' || $db === '') throw new RuntimeException('Nell\'ambiente di prova manca il database Odoo dimostrativo: impostalo in produzione (Amministrazione › Collegamento Odoo) e ricopia il programma nella prova.');
        if ($u === rtrim(impostazione('odoo_url', ''), '/') || $db === impostazione('odoo_db', '')) throw new RuntimeException('Il database Odoo della prova coincide con quello vero: collegamento rifiutato.');
        $GLOBALS['ODOO_ALT'] = ['url' => $u, 'db' => $db]; $GLOBALS['ODOO_PROVA_OK'] = true;
        return $T = ['url' => $u, 'db' => $db, 'demo' => true, 'rif' => (string)($D['rif_db'] ?? '')];
    }
    if (impostazione('ol_attivo', '0') !== '1') throw new RuntimeException('Il collegamento operativo con Odoo non è ancora attivo in produzione: si prova nell\'ambiente di prova con il database dimostrativo.');
    $C = odoo_cfg(); if ($C['url'] === '' || $C['db'] === '') throw new RuntimeException('Collegamento con Odoo non impostato.');
    return $T = ['url' => $C['url'], 'db' => $C['db'], 'demo' => false, 'rif' => $C['db']];
}
/** Collegamento disponibile (senza errori): per i giri automatici e per mostrare o no i riquadri. */
function ol_disponibile(): bool
{
    if (amb_prova()) return !empty(config()['odoo_demo']['url']);
    return impostazione('ol_attivo', '0') === '1' && impostazione('odoo_url', '') !== '';
}
function ol_x(string $modello, string $metodo, array $args = [], array $kw = [])
{
    ol_target(); return odoo_exec($modello, $metodo, $args, $kw);
}
function ol_link(int $id): string { $T = ol_target(); return $T['url'] . '/odoo/action-account.action_move_journal_line/' . $id; }
function ol_azienda_odoo(int $az): int
{
    $m = json_decode(impostazione('odoo_aziende', '{}'), true) ?: []; $c = (int)($m[(string)$az] ?? 0);
    if (!$c) throw new RuntimeException('Azienda del gestionale non abbinata a un\'azienda di Odoo (Amministrazione › Collegamento Odoo).');
    return $c;
}

/* ---------- preparazione di Odoo: campi di collegamento e loro posto nella fattura ---------- */
function ol_campo(string $model, string $name, array $def): string
{
    if (ol_x('ir.model.fields', 'search_count', [[['model', '=', $model], ['name', '=', $name]]])) return 'c\'era';
    $mid = (int)(ol_x('ir.model', 'search', [[['model', '=', $model]]])[0] ?? 0); if (!$mid) throw new RuntimeException("Modello $model non trovato in Odoo.");
    ol_x('ir.model.fields', 'create', [['model_id' => $mid, 'name' => $name, 'state' => 'manual', 'store' => true, 'copied' => false] + $def]);
    return 'creato';
}
function ol_prepara(): array
{
    $T = ol_target(); $R = [];
    $R['x_gest_testa_id'] = ol_campo('account.move', 'x_gest_testa_id', ['ttype' => 'integer', 'field_description' => 'Id testata nel gestionale', 'index' => true]);
    $R['x_gest_rif'] = ol_campo('account.move', 'x_gest_rif', ['ttype' => 'char', 'size' => 120, 'field_description' => 'Documento del gestionale']);
    $R['x_gest_proforma_id'] = ol_campo('account.move', 'x_gest_proforma_id', ['ttype' => 'many2one', 'relation' => 'account.move', 'on_delete' => 'set null', 'field_description' => 'Pro forma del gestionale']);
    $R['x_gest_riga_id'] = ol_campo('account.move.line', 'x_gest_riga_id', ['ttype' => 'integer', 'field_description' => 'Id riga nel gestionale']);
    $R['x_gest_divisione'] = ol_campo('account.move', 'x_gest_divisione', ['ttype' => 'char', 'size' => 60, 'field_description' => 'Divisione del gestionale', 'index' => true]);   // v327: solo informativo (la contabilità dell'azienda è unica)
    $R['x_gest_pn_id'] = ol_campo('account.move', 'x_gest_pn_id', ['ttype' => 'integer', 'field_description' => 'Prima nota del gestionale', 'index' => true]);   // v330: registrazioni di prima nota mandate dal gestionale
    prova_imposta('ol_campo_pn_' . $T['db'], '1');
    $R['x_gest_tipo'] = ol_campo('account.move', 'x_gest_tipo', ['ttype' => 'char', 'size' => 10, 'field_description' => 'Tipo documento del gestionale', 'index' => true]);   // v326: VI, VF, FA… dentro lo stesso registro IVA
    $base = ol_x('ir.model.data', 'search_read', [[['module', '=', 'account'], ['name', '=', 'view_move_form']]], ['fields' => ['res_id'], 'limit' => 1]);
    $vid = (int)($base[0]['res_id'] ?? 0); if (!$vid) throw new RuntimeException('Vista della fattura di Odoo non trovata.');
    $arch = '<data><xpath expr="//field[@name=\'partner_id\']" position="after">'
        . '<field name="x_gest_testa_id" invisible="1"/>'
        . '<field name="x_gest_rif" readonly="1" invisible="not x_gest_rif"/>'
        . '<field name="x_gest_tipo" string="Tipo documento del gestionale" readonly="1" invisible="not x_gest_tipo"/>'
        . '<field name="x_gest_divisione" string="Divisione del gestionale" readonly="1" invisible="not x_gest_divisione"/>'
        . '<field name="x_gest_proforma_id" string="Pro forma del gestionale" invisible="move_type not in (\'in_invoice\', \'in_refund\') or x_gest_testa_id" readonly="state != \'draft\'"'
        . ' domain="[(\'x_gest_testa_id\', \'!=\', 0), (\'state\', \'=\', \'draft\'), (\'move_type\', \'in\', (\'in_invoice\', \'in_refund\')), (\'partner_id\', \'=\', partner_id), (\'id\', \'!=\', id)]"'
        . ' options="{\'no_create\': True, \'no_open\': False}" placeholder="scegli la pro forma da evadere con questa fattura"/>'
        . '</xpath></data>';
    $ex = ol_x('ir.ui.view', 'search', [[['name', '=', 'igsa_gestionale_fattura'], ['model', '=', 'account.move']]]);
    if ($ex) { ol_x('ir.ui.view', 'write', [[(int)$ex[0]], ['arch' => $arch, 'inherit_id' => $vid]]); $R['vista'] = 'aggiornata'; }
    else { ol_x('ir.ui.view', 'create', [['name' => 'igsa_gestionale_fattura', 'model' => 'account.move', 'inherit_id' => $vid, 'mode' => 'extension', 'priority' => 99, 'arch' => $arch]]); $R['vista'] = 'creata'; }
    registra('ol_prepara', $T['db'] . ': ' . json_encode($R, JSON_UNESCAPED_UNICODE));
    return ['ok' => true, 'db' => $T['db'], 'campi' => $R];
}

/* ---------- anagrafiche: cliente/fornitore, IVA, pagamenti ---------- */
function ol_piva(string $p): string { $p = strtoupper(preg_replace('/\s+/', '', $p)); return preg_match('/^\d{11}$/', $p) ? "IT$p" : $p; }
/** Cliente o fornitore in Odoo: dalla tabella di conversione (v325), dalla partita IVA o dal codice fiscale; se manca si crea. L'abbinamento si registra nella conversione. */
function ol_partner(string $genere, int $id): int
{
    $T = ol_target(); $pdo = db(); $e = $genere === 'cliente' ? 'clienti' : 'fornitori';
    $tab = $genere === 'cliente' ? 'clienti' : 'fornitori'; $k = $genere === 'cliente' ? 'cliente_id' : 'fornitore_id';
    $st = $pdo->prepare("SELECT x.*, a.codice_project FROM $tab x LEFT JOIN {$tab}_amm a ON a.$k = x.id WHERE x.id = ?"); $st->execute([$id]); $c = $st->fetch();
    if (!$c) throw new RuntimeException(ucfirst($genere) . ' non trovato.');
    $o = cv_odoo($e, $id);
    if ($o && !ol_x('res.partner', 'search_count', [[['id', '=', $o]]])) $o = 0;
    $piva = ol_piva((string)$c['partita_iva']); $cf = strtoupper(trim((string)$c['codice_fiscale'])); $come = 'trovato per partita IVA';
    if (!$o && $piva !== '') $o = (int)(ol_x('res.partner', 'search', [[['vat', '=', $piva], ['parent_id', '=', false]]], ['limit' => 1])[0] ?? 0);
    if (!$o && $cf !== '') { $o = (int)(ol_x('res.partner', 'search', [[['l10n_it_codice_fiscale', '=', $cf], ['parent_id', '=', false]]], ['limit' => 1])[0] ?? 0); $come = 'trovato per codice fiscale'; }
    if (!$o) {
        $it = (int)(ol_x('res.country', 'search', [[['code', '=', 'IT']]])[0] ?? 0);
        $v = ['name' => (string)$c['ragione_sociale'], 'is_company' => true, 'street' => (string)$c['indirizzo'], 'zip' => (string)$c['cap'], 'city' => (string)$c['citta'],
            'email' => (string)$c['email'], 'phone' => (string)$c['telefono'], 'country_id' => $it ?: false, ($genere === 'cliente' ? 'customer_rank' : 'supplier_rank') => 1, 'ref' => (string)($c['codice_project'] ?? '')];
        if ($piva !== '') $v['vat'] = $piva; if ($cf !== '') $v['l10n_it_codice_fiscale'] = $cf;
        if (!empty($c['pec'])) $v['l10n_it_pec_email'] = (string)$c['pec'];
        if (!empty($c['codice_sdi'])) $v['l10n_it_pa_index'] = (string)$c['codice_sdi'];
        $o = (int)ol_x('res.partner', 'create', [$v]); $come = 'creato dal collegamento';
    }
    if ($o !== cv_odoo($e, $id)) cv_odoo_registra($e, (int)$c['azienda_id'], $id, $o, '', 'collegamento', $come, $T['db'], (string)($c['codice_project'] ?? '') ?: null, (string)$c['ragione_sociale']);
    return $o;
}
/** Imposta di Odoo per una riga: dal codice IVA del cliente/fornitore (tabella di conversione), altrimenti per aliquota (quella chiamata «22%»). */
function ol_tassa(string $uso, float $al, int $aliqId, int $company): int
{
    static $C = [];
    if ($aliqId) {
        $st = db()->prepare('SELECT codice, aliquota FROM aliquote_iva WHERE id = ?'); $st->execute([$aliqId]); $a = $st->fetch();
        if ($a && abs((float)$a['aliquota'] - $al) < 0.001 && ($t = cv_odoo('iva', $aliqId, $uso === 'sale' ? 'vendite' : 'acquisti'))) return $t;
    }
    $k = "$uso|$al|$company"; if (isset($C[$k])) return $C[$k];
    if ($al < 0.001) throw new RuntimeException('Riga con IVA 0: indica nel ' . ($uso === 'sale' ? 'cliente' : 'fornitore') . ' il codice IVA con la natura dell\'esenzione (dati amministrativi).');
    $L = ol_x('account.tax', 'search_read', [[['type_tax_use', '=', $uso], ['amount', '=', $al], ['amount_type', '=', 'percent'], ['price_include', '=', false], ['company_id', '=', $company]]],
        ['fields' => ['name'], 'order' => 'id']);
    if (!$L) throw new RuntimeException("In Odoo non c'è un'imposta " . ($uso === 'sale' ? 'di vendita' : 'd\'acquisto') . " al $al%.");
    $nome = rtrim(rtrim(number_format($al, 2, '.', ''), '0'), '.') . '%';
    foreach ($L as $x) if (trim($x['name']) === $nome) return $C[$k] = (int)$x['id'];
    return $C[$k] = (int)$L[0]['id'];
}
function ol_termini(string $genere, int $id): int
{
    $tab = $genere === 'cliente' ? 'clienti_amm' : 'fornitori_amm'; $k = $genere === 'cliente' ? 'cliente_id' : 'fornitore_id';
    $st = db()->prepare("SELECT a.pagamento_id FROM $tab a WHERE a.$k = ?"); $st->execute([$id]);
    return cv_odoo('pagamenti', (int)$st->fetchColumn());
}

/** Conto di ricavo o di costo per le righe: quello dell'ultima fattura registrata in Odoo dello stesso cliente/fornitore (come lo usava Project),
 *  altrimenti il conto indicato nelle impostazioni (ol_conto_ricavi / ol_conto_costi, codice del piano dei conti), altrimenti quello del registro. */
function ol_conto(string $verso, int $partner, int $company): int
{
    $tipi = $verso === 'attiva' ? ['out_invoice', 'out_refund'] : ['in_invoice', 'in_refund'];
    $L = ol_x('account.move.line', 'search_read', [[['partner_id', '=', $partner], ['move_id.move_type', 'in', $tipi], ['move_id.state', '=', 'posted'], ['display_type', '=', 'product'], ['company_id', '=', $company]]],
        ['fields' => ['account_id'], 'limit' => 1, 'order' => 'date desc, id desc']);
    if (!empty($L[0]['account_id'])) return (int)$L[0]['account_id'][0];
    $cod = impostazione($verso === 'attiva' ? 'ol_conto_ricavi' : 'ol_conto_costi', '');
    if ($cod !== '') return (int)(ol_x('account.account', 'search', [[['code', '=', $cod]]], ['limit' => 1])[0] ?? 0);
    return 0;
}

/* ---------- invio della pro forma ---------- */
function ol_testa(int $id): array
{
    $st = db()->prepare("SELECT t.*, y.codice tipo_cod, y.nome tipo_nome, y.fiscale tipo_fiscale, IF(y.fiscale <> '', IF(y.ciclo = 'attivo', 'FT', 'FF'), y.codice) tipo_fam, dv.nome div_nome FROM md_teste t JOIN md_tipi y ON y.id = t.tipo_id LEFT JOIN divisioni dv ON dv.id = t.divisione_id WHERE t.id = ?"); $st->execute([$id]); $t = $st->fetch();
    if (!$t) throw new RuntimeException('Documento non trovato.');
    return $t;
}
function ol_rif_doc(array $t): string { return $t['tipo_cod'] . ' ' . $t['anno'] . '/' . $t['numero'] . ((int)$t['revisione'] ? ' rev. ' . $t['revisione'] : ''); }
/** CIG e CUP dal contratto del documento (ODL, attuativo o accordo quadro: il primo che li ha). */
function ol_cig_cup(array $t): array
{
    $o = ['cig' => '', 'cup' => ''];
    foreach ([['str_odl', 'odl_id'], ['str_attuativi', 'att_id'], ['str_accordi_quadro', 'aq_id']] as [$tab, $k]) {
        if (empty($t[$k])) continue; $st = db()->prepare("SELECT cig, cup FROM $tab WHERE id = ?"); $st->execute([(int)$t[$k]]); $r = $st->fetch() ?: [];
        foreach (['cig', 'cup'] as $c) if ($o[$c] === '' && trim((string)($r[$c] ?? '')) !== '') $o[$c] = trim((string)$r[$c]);
    }
    return $o;
}
function ol_invia(int $testaId, string $chi): array
{
    $T = ol_target(); $pdo = db(); $t = ol_testa($testaId);
    $verso = OL_TIPI[$t['tipo_fam']] ?? null; if (!$verso) throw new RuntimeException('A Odoo vanno solo le fatture e le note di credito, a clienti e di fornitori.');
    $nota = $t['tipo_fiscale'] === 'nota';   // v326: nota di credito → rimborso in Odoo
    if (in_array($t['stato'], ['bozza', 'annullato'], true)) throw new RuntimeException('Conferma prima il documento: le bozze e gli annullati non vanno a Odoo.');
    $comp = ol_azienda_odoo((int)$t['azienda_id']);
    $genere = $verso === 'attiva' ? 'cliente' : 'fornitore'; $sid = (int)($verso === 'attiva' ? $t['cliente_id'] : $t['fornitore_id']);
    if (!$sid) throw new RuntimeException($verso === 'attiva' ? 'Il documento non ha il cliente.' : 'Il documento non ha il fornitore.');
    $st = $pdo->prepare('SELECT * FROM ol_doc WHERE db = ? AND testa_id = ?'); $st->execute([$T['db'], $testaId]); $d = $st->fetch() ?: null;
    $mid = $d ? (int)($d['proforma_id'] ?: $d['odoo_id']) : 0;
    if ($d && $d['odoo_id'] && $d['proforma_id'] && (int)$d['odoo_id'] !== (int)$d['proforma_id']) throw new RuntimeException('Pro forma già evasa in Odoo con ' . ($d['numero'] ?: 'la fattura arrivata dallo SDI') . ': non si rimanda.');
    if ($mid) {
        $m = ol_x('account.move', 'read', [[$mid]], ['fields' => ['state', 'name']])[0] ?? null;
        if ($m && $m['state'] !== 'draft') throw new RuntimeException('In Odoo il documento è già ' . (OL_STATI[$m['state']] ?? $m['state']) . ' (' . $m['name'] . '): non si rimanda.');
        if (!$m) $mid = 0;   // tolto in Odoo: si ricrea
    }
    $partner = ol_partner($genere, $sid); $termini = ol_termini($genere, $sid); $conto = ol_conto($verso, $partner, $comp);
    $tab = $genere === 'cliente' ? 'clienti_amm' : 'fornitori_amm'; $k = $genere === 'cliente' ? 'cliente_id' : 'fornitore_id';
    $q = $pdo->prepare("SELECT a.aliquota_iva_id, i.aliquota FROM $tab a LEFT JOIN aliquote_iva i ON i.id = a.aliquota_iva_id WHERE a.$k = ?"); $q->execute([$sid]); $qa = $q->fetch() ?: [];
    $aliq = (int)($qa['aliquota_iva_id'] ?? 0);
    $alDef = isset($qa['aliquota']) && $qa['aliquota'] !== null ? (float)$qa['aliquota'] : (float)impostazione('ol_iva_predefinita', '22');   // righe senza IVA (es. rate dei canoni): IVA del cliente/fornitore, altrimenti 22%
    $R = $pdo->prepare('SELECT r.*, c.codice cant FROM md_righe r LEFT JOIN cantieri c ON c.id = r.cantiere_id WHERE r.testa_id = ? ORDER BY r.ordine, r.id'); $R->execute([$testaId]); $R = $R->fetchAll();
    $linee = []; $ids = [];
    foreach ($R as $r) {
        $qt = (float)$r['quantita']; if (abs($qt) < 0.0005) continue;
        $pr = $r['prezzo'] !== null ? (float)$r['prezzo'] : ($r['importo'] !== null ? (float)$r['importo'] / $qt : null);
        if ($pr === null) throw new RuntimeException('La riga «' . mb_substr($r['descrizione'], 0, 60) . '» non ha prezzo né importo.');
        $nome = trim($r['descrizione']); if ($r['cant'] && !str_contains($nome, (string)$r['cant'])) $nome .= ' · cantiere ' . $r['cant'];
        if ($r['data_inizio'] && !str_contains($nome, date('d/m/Y', strtotime($r['data_inizio'])))) $nome .= ' · ' . date('d/m/Y', strtotime($r['data_inizio'])) . ($r['data_fine'] ? '–' . date('d/m/Y', strtotime($r['data_fine'])) : '');
        $linee[] = [0, 0, ['name' => $nome, 'quantity' => $qt, 'price_unit' => round($pr, 4), 'discount' => (float)($r['sconto'] ?? 0),
            'tax_ids' => [[6, 0, [ol_tassa($verso === 'attiva' ? 'sale' : 'purchase', $r['iva'] !== null ? (float)$r['iva'] : $alDef, $aliq, $comp)]]], 'x_gest_riga_id' => (int)$r['id']] + ($conto ? ['account_id' => $conto] : [])];
        $ids[] = (int)$r['id'];
    }
    if (!$linee) throw new RuntimeException('Il documento non ha righe con quantità.');
    $rif = ol_rif_doc($t); $cc = ol_cig_cup($t);
    $v = ['move_type' => ($verso === 'attiva' ? 'out_' : 'in_') . ($nota ? 'refund' : 'invoice'), 'partner_id' => $partner, 'company_id' => $comp, 'x_gest_testa_id' => $testaId, 'x_gest_tipo' => (string)$t['tipo_cod'], 'x_gest_divisione' => (string)($t['div_nome'] ?? ''),
        'x_gest_rif' => "Gestionale $rif", 'invoice_origin' => "Gestionale $rif", 'narration' => trim((string)$t['oggetto'] . ((string)$t['note'] !== '' ? "\n" . $t['note'] : ''))];
    if ($termini) $v['invoice_payment_term_id'] = $termini;
    if ($j = cv_odoo('tipi', (int)$t['tipo_id'])) $v['journal_id'] = $j;
    if ($nota && !empty($t['storno_di_id'])) {   // v329: nota di credito legata alla fattura stornata, se in Odoo è registrata
        $st = $pdo->prepare("SELECT odoo_id FROM ol_doc WHERE db = ? AND testa_id = ? AND stato = 'posted'"); $st->execute([$T['db'], (int)$t['storno_di_id']]);
        if ($o = (int)$st->fetchColumn()) $v['reversed_entry_id'] = $o; }   // v326: registro IVA del tipo (tabella di conversione); senza, il giornale predefinito di Odoo
    if ($verso === 'attiva') { $v['ref'] = "Pro forma $rif"; if ($cc['cig'] !== '') $v['l10n_it_cig'] = $cc['cig']; if ($cc['cup'] !== '') $v['l10n_it_cup'] = $cc['cup']; }
    else { $v['ref'] = trim((string)$t['riferimento']) !== '' ? trim((string)$t['riferimento']) : "Pro forma $rif"; $v['invoice_date'] = $t['data']; }
    if ($mid) ol_x('account.move', 'write', [[$mid], $v + ['invoice_line_ids' => array_merge([[5, 0, 0]], $linee)]]);
    else $mid = (int)ol_x('account.move', 'create', [$v + ['invoice_line_ids' => $linee]]);
    $pdo->prepare('DELETE FROM ol_righe WHERE db = ? AND riga_id IN (SELECT id FROM md_righe WHERE testa_id = ?)')->execute([$T['db'], $testaId]);
    $ins = $pdo->prepare('INSERT INTO ol_righe (db, riga_id, odoo_line_id) VALUES (?, ?, ?)');
    foreach (ol_x('account.move.line', 'search_read', [[['move_id', '=', $mid], ['x_gest_riga_id', '!=', 0]]], ['fields' => ['x_gest_riga_id']]) as $l)
        if (in_array((int)$l['x_gest_riga_id'], $ids, true)) $ins->execute([$T['db'], (int)$l['x_gest_riga_id'], (int)$l['id']]);
    $m = ol_x('account.move', 'read', [[$mid]], ['fields' => ['name', 'state', 'amount_untaxed', 'amount_total', 'amount_residual']])[0];
    $pdo->prepare("INSERT INTO ol_doc (db, testa_id, verso, odoo_id, proforma_id, stato, imponibile, totale, residuo, inviato, inviato_da, aggiornato, errore) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP(), '')
        ON DUPLICATE KEY UPDATE odoo_id = VALUES(odoo_id), proforma_id = VALUES(proforma_id), stato = VALUES(stato), imponibile = VALUES(imponibile), totale = VALUES(totale), residuo = VALUES(residuo), inviato = VALUES(inviato), inviato_da = VALUES(inviato_da), aggiornato = VALUES(aggiornato), errore = ''")
        ->execute([$T['db'], $testaId, $verso, $mid, $verso === 'passiva' ? $mid : null, $m['state'], $m['amount_untaxed'], $m['amount_total'], $m['amount_residual'], $chi]);
    registra('ol_invia', "$rif → Odoo " . $T['db'] . " #$mid");
    $diff = $t['totale'] !== null ? round((float)$m['amount_untaxed'] - (float)$t['totale'], 2) : null;   // md_teste.totale è l'imponibile
    return ['ok' => true, 'odooId' => $mid, 'imponibileOdoo' => (float)$m['amount_untaxed'], 'totaleOdoo' => (float)$m['amount_total'], 'differenza' => $diff];
}

/* ---------- ritorno da Odoo ---------- */
/** Passive: la fattura arrivata dallo SDI e confermata in Odoo con la «Pro forma del gestionale» prende il posto della pro forma (che si toglie). Proposta automatica dell'abbinamento sulle bozze arrivate. */
function ol_passive(array $T): array
{
    $pdo = db(); $n = ['evase' => 0, 'proposte' => 0];
    foreach (ol_x('account.move', 'search_read', [[['x_gest_proforma_id', '!=', false], ['x_gest_testa_id', '=', 0], ['state', '=', 'posted']]], ['fields' => ['x_gest_proforma_id', 'name']]) as $b) {
        $pid = (int)$b['x_gest_proforma_id'][0]; $p = ol_x('account.move', 'read', [[$pid]], ['fields' => ['x_gest_testa_id', 'x_gest_rif', 'state']])[0] ?? null;
        if (!$p || !(int)$p['x_gest_testa_id']) continue;
        $tid = (int)$p['x_gest_testa_id'];
        ol_x('account.move', 'write', [[(int)$b['id']], ['x_gest_testa_id' => $tid, 'x_gest_rif' => $p['x_gest_rif']]]);
        $pdo->prepare('UPDATE ol_doc SET odoo_id = ?, proforma_id = ?, aggiornato = UTC_TIMESTAMP() WHERE db = ? AND testa_id = ?')->execute([(int)$b['id'], $pid, $T['db'], $tid]);
        if ($p['state'] === 'draft') { ol_x('account.move', 'write', [[$pid], ['x_gest_testa_id' => 0]]); ol_x('account.move', 'unlink', [[$pid]]); }
        $pdo->prepare('DELETE FROM ol_righe WHERE db = ? AND riga_id IN (SELECT id FROM md_righe WHERE testa_id = ?)')->execute([$T['db'], $tid]);   // le righe ora sono quelle dello SDI
        registra('ol_evasa', 'pro forma ' . $p['x_gest_rif'] . ' evasa con ' . $b['name']); $n['evase']++;
    }
    // proposta: bozza di fattura fornitore senza collegamento, stesso fornitore e stesso totale di una sola pro forma
    $B = ol_x('account.move', 'search_read', [[['move_type', 'in', ['in_invoice', 'in_refund']], ['state', '=', 'draft'], ['x_gest_testa_id', '=', 0], ['x_gest_proforma_id', '=', false]]],
        ['fields' => ['partner_id', 'amount_total'], 'limit' => 500]);
    foreach ($B as $b) {
        if (empty($b['partner_id'])) continue;
        $P = ol_x('account.move', 'search_read', [[['move_type', 'in', ['in_invoice', 'in_refund']], ['state', '=', 'draft'], ['x_gest_testa_id', '!=', 0], ['partner_id', '=', (int)$b['partner_id'][0]], ['id', '!=', (int)$b['id']]]], ['fields' => ['amount_total']]);
        $P = array_values(array_filter($P, fn($p) => abs((float)$p['amount_total'] - (float)$b['amount_total']) < 0.01));
        if (count($P) === 1) { ol_x('account.move', 'write', [[(int)$b['id']], ['x_gest_proforma_id' => (int)$P[0]['id']]]); $n['proposte']++; }
    }
    return $n;
}
function ol_sincronizza(string $chi = 'automatico'): array
{
    $T = ol_target(); $pdo = db(); $t0 = microtime(true);
    $out = ol_passive($T);
    $D = $pdo->prepare('SELECT * FROM ol_doc WHERE db = ? AND odoo_id IS NOT NULL'); $D->execute([$T['db']]); $D = $D->fetchAll();
    $byOdoo = []; foreach ($D as $d) $byOdoo[(int)$d['odoo_id']] = $d;
    $out['documenti'] = 0; $out['tolti'] = 0;
    if ($byOdoo) {
        $M = ol_x('account.move', 'read', [array_keys($byOdoo)], ['fields' => ['name', 'state', 'invoice_date', 'amount_untaxed', 'amount_total', 'amount_residual', 'payment_state', 'l10n_it_edi_state', 'x_gest_testa_id', 'line_ids']]);
        $visti = [];
        $up = $pdo->prepare('UPDATE ol_doc SET numero = ?, data = ?, stato = ?, pag_stato = ?, sdi_stato = ?, imponibile = ?, totale = ?, residuo = ?, aggiornato = UTC_TIMESTAMP(), errore = ? WHERE id = ?');
        foreach ($M as $m) {
            $d = $byOdoo[(int)$m['id']]; $visti[(int)$m['id']] = 1; $out['documenti']++;
            $err = (int)$m['x_gest_testa_id'] !== (int)$d['testa_id'] ? 'in Odoo il documento non punta più a questa testata' : '';
            $up->execute([$m['state'] === 'posted' ? (string)$m['name'] : '', $m['invoice_date'] ?: null, $m['state'], (string)$m['payment_state'], (string)($m['l10n_it_edi_state'] ?: ''), $m['amount_untaxed'], $m['amount_total'], $m['amount_residual'], $err, $d['id']]);
            $pdo->prepare('DELETE FROM ol_scadenze WHERE db = ? AND testa_id = ?')->execute([$T['db'], $d['testa_id']]);
            if ($m['state'] !== 'posted') { $pdo->prepare('DELETE FROM ol_pagamenti WHERE db = ? AND testa_id = ?')->execute([$T['db'], $d['testa_id']]); continue; }
            $L = ol_x('account.move.line', 'search_read', [[['move_id', '=', (int)$m['id']], ['account_type', 'in', ['asset_receivable', 'liability_payable']]]],
                ['fields' => ['date_maturity', 'balance', 'amount_residual', 'matched_debit_ids', 'matched_credit_ids']]);
            $ins = $pdo->prepare('INSERT INTO ol_scadenze (db, testa_id, odoo_line_id, scadenza, importo, residuo) VALUES (?, ?, ?, ?, ?, ?)');
            $parz = [];
            foreach ($L as $l) { $ins->execute([$T['db'], $d['testa_id'], (int)$l['id'], $l['date_maturity'] ?: null, abs((float)$l['balance']), abs((float)$l['amount_residual'])]);
                foreach (array_merge($l['matched_debit_ids'] ?: [], $l['matched_credit_ids'] ?: []) as $p) $parz[(int)$p] = (int)$l['id']; }
            $pdo->prepare('DELETE FROM ol_pagamenti WHERE db = ? AND testa_id = ?')->execute([$T['db'], $d['testa_id']]);
            if ($parz) {
                $P = ol_x('account.partial.reconcile', 'read', [array_keys($parz)], ['fields' => ['amount', 'max_date', 'debit_move_id', 'credit_move_id']]);
                $mie = array_flip(array_column($L, 'id')); $altre = [];
                foreach ($P as $p) { $o = isset($mie[(int)$p['debit_move_id'][0]]) ? (int)$p['credit_move_id'][0] : (int)$p['debit_move_id'][0]; $altre[$o] = 1; }
                $AL = []; foreach (ol_x('account.move.line', 'read', [array_keys($altre)], ['fields' => ['move_id', 'journal_id', 'date']]) as $x) $AL[(int)$x['id']] = $x;
                $ip = $pdo->prepare('INSERT INTO ol_pagamenti (db, testa_id, odoo_partial_id, data, importo, documento, giornale) VALUES (?, ?, ?, ?, ?, ?, ?)');
                foreach ($P as $p) { $o = isset($mie[(int)$p['debit_move_id'][0]]) ? (int)$p['credit_move_id'][0] : (int)$p['debit_move_id'][0]; $x = $AL[$o] ?? null;
                    $ip->execute([$T['db'], $d['testa_id'], (int)$p['id'], $x['date'] ?? $p['max_date'] ?? null, (float)$p['amount'], mb_substr((string)($x['move_id'][1] ?? ''), 0, 120), mb_substr((string)($x['journal_id'][1] ?? ''), 0, 80)]); }
            }
        }
        foreach ($byOdoo as $oid => $d) if (!isset($visti[$oid])) {   // tolto in Odoo
            $pdo->prepare("UPDATE ol_doc SET odoo_id = NULL, stato = '', numero = '', errore = 'documento tolto in Odoo: si può rimandare', aggiornato = UTC_TIMESTAMP() WHERE id = ?")->execute([$d['id']]);
            $pdo->prepare('DELETE FROM ol_scadenze WHERE db = ? AND testa_id = ?')->execute([$T['db'], $d['testa_id']]); $pdo->prepare('DELETE FROM ol_pagamenti WHERE db = ? AND testa_id = ?')->execute([$T['db'], $d['testa_id']]); $out['tolti']++;
        }
    }
    // fatture registrate in Odoo senza collegamento al gestionale (dalla data di partenza del collegamento)
    $dal = impostazione('ol_dal_' . $T['db'], ''); if ($dal === '') { $dal = gmdate('Y-m-d'); prova_imposta('ol_dal_' . $T['db'], $dal); }
    $O = ol_x('account.move', 'search_read', [[['move_type', 'in', ['out_invoice', 'out_refund', 'in_invoice', 'in_refund']], ['state', '=', 'posted'], ['x_gest_testa_id', '=', 0], ['create_date', '>=', "$dal 00:00:00"]]],
        ['fields' => ['name', 'move_type', 'invoice_date', 'partner_id', 'amount_total', 'amount_residual', 'l10n_it_edi_state', 'company_id'], 'limit' => 2000]);
    $mc = array_flip(array_map('intval', json_decode(impostazione('odoo_aziende', '{}'), true) ?: []));
    $pdo->prepare('DELETE FROM ol_orfani WHERE db = ?')->execute([$T['db']]);
    $io = $pdo->prepare('INSERT INTO ol_orfani (db, odoo_id, azienda_id, tipo, numero, data, partner, piva, totale, residuo, sdi_stato, aggiornato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
    $pv = []; $pids = array_values(array_unique(array_filter(array_map(fn($x) => (int)($x['partner_id'][0] ?? 0), $O))));
    if ($pids) foreach (ol_x('res.partner', 'read', [$pids], ['fields' => ['vat']]) as $p) $pv[(int)$p['id']] = (string)($p['vat'] ?: '');
    foreach ($O as $x) $io->execute([$T['db'], (int)$x['id'], isset($x['company_id'][0], $mc[(int)$x['company_id'][0]]) ? (int)$mc[(int)$x['company_id'][0]] : null, $x['move_type'], (string)$x['name'], $x['invoice_date'] ?: null,
        mb_substr((string)($x['partner_id'][1] ?? ''), 0, 200), $pv[(int)($x['partner_id'][0] ?? 0)] ?? '', $x['amount_total'], $x['amount_residual'], (string)($x['l10n_it_edi_state'] ?: '')]);
    $out['orfani'] = count($O);
    if (tabella_esiste('ol_prima_nota')) $out['primaNota'] = pn_sincronizza($T, $chi);   // v330: prima nota mandata dal gestionale
    if (tabella_esiste('ol_movimenti')) $out['movimenti'] = olm_sincronizza($T, $chi);   // v328: righe di costo e ricavo da attribuire
    prova_imposta('ol_giro_' . $T['db'], gmdate('Y-m-d H:i:s'));
    $out['secondi'] = round(microtime(true) - $t0, 1);
    if ($chi !== 'automatico') registra('ol_aggiorna', json_encode($out, JSON_UNESCAPED_UNICODE));
    return ['ok' => true] + $out;
}
/** Giro automatico (dalle notifiche degli utenti collegati): ogni 15 minuti, mai con errori a video. */
function ol_automatico(): void
{
    if (!ol_disponibile()) return;
    try { $T = ol_target(); $u = impostazione('ol_giro_' . $T['db'], ''); if ($u !== '' && strtotime("$u UTC") > time() - OL_GIRO_OGNI) return;
        prova_imposta('ol_giro_' . $T['db'], gmdate('Y-m-d H:i:s')); ol_sincronizza(); } catch (Throwable $e) { error_log('[odoo] ' . $e->getMessage()); }
}

/* ---------- dati per le pagine ---------- */
/**
 * v327: quote di scadenze, incassi/pagamenti e residuo per riga del documento, calcolate al momento (non salvate) in proporzione al totale
 * con IVA di ogni riga; l'ultima riga prende gli arrotondamenti, così la somma delle quote è uguale al documento al centesimo.
 */
function ol_quote_righe(int $testaId, ?float $totale, ?float $residuo): array
{
    $R = db()->query("SELECT r.id, r.ordine, r.descrizione, r.importo, r.iva, k.codice cant FROM md_righe r LEFT JOIN cantieri k ON k.id = r.cantiere_id WHERE r.testa_id = $testaId ORDER BY r.ordine, r.id")->fetchAll();
    $R = array_values(array_filter($R, fn($r) => $r['importo'] !== null && abs((float)$r['importo']) >= 0.005)); if (!$R || $totale === null) return [];
    $peso = array_map(fn($r) => (float)$r['importo'] * (1 + (float)($r['iva'] ?? 0) / 100), $R); $tp = array_sum($peso); if (abs($tp) < 0.005) return [];
    $pagato = round($totale - (float)$residuo, 2); $o = []; $sT = 0.0; $sP = 0.0; $n = count($R);
    foreach ($R as $i => $r) { $ult = $i === $n - 1;
        $qt = $ult ? round($totale - $sT, 2) : round($totale * $peso[$i] / $tp, 2); $qp = $ult ? round($pagato - $sP, 2) : round($pagato * $peso[$i] / $tp, 2); $sT += $qt; $sP += $qp;
        $o[] = ['rigaId' => (int)$r['id'], 'riga' => (int)$r['ordine'], 'descrizione' => mb_substr((string)$r['descrizione'], 0, 120), 'cantiere' => (string)($r['cant'] ?? ''), 'imponibile' => round((float)$r['importo'], 2),
            'quota' => $qt, 'pagato' => $qp, 'residuo' => round($qt - $qp, 2), 'peso' => round($peso[$i] / $tp * 100, 2)]; }
    return $o;
}
function ol_stato_doc(int $testaId): array
{
    if (!ol_disponibile()) return ['attivo' => false];
    try { $T = ol_target(); } catch (Throwable $e) { return ['attivo' => false, 'motivo' => $e->getMessage()]; }
    $st = db()->prepare('SELECT * FROM ol_doc WHERE db = ? AND testa_id = ?'); $st->execute([$T['db'], $testaId]); $d = $st->fetch() ?: null;
    $S = db()->prepare('SELECT scadenza, importo, residuo FROM ol_scadenze WHERE db = ? AND testa_id = ? ORDER BY scadenza, id'); $S->execute([$T['db'], $testaId]);
    $P = db()->prepare('SELECT data, importo, documento, giornale FROM ol_pagamenti WHERE db = ? AND testa_id = ? ORDER BY data, id'); $P->execute([$T['db'], $testaId]);
    $nr = db()->prepare('SELECT COUNT(*) FROM ol_righe WHERE db = ? AND riga_id IN (SELECT id FROM md_righe WHERE testa_id = ?)'); $nr->execute([$T['db'], $testaId]);
    return ['attivo' => true, 'demo' => $T['demo'], 'db' => $T['db'], 'giro' => impostazione('ol_giro_' . $T['db'], ''),
        'doc' => $d ? ['odooId' => $d['odoo_id'] ? (int)$d['odoo_id'] : null, 'link' => $d['odoo_id'] ? ol_link((int)$d['odoo_id']) : '', 'verso' => $d['verso'], 'numero' => $d['numero'], 'data' => $d['data'],
            'stato' => $d['stato'], 'statoTxt' => OL_STATI[$d['stato']] ?? $d['stato'], 'pagamento' => OL_PAG[$d['pag_stato']] ?? $d['pag_stato'], 'sdi' => OL_SDI[$d['sdi_stato']] ?? $d['sdi_stato'],
            'imponibile' => $d['imponibile'] !== null ? (float)$d['imponibile'] : null, 'totale' => $d['totale'] !== null ? (float)$d['totale'] : null, 'residuo' => $d['residuo'] !== null ? (float)$d['residuo'] : null, 'inviato' => $d['inviato'], 'inviatoDa' => $d['inviato_da'],
            'aggiornato' => $d['aggiornato'], 'errore' => $d['errore'], 'evasaDaSdi' => $d['proforma_id'] && $d['odoo_id'] && (int)$d['proforma_id'] !== (int)$d['odoo_id'], 'righe' => (int)$nr->fetchColumn()] : null,
        'scadenze' => $S->fetchAll(), 'pagamenti' => $P->fetchAll(), 'quote' => $d ? ol_quote_righe($testaId, $d['totale'] !== null ? (float)$d['totale'] : null, $d['residuo'] !== null ? (float)$d['residuo'] : null) : []];
}
function ol_quadrature(int $az): array
{
    $T = ol_target(); $pdo = db();
    $O = $pdo->prepare('SELECT * FROM ol_orfani WHERE db = ? AND (azienda_id = ? OR azienda_id IS NULL) ORDER BY data DESC, odoo_id DESC'); $O->execute([$T['db'], $az]);
    $D = $pdo->prepare("SELECT d.*, y.codice tipo, t.anno, t.numero n, t.totale tot_gest, COALESCE(c.ragione_sociale, f.ragione_sociale) soggetto FROM ol_doc d JOIN md_teste t ON t.id = d.testa_id JOIN md_tipi y ON y.id = t.tipo_id
        LEFT JOIN clienti c ON c.id = t.cliente_id LEFT JOIN fornitori f ON f.id = t.fornitore_id WHERE d.db = ? AND t.azienda_id = ? ORDER BY d.inviato DESC LIMIT 500");
    $D->execute([$T['db'], $az]);
    $tipi = ['out_invoice' => 'Fattura a cliente', 'out_refund' => 'Nota di credito a cliente', 'in_invoice' => 'Fattura di fornitore', 'in_refund' => 'Nota di credito di fornitore'];
    return ['db' => $T['db'], 'demo' => $T['demo'], 'url' => $T['url'], 'giro' => impostazione('ol_giro_' . $T['db'], ''), 'dal' => impostazione('ol_dal_' . $T['db'], ''),
        'orfani' => array_map(fn($x) => ['odooId' => (int)$x['odoo_id'], 'link' => ol_link((int)$x['odoo_id']), 'tipo' => $tipi[$x['tipo']] ?? $x['tipo'], 'numero' => $x['numero'], 'data' => $x['data'],
            'partner' => $x['partner'], 'piva' => $x['piva'], 'totale' => (float)$x['totale'], 'residuo' => (float)$x['residuo'], 'sdi' => OL_SDI[$x['sdi_stato']] ?? $x['sdi_stato']], $O->fetchAll()),
        'collegati' => array_map(fn($x) => ['testaId' => (int)$x['testa_id'], 'doc' => $x['tipo'] . ' ' . $x['anno'] . '/' . $x['n'], 'soggetto' => (string)$x['soggetto'], 'verso' => $x['verso'],
            'numero' => $x['numero'], 'data' => $x['data'], 'stato' => OL_STATI[$x['stato']] ?? $x['stato'], 'pagamento' => OL_PAG[$x['pag_stato']] ?? $x['pag_stato'], 'sdi' => OL_SDI[$x['sdi_stato']] ?? $x['sdi_stato'],
            'impGest' => $x['tot_gest'] !== null ? (float)$x['tot_gest'] : null, 'impOdoo' => $x['imponibile'] !== null ? (float)$x['imponibile'] : null, 'totOdoo' => $x['totale'] !== null ? (float)$x['totale'] : null, 'residuo' => $x['residuo'] !== null ? (float)$x['residuo'] : null,
            'errore' => $x['errore'], 'link' => $x['odoo_id'] ? ol_link((int)$x['odoo_id']) : ''], $D->fetchAll())];
}
