<?php
/**
 * v330: prima nota verso Odoo dal gestionale. Primo genere: note spese, una registrazione per dipendente e mese (righe approvate delle note confermate,
 * non diventate fattura del fornitore). Una riga di costo per spesa (conto della riga o della categoria, convertito in Odoo); contropartite:
 * - spese con la carta personale (rimborso al dipendente): debito verso il dipendente, a scelta (impostazione ol_ns_modalita)
 *   «partner» = un solo conto di debito con il dipendente come partner in Odoo, oppure «conto» = un conto per ogni dipendente (tabella di conversione);
 * - spese con carta aziendale, carta carburante, Telepass: il conto della carta indicato nelle impostazioni.
 * Le note spese sono scontrini: nessuna IVA detratta. La registrazione va in Odoo in bozza (l'amministrazione la conferma) con x_gest_pn_id;
 * ogni riga del gestionale va una volta sola (ol_pn_righe, legame valido). Nulla si cancella: una registrazione tolta in Odoo si segna e i suoi legami non valgono più (le righe tornano da mandare).
 */

const PN_METODI_CARTA = ['carta_aziendale' => 'ol_ns_conto_carta_aziendale', 'carta_carburante' => 'ol_ns_conto_carta_carburante', 'telepass' => 'ol_ns_conto_telepass'];
const PN_IMPOSTAZIONI = ['ol_ns_modalita' => 'partner', 'ol_ns_conto_dipendenti' => '', 'ol_ns_conto_carta_aziendale' => '', 'ol_ns_conto_carta_carburante' => '', 'ol_ns_conto_telepass' => '', 'ol_ns_giornale' => 'MISC'];

/** Schema 200: registrazioni di prima nota mandate a Odoo e righe del gestionale che contengono; conversioni dei dipendenti (partner o conto). */
function pn_tabelle(PDO $pdo, string $T): void
{
    cv_crea_tabella($pdo, $T, 'dipendenti'); cv_crea_tabella($pdo, $T, 'dip_conti');
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_prima_nota (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, azienda_id INT NOT NULL, genere ENUM('note_spese') NOT NULL,
        dipendente_id INT NULL, anno SMALLINT NOT NULL, mese TINYINT NOT NULL, odoo_move_id INT NULL, numero VARCHAR(80) NOT NULL DEFAULT '', stato VARCHAR(12) NOT NULL DEFAULT '',
        totale DECIMAL(14,2) NOT NULL, inviato DATETIME NOT NULL, inviato_da VARCHAR(120) NOT NULL, aggiornato DATETIME NULL, errore VARCHAR(500) NOT NULL DEFAULT '',
        KEY k_olpn (db, genere, dipendente_id, anno, mese), KEY k_olpn_o (db, odoo_move_id),
        CONSTRAINT fk_olpn_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_olpn_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id),
        CONSTRAINT ck_olpn_mese CHECK (mese BETWEEN 1 AND 12)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ol_pn_righe (id INT AUTO_INCREMENT PRIMARY KEY, db VARCHAR(100) NOT NULL, md_riga_id INT NOT NULL, pn_id INT NOT NULL, odoo_line_id INT NULL,
        valida TINYINT NULL DEFAULT 1, UNIQUE KEY u_olpnr (db, md_riga_id, valida), KEY k_olpnr (pn_id),
        CONSTRAINT fk_olpnr_r FOREIGN KEY (md_riga_id) REFERENCES md_righe(id), CONSTRAINT fk_olpnr_pn FOREIGN KEY (pn_id) REFERENCES ol_prima_nota(id)) $T");
}
function pn_cfg(): array { $o = []; foreach (PN_IMPOSTAZIONI as $k => $d) $o[$k] = impostazione($k, $d); return $o; }

/** Righe delle note spese pronte per Odoo: note confermate, spese approvate con costo, non diventate fattura, non ancora mandate a questo database. */
function pn_ns_righe(int $az, string $db, ?int $dip = null, ?int $anno = null, ?int $mese = null): array
{
    $W = ["h.azienda_id = $az", "t.codice = 'NS'", "h.stato NOT IN ('bozza', 'annullato', 'in_autorizzazione', 'rifiutato')", "n.esito = 'ok'", 'r.importo > 0', 'r.qta_evasa = 0',
        'NOT EXISTS (SELECT 1 FROM ol_pn_righe x WHERE x.md_riga_id = r.id AND x.valida = 1 AND x.db = ' . db()->quote($db) . ')'];
    if ($dip) $W[] = "h.dipendente_id = $dip"; if ($anno) $W[] = "YEAR(n.data_spesa) = $anno"; if ($mese) $W[] = "MONTH(n.data_spesa) = $mese";
    return db()->query("SELECT r.id, r.importo, r.descrizione, r.pdc_id, c.pdc_id cat_pdc, c.nome cat, n.metodo, n.data_spesa, n.esercente, h.dipendente_id, CONCAT(d.cognome, ' ', d.nome) dip, h.divisione_id
        FROM md_righe r JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id JOIN ns_righe n ON n.md_riga_id = r.id JOIN ns_categorie c ON c.id = n.categoria_id
        JOIN dipendenti d ON d.id = h.dipendente_id WHERE " . implode(' AND ', $W) . ' ORDER BY d.cognome, d.nome, n.data_spesa, r.id')->fetchAll();
}
/** Riepilogo per dipendente e mese di quanto c'è da mandare, e registrazioni già mandate. */
function pn_elenco(int $az): array
{
    $T = ol_target(); $G = [];
    foreach (pn_ns_righe($az, $T['db']) as $r) { $k = $r['dipendente_id'] . '|' . substr($r['data_spesa'], 0, 7);
        $G[$k] ??= ['dipendenteId' => (int)$r['dipendente_id'], 'dipendente' => $r['dip'], 'mese' => substr($r['data_spesa'], 0, 7), 'spese' => 0, 'totale' => 0.0, 'rimborso' => 0.0, 'carte' => 0.0];
        $G[$k]['spese']++; $G[$k]['totale'] += (float)$r['importo']; $G[$k][$r['metodo'] === 'carta_personale' ? 'rimborso' : 'carte'] += (float)$r['importo']; }
    foreach ($G as &$g) foreach (['totale', 'rimborso', 'carte'] as $x) $g[$x] = round($g[$x], 2); unset($g);
    $st = db()->prepare("SELECT p.*, CONCAT(d.cognome, ' ', d.nome) dip FROM ol_prima_nota p LEFT JOIN dipendenti d ON d.id = p.dipendente_id WHERE p.db = ? AND p.azienda_id = ? ORDER BY p.id DESC LIMIT 200"); $st->execute([$T['db'], $az]);
    return ['cfg' => pn_cfg(), 'db' => $T['db'], 'daMandare' => array_values($G),
        'mandate' => array_map(fn($p) => ['id' => (int)$p['id'], 'dipendente' => $p['dip'], 'mese' => sprintf('%04d-%02d', $p['anno'], $p['mese']), 'totale' => (float)$p['totale'], 'odooId' => $p['odoo_move_id'] ? (int)$p['odoo_move_id'] : null,
            'numero' => $p['numero'], 'stato' => $p['stato'], 'inviato' => $p['inviato'], 'da' => $p['inviato_da'], 'errore' => $p['errore'], 'link' => $p['odoo_move_id'] ? ol_link((int)$p['odoo_move_id']) : ''], $st->fetchAll())];
}
/** Conto Odoo da un codice del piano dei conti del gestionale (impostazioni): conversione del conto. */
function pn_conto_da_codice(int $az, string $cod, string $cosa): int
{
    if ($cod === '') throw new RuntimeException("Indica nelle impostazioni della prima nota il conto per $cosa.");
    $st = db()->prepare('SELECT id FROM pdc WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $p = (int)$st->fetchColumn();
    if (!$p) throw new RuntimeException("Il conto $cod ($cosa) non è nel piano dei conti del gestionale.");
    $o = cv_odoo('conti', $p); if (!$o) throw new RuntimeException("Il conto $cod ($cosa) non ha la conversione verso Odoo (Tabelle di conversione › Piano dei conti).");
    return $o;
}
/** Partner Odoo del dipendente (conversione; se manca si cerca per codice fiscale o si crea) e registrazione della conversione. */
function pn_partner_dipendente(int $az, int $dip, string $chi): int
{
    if ($o = cv_odoo('dipendenti', $dip)) { if (ol_x('res.partner', 'search_count', [[['id', '=', $o]]])) return $o; }
    $d = db()->query("SELECT * FROM dipendenti WHERE id = $dip")->fetch(); if (!$d) throw new RuntimeException('Dipendente non trovato.');
    $cf = strtoupper(trim((string)$d['codice_fiscale'])); $o = 0; $come = 'trovato per codice fiscale';
    if ($cf !== '') $o = (int)(ol_x('res.partner', 'search', [[['l10n_it_codice_fiscale', '=', $cf], ['parent_id', '=', false]]], ['limit' => 1])[0] ?? 0);
    if (!$o) { $o = (int)ol_x('res.partner', 'create', [['name' => trim($d['cognome'] . ' ' . $d['nome']), 'is_company' => false, 'email' => (string)$d['email'], 'street' => (string)$d['indirizzo'], 'zip' => (string)$d['cap'],
        'city' => (string)$d['comune'], 'comment' => 'Dipendente (gestionale)'] + ($cf !== '' ? ['l10n_it_codice_fiscale' => $cf] : [])]); $come = 'creato dal collegamento'; }
    cv_odoo_registra('dipendenti', $az, $dip, $o, '', $chi, $come, null, $cf ?: null, trim($d['cognome'] . ' ' . $d['nome']));
    return $o;
}
/** Manda a Odoo (bozza) la registrazione delle note spese del dipendente per il mese. */
function pn_ns_invia(int $az, int $dip, string $mese, string $chi): array
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $mese, $mm)) throw new RuntimeException('Mese non valido.');
    $T = ol_target(); $C = pn_cfg(); $R = pn_ns_righe($az, $T['db'], $dip, (int)$mm[1], (int)$mm[2]);
    if (!$R) throw new RuntimeException('Per questo dipendente e mese non ci sono spese da mandare.');
    $comp = ol_azienda_odoo($az);
    $giorn = (int)(ol_x('account.journal', 'search', [[['code', '=', $C['ol_ns_giornale']], ['company_id', '=', $comp]]], ['limit' => 1])[0] ?? 0);
    if (!$giorn) throw new RuntimeException("In Odoo non c'è il giornale «{$C['ol_ns_giornale']}» per l'azienda: indicane il codice nelle impostazioni della prima nota.");
    $L = []; $mancano = []; $cred = [];
    foreach ($R as $r) {
        $pdc = (int)($r['pdc_id'] ?: $r['cat_pdc']); $acc = $pdc ? cv_odoo('conti', $pdc) : 0;
        if (!$acc) { $mancano[$r['cat']] = 1; continue; }
        $nome = mb_substr(date('d/m/Y', strtotime($r['data_spesa'])) . ' · ' . $r['cat'] . ($r['esercente'] !== '' ? ' · ' . $r['esercente'] : '') . ($r['descrizione'] !== '' ? ' · ' . $r['descrizione'] : ''), 0, 250);
        $L[] = [0, 0, ['name' => $nome, 'account_id' => $acc, 'debit' => round((float)$r['importo'], 2), 'credit' => 0, 'x_gest_riga_id' => (int)$r['id']]];
        $cred[$r['metodo']] = ($cred[$r['metodo']] ?? 0) + (float)$r['importo'];
    }
    if ($mancano) throw new RuntimeException('Manca il conto (o la sua conversione verso Odoo) per le categorie: ' . implode(', ', array_keys($mancano)) . ' (Note spese › Categorie e Tabelle di conversione).');
    $nomeDip = $R[0]['dip']; $rif = "Note spese $mese · $nomeDip";
    foreach ($cred as $met => $imp) {
        $imp = round($imp, 2); if (abs($imp) < 0.005) continue;
        if ($met === 'carta_personale') {
            if ($C['ol_ns_modalita'] === 'conto') { $acc = cv_odoo('dip_conti', $dip); if (!$acc) throw new RuntimeException("Il dipendente $nomeDip non ha il suo conto di debito in Odoo (Tabelle di conversione › Conti dei dipendenti).");
                $L[] = [0, 0, ['name' => "Rimborso spese $mese · $nomeDip", 'account_id' => $acc, 'debit' => 0, 'credit' => $imp]]; }
            else $L[] = [0, 0, ['name' => "Rimborso spese $mese · $nomeDip", 'account_id' => pn_conto_da_codice($az, $C['ol_ns_conto_dipendenti'], 'il debito verso i dipendenti'), 'partner_id' => pn_partner_dipendente($az, $dip, $chi), 'debit' => 0, 'credit' => $imp]];
        } else $L[] = [0, 0, ['name' => 'Spese pagate con ' . (NS_METODI[$met] ?? $met) . " · $nomeDip", 'account_id' => pn_conto_da_codice($az, $C[PN_METODI_CARTA[$met] ?? ''] ?? '', NS_METODI[$met] ?? $met), 'debit' => 0, 'credit' => $imp]];
    }
    $tot = round(array_sum(array_map(fn($r) => (float)$r['importo'], $R)), 2);
    $data = date('Y-m-t', strtotime("$mese-01"));
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO ol_prima_nota (db, azienda_id, genere, dipendente_id, anno, mese, totale, stato, inviato, inviato_da) VALUES (?, ?, 'note_spese', ?, ?, ?, ?, 'draft', UTC_TIMESTAMP(), ?)")
            ->execute([$T['db'], $az, $dip, (int)$mm[1], (int)$mm[2], $tot, $chi]); $pn = (int)$pdo->lastInsertId();
        $mid = (int)ol_x('account.move', 'create', [['move_type' => 'entry', 'journal_id' => $giorn, 'company_id' => $comp, 'date' => $data, 'ref' => $rif, 'x_gest_pn_id' => $pn, 'x_gest_rif' => "Gestionale $rif", 'line_ids' => $L]]);
        $pdo->prepare('UPDATE ol_prima_nota SET odoo_move_id = ?, aggiornato = UTC_TIMESTAMP() WHERE id = ?')->execute([$mid, $pn]);
        $LO = []; foreach (ol_x('account.move.line', 'search_read', [[['move_id', '=', $mid], ['x_gest_riga_id', '!=', 0]]], ['fields' => ['x_gest_riga_id']]) as $l) $LO[(int)$l['x_gest_riga_id']] = (int)$l['id'];
        $ins = $pdo->prepare('INSERT INTO ol_pn_righe (db, md_riga_id, pn_id, odoo_line_id) VALUES (?, ?, ?, ?)');
        foreach ($R as $r) $ins->execute([$T['db'], (int)$r['id'], $pn, $LO[(int)$r['id']] ?? null]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if (!empty($mid)) { try { ol_x('account.move', 'unlink', [[$mid]]); } catch (Throwable $x) {} } throw $e; }   // la bozza appena creata in Odoo si toglie se il gestionale non l'ha registrata
    registra('ol_pn_invia', "$rif → Odoo {$T['db']} #$mid");
    return ['ok' => true, 'odooId' => $mid, 'totale' => $tot, 'righe' => count($R)];
}
/** Stato delle registrazioni di prima nota mandate (numero, stato); una registrazione tolta in Odoo libera le sue righe, che tornano da mandare. */
function pn_sincronizza(array $T, string $chi): array
{
    $pdo = db(); $n = ['aggiornate' => 0, 'tolte' => 0];
    $P = $pdo->prepare("SELECT * FROM ol_prima_nota WHERE db = ? AND odoo_move_id IS NOT NULL AND stato <> 'tolta'"); $P->execute([$T['db']]); $P = $P->fetchAll(); if (!$P) return $n;
    $M = []; foreach (array_chunk(array_map(fn($p) => (int)$p['odoo_move_id'], $P), 200) as $B) foreach (ol_x('account.move', 'read', [$B], ['fields' => ['name', 'state']]) as $m) $M[(int)$m['id']] = $m;
    foreach ($P as $p) { $m = $M[(int)$p['odoo_move_id']] ?? null;
        if (!$m) { $pdo->prepare("UPDATE ol_prima_nota SET stato = 'tolta', errore = 'registrazione tolta in Odoo: le righe tornano da mandare', aggiornato = UTC_TIMESTAMP() WHERE id = ?")->execute([$p['id']]);
            $pdo->prepare('UPDATE ol_pn_righe SET valida = NULL WHERE pn_id = ?')->execute([$p['id']]); $n['tolte']++; continue; }   // i legami restano come storico, non più validi
        $pdo->prepare('UPDATE ol_prima_nota SET stato = ?, numero = ?, aggiornato = UTC_TIMESTAMP() WHERE id = ?')->execute([(string)$m['state'], $m['state'] === 'posted' ? (string)$m['name'] : '', $p['id']]); $n['aggiornate']++; }
    return $n;
}
function pn_api(string $a): void
{
    $u = richiedi_amministratore(); $az = AZ();
    try {
        switch ($a) {
            case 'pn_elenco': json_out(pn_elenco($az));
            case 'pn_cfg_salva': $in = input(); $set = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
                foreach (PN_IMPOSTAZIONI as $k => $d) if (array_key_exists($k, $in)) { $v = trim((string)$in[$k]); if ($k === 'ol_ns_modalita' && !in_array($v, ['partner', 'conto'], true)) errore('Modalità non valida.'); $set->execute([$k, mb_substr($v, 0, 40)]); }
                registra('pn_cfg', json_encode(array_intersect_key($in, PN_IMPOSTAZIONI))); json_out(['ok' => true, 'cfg' => pn_cfg()]);
            case 'pn_ns_invia': $in = input(); json_out(pn_ns_invia($az, (int)($in['dipendente'] ?? 0), (string)($in['mese'] ?? ''), $u['username']));
        }
    } catch (RuntimeException $e) { errore($e->getMessage()); }
}
