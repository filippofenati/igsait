<?php
/* ================= magazzino dal telefono e codici letti (v306) =================
 * - Codici: il codice letto (QR o codice a barre) si cerca nel nostro codice articolo, nei codici a barre imparati (articoli_codici: EAN del produttore,
 *   anche per fornitore) e nei codici dei fornitori (articoli_fornitori). Un codice sconosciuto si associa all'articolo alla prima lettura.
 *   Furgoni: QR «IGSA-MEZZO:<id>» stampato dal gestionale, oppure la targa.
 * - Etichette QR stampate dal gestionale per articoli (codice articolo) e furgoni.
 * - App del magazziniere: lista di prelievo → «Carica il furgone» (SM che evade la lista); lista di rientro → «Scarica il furgone» (RS);
 *   «Chiedi l'acquisto delle mancanze» (RdA con le quantità che mancano in magazzino) e avviso ai capi cantiere dell'area del cantiere.
 * - DDT ricevuto: alla registrazione il codice letto sul DDT diventa il codice del fornitore dell'articolo (articoli_fornitori), se manca.
 */
defined('PREVISTO') or exit;

const MZ_QR = 'IGSA-MEZZO:';

function mapp_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_codici (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, articolo_id INT NOT NULL, codice VARCHAR(80) NOT NULL, formato VARCHAR(20) NOT NULL DEFAULT '',
        fornitore_id INT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_artcod (azienda_id, codice), KEY k_artcod_a (articolo_id),
        CONSTRAINT fk_artcod_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_artcod_a FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE,
        CONSTRAINT fk_artcod_f FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL) $T");
}
function mapp_attivo(): bool { static $x = null; return $x ??= tabella_esiste('articoli_codici'); }

/** Cosa è il codice letto: articolo, furgone o sconosciuto. */
function cod_leggi(int $az, string $t): array
{
    $t = trim($t); if ($t === '') errore('Codice vuoto.');
    if (str_starts_with($t, MZ_QR)) { $id = (int)substr($t, strlen(MZ_QR)); $m = db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE id = $id AND azienda_id = $az")->fetch();
        if ($m) return ['tipo' => 'mezzo', 'id' => (int)$m['id'], 'nome' => $m['t'] . ' · ' . $m['descrizione']]; }
    $art = fn($id) => db()->query('SELECT id, codice, descrizione, um, inventario, movimenta' . (bar_attivo() ? ', tracciato' : ', 0 tracciato') . " FROM articoli WHERE id = $id")->fetch();
    $out = fn($a, $come) => ['tipo' => 'articolo', 'come' => $come, 'id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'tracciato' => (int)$a['tracciato'], 'inventario' => (int)$a['inventario']];
    $st = db()->prepare('SELECT id FROM articoli WHERE azienda_id = ? AND codice = ? AND attivo = 1'); $st->execute([$az, $t]); if ($x = $st->fetchColumn()) return $out($art((int)$x), 'codice articolo');
    if (mapp_attivo()) { $st = db()->prepare('SELECT articolo_id FROM articoli_codici WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $t]); if ($x = $st->fetchColumn()) return $out($art((int)$x), 'codice a barre'); }
    $st = db()->prepare('SELECT DISTINCT af.articolo_id FROM articoli_fornitori af JOIN articoli a ON a.id = af.articolo_id WHERE a.azienda_id = ? AND af.codice = ? AND a.attivo = 1 LIMIT 2'); $st->execute([$az, $t]); $L = $st->fetchAll(PDO::FETCH_COLUMN);
    if (count($L) === 1) return $out($art((int)$L[0]), 'codice del fornitore');
    $st = db()->prepare("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE azienda_id = ? AND REPLACE(targa, ' ', '') = REPLACE(?, ' ', '') AND targa <> ''"); $st->execute([$az, $t]);
    if ($m = $st->fetch()) return ['tipo' => 'mezzo', 'id' => (int)$m['id'], 'nome' => $m['t'] . ' · ' . $m['descrizione']];
    return ['tipo' => 'sconosciuto', 'codice' => $t, 'piu' => count($L) > 1 ? 1 : 0];
}
/** Associa un codice letto a un articolo (e, se indicato, al fornitore). */
function cod_impara(int $az, int $art, string $codice, string $formato, ?int $forn, string $chi): void
{
    $codice = trim($codice); if ($codice === '' || mb_strlen($codice) > 80) errore('Codice non valido.');
    if (!db()->query("SELECT 1 FROM articoli WHERE id = $art AND azienda_id = $az")->fetchColumn()) errore('Articolo non trovato.');
    $x = cod_leggi($az, $codice); if ($x['tipo'] === 'articolo' && $x['id'] !== $art) errore("Il codice è già di {$x['codice']} · {$x['descrizione']}.");
    if ($x['tipo'] === 'mezzo') errore('È il codice di un mezzo.');
    if ($forn && !db()->query("SELECT 1 FROM fornitori WHERE id = $forn AND azienda_id = $az")->fetchColumn()) $forn = null;
    db()->prepare('INSERT IGNORE INTO articoli_codici (azienda_id, articolo_id, codice, formato, fornitore_id, creato, creato_da) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$az, $art, $codice, mb_substr($formato, 0, 20), $forn, mb_substr($chi, 0, 60)]);
    if ($forn) db()->prepare("INSERT IGNORE INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, '', 0, 'codice letto')")->execute([$art, $forn, $codice]);   // il codice del fornitore, se per quel fornitore non c'è
}
/** Codice del fornitore imparato dal DDT ricevuto (solo se per quel fornitore l'articolo non ha ancora un codice). */
function cod_impara_ddt(int $art, int $forn, string $codice): void
{
    $codice = trim($codice); if (!$art || !$forn || $codice === '' || mb_strlen($codice) > 60) return;
    db()->prepare("INSERT IGNORE INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, '', 0, 'dal DDT ricevuto')")->execute([$art, $forn, $codice]);
}

/** Liste da evadere per il magazziniere: liste di prelievo (→ carico del furgone) e liste di rientro (→ reso al magazzino). */
function mapp_liste(int $az, array $magazzini): array
{
    $W = $magazzini ? ' AND ((t.codice = \'LP\' AND h.orig_id IN (' . implode(',', array_map('intval', $magazzini)) . ')) OR (t.codice = \'LR\' AND h.dest_id IN (' . implode(',', array_map('intval', $magazzini)) . ')))' : '';
    $L = db()->query("SELECT h.id, t.codice tc, h.anno, h.numero, h.data, h.orig_tipo, h.orig_id, h.dest_tipo, h.dest_id, k.codice kc, CONCAT(d.cognome, ' ', d.nome) cs
        FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN cantieri k ON k.id = h.cantiere_id LEFT JOIN dipendenti d ON d.id = h.caposquadra_id
        WHERE h.azienda_id = $az AND t.codice IN ('LP', 'LR') AND h.stato IN ('confermato', 'parziale')$W ORDER BY h.data, h.id LIMIT 200")->fetchAll();
    $mz = fn($id) => $id ? (string)db()->query("SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = " . (int)$id)->fetchColumn() : '';
    return array_map(fn($h) => ['id' => (int)$h['id'], 'tipo' => $h['tc'], 'numero' => $h['tc'] . ' ' . $h['anno'] . '/' . $h['numero'], 'data' => $h['data'], 'cantiere' => (string)$h['kc'], 'caposquadra' => (string)$h['cs'],
        'furgone' => $h['tc'] === 'LP' ? $mz($h['dest_tipo'] === 'mezzo' ? $h['dest_id'] : 0) : $mz($h['orig_tipo'] === 'mezzo' ? $h['orig_id'] : 0)], $L);
}
/** Lista con le righe da evadere, la giacenza del luogo da cui si preleva e i codici punzonati presenti. */
function mapp_lista(int $az, int $id): array
{
    $D = md_json($id); if (!in_array($D['tipo'], ['LP', 'LR'], true)) errore('Non è una lista di prelievo o di rientro.');
    $da = $D['tipo'] === 'LP' ? ['magazzino', $D['origId']] : ['mezzo', $D['origId']]; $G = $da[1] ? mag_giacenze($az, $da[0], $da[1]) : [];
    $R = [];
    foreach ($D['righe'] as $r) { if ($r['chiusa'] || !$r['articoloId']) continue; $res = round($r['quantita'] - $r['evasa'], 3); if ($res <= 0.0005) continue;
        $lot = $r['tracciato'] && $da[1] ? array_map(fn($l, $q) => ['codice' => (string)db()->query("SELECT codice FROM mag_lotti WHERE id = $l")->fetchColumn(), 'q' => $q], array_keys($g = bar_giacenze_luogo($az, $da[0], $da[1], $r['articoloId'])), $g) : [];
        $R[] = ['id' => $r['id'], 'articoloId' => $r['articoloId'], 'articolo' => $r['articolo'], 'um' => $r['um'], 'residuo' => $res, 'giacenza' => round((float)($G[$r['articoloId']] ?? 0), 3),
            'tracciato' => $r['tracciato'], 'lotto' => $r['lottoCodice'], 'lotti' => array_values(array_filter($lot, fn($x) => $x['codice'] !== '')), 'segnaletica' => $r['segnaletica'], 'riserva' => $r['riserva'] ?? '', 'note' => $r['note']]; }
    return ['id' => $id, 'tipo' => $D['tipo'], 'numero' => $D['numero'], 'data' => $D['data'], 'cantiere' => $D['cantiere'], 'caposquadra' => $D['caposquadra'], 'origTipo' => $D['origTipo'], 'origId' => $D['origId'], 'orig' => $D['orig'],
        'destTipo' => $D['destTipo'], 'destId' => $D['destId'], 'dest' => $D['dest'], 'righe' => $R, 'note' => $D['note']];
}
/** Evasione dal telefono: SM (carico del furgone) da LP, RS (reso al magazzino) da LR. $Q: rigaId => [quantita, lotto]. */
function mapp_evadi(array $u, int $az, int $id, int $mezzo, array $Q, string $uuid, int $dip): array
{
    $st = db()->prepare("SELECT ref_id FROM app_invii WHERE uuid = ? AND tipo = 'magazzino'"); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return ['id' => (int)$x, 'doppia' => true];
    md_inizializza($az, $u['username']); $L = mapp_lista($az, $id); $lp = $L['tipo'] === 'LP';
    $P = md_proposta($az, $lp ? 'SM' : 'RS', [$id]); $R = [];
    foreach ($P['righe'] as $r) { $q = $Q[(string)$r['origineRigaId']] ?? null; if ($q === null) continue; $qt = round((float)($q['quantita'] ?? 0), 3); if ($qt <= 0) continue;
        if ($qt > $r['quantita'] + 0.0005) errore(($r['articolo'] ?: $r['descrizione']) . ': più del residuo della lista (' . $r['quantita'] . ').');
        $R[] = ['articolo_id' => $r['articoloId'] ?: null, 'descrizione' => $r['descrizione'], 'um' => $r['um'], 'quantita' => $qt, 'origine_riga_id' => $r['origineRigaId'], 'note' => $r['note'], 'cantiere_id' => $r['cantiereRigaId'] ?: null,
            'lotto_codice' => trim((string)($q['lotto'] ?? '')) !== '' ? (string)$q['lotto'] : (string)($r['lottoCodice'] ?? '')]; }
    if (!$R) errore('Indica le quantità.');
    if ($lp) { if (!$mezzo) $mezzo = $L['destTipo'] === 'mezzo' ? (int)$L['destId'] : 0; if (!$mezzo) errore('Scegli il furgone (o leggi il suo QR).'); della_azienda('mezzi', $mezzo, 'Furgone'); }
    $cc = md_causale_cod($az, $lp ? 'TRF_FURG' : 'RESO_FURG') ?: errore('Causale mancante.');
    $h = ['data' => pr_oggi(), 'causale_id' => (int)$cc['id'], 'stato' => 'bozza', 'cantiere_id' => $P['cantiereId'] ?? null, 'caposquadra_id' => $P['caposquadraId'] ?? null, 'squadra_id' => $P['squadraId'] ?? null,
        'note' => ($lp ? 'Carico del furgone' : 'Rientro dal furgone') . ' dal telefono di ' . ($u['nome'] ?? $u['username'])]
        + ($lp ? ['orig_tipo' => 'magazzino', 'orig_id' => (int)$L['origId'], 'dest_tipo' => 'mezzo', 'dest_id' => $mezzo] : ['orig_tipo' => 'mezzo', 'orig_id' => (int)$L['origId'], 'dest_tipo' => 'magazzino', 'dest_id' => (int)$L['destId']]);
    if (!$lp && !$h['dest_id']) errore('La lista di rientro non ha il magazzino.');
    bar_righe_lotti($az, $R, (int)$cc['id'], null, true, $u['username']);
    $doc = md_crea($az, $lp ? 'SM' : 'RS', $h, $R, $u['username']); md_conferma($doc, $u['username']);
    db()->prepare("INSERT IGNORE INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'magazzino', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $doc, $dip]);
    $n = md_json($doc); return ['id' => $doc, 'numero' => $n['numero'], 'stato' => (string)db()->query("SELECT stato FROM md_teste WHERE id = $id")->fetchColumn()];
}
/** Mancanze della lista di prelievo → richiesta d'acquisto (quantità che mancano nel magazzino) e avviso ai capi cantiere dell'area. */
function mapp_mancanze(array $u, int $az, int $id): array
{
    $L = mapp_lista($az, $id); if ($L['tipo'] !== 'LP') errore('Le mancanze si chiedono dalla lista di prelievo.');
    $rif = 'Mancanze ' . $L['numero'];
    $st = db()->prepare("SELECT r.anno, r.numero FROM v_rda r WHERE r.azienda_id = ? AND r.oggetto = ? AND r.stato NOT IN ('annullata', 'rifiutata') LIMIT 1"); $st->execute([$az, $rif]);
    if ($x = $st->fetch()) errore("Le mancanze di questa lista sono già nella RdA {$x['anno']}/{$x['numero']}.");
    $righe = []; foreach ($L['righe'] as $r) { $m = round($r['residuo'] - max(0, $r['giacenza']), 3); if ($m > 0.0005) $righe[] = ['articoloId' => $r['articoloId'], 'descrizione' => '', 'um' => $r['um'], 'qta' => $m, 'note' => 'manca in magazzino per ' . $L['numero']]; }
    if (!$righe) errore('In magazzino c\'è tutto: nessuna mancanza.');
    $kid = (int)db()->query("SELECT cantiere_id FROM md_teste WHERE id = $id")->fetchColumn();
    $rid = rda_salva_dati($u, ['oggetto' => $rif, 'descrizione' => "Materiale che manca in magazzino per la lista di prelievo {$L['numero']}" . ($L['cantiere'] ? " (cantiere {$L['cantiere']})" : '') . '.', 'cantiereId' => $kid ?: null, 'dataEsecuzione' => max(pr_oggi(), (string)$L['data']), 'righe' => $righe]);
    rda_azione_esegui($u, 'rda_azione', ['id' => $rid, 'azione' => 'inserisci']);
    $rr = db()->query("SELECT anno, numero FROM v_rda WHERE id = $rid")->fetch(); $txt = "Mancano in magazzino " . count($righe) . " articoli della lista di prelievo {$L['numero']}" . ($L['cantiere'] ? " per il cantiere {$L['cantiere']}" : '') . ": chiesto l'acquisto (RdA {$rr['anno']}/{$rr['numero']}).";
    // avviso ai capi cantiere dell'area del cantiere (ruolo «capo_cantiere»)
    $div = divisione_di($az, 'strade'); $area = $kid ? db()->query("SELECT area_id FROM v_cantieri_strade WHERE id = $kid")->fetchColumn() : null; $n = 0;
    if ($div) { $U = db()->query("SELECT DISTINCT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = $div AND a.ruolo = 'capo_cantiere'" . ($area ? ' AND (u.area_id = ' . (int)$area . ' OR u.area_id IS NULL)' : ''))->fetchAll(PDO::FETCH_COLUMN);
        $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)'); foreach ($U as $x) { $ins->execute([$x, $az, $div, "#rda/$rid", $txt]); $n++; } }
    db()->prepare("UPDATE md_teste SET note = CONCAT(note, IF(note = '', '', '\n'), ?) WHERE id = ?")->execute(["RdA {$rr['anno']}/{$rr['numero']} per le mancanze", $id]);
    registra('mag_mancanze', "{$L['numero']} → RdA $rid"); return ['rdaId' => $rid, 'rda' => "{$rr['anno']}/{$rr['numero']}", 'righe' => count($righe), 'avvisati' => $n];
}
/** Etichette QR: articoli (codice articolo) e furgoni (IGSA-MEZZO:id). */
function mapp_etichette(int $az, array $art, array $mezzi, int $magazzino): array
{
    $A = [];
    if ($magazzino) $art = array_merge($art, array_keys(array_filter(mag_giacenze($az, 'magazzino', $magazzino), fn($q) => $q > 0.0005)));
    $art = array_values(array_unique(array_filter(array_map('intval', $art)))); $mezzi = array_values(array_unique(array_filter(array_map('intval', $mezzi))));
    if ($art) foreach (db()->query("SELECT codice, descrizione, um FROM articoli WHERE azienda_id = $az AND id IN (" . implode(',', $art) . ') ORDER BY codice') as $a) $A[] = ['qr' => $a['codice'], 'titolo' => $a['codice'], 'testo' => $a['descrizione']];
    if ($mezzi) foreach (db()->query("SELECT id, COALESCE(NULLIF(targa, ''), codice) t, descrizione FROM mezzi WHERE azienda_id = $az AND id IN (" . implode(',', $mezzi) . ') ORDER BY codice') as $m) $A[] = ['qr' => MZ_QR . $m['id'], 'titolo' => $m['t'], 'testo' => $m['descrizione']];
    return $A;
}

function mapp_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'cod_leggi': str_richiedi(); json_out(cod_leggi($az, (string)($_GET['codice'] ?? '')));
        case 'cod_impara': $u = str_richiedi('str_magazzino', 'M'); $in = input(); cod_impara($az, (int)($in['articoloId'] ?? 0), (string)($in['codice'] ?? ''), (string)($in['formato'] ?? ''), (int)($in['fornitoreId'] ?? 0) ?: null, $u['username']); json_out(['ok' => true]);
        case 'cod_elenco': str_richiedi(); $art = (int)($_GET['articolo'] ?? 0); della_azienda('articoli', $art, 'Articolo');
            json_out(['codici' => db()->query("SELECT c.id, c.codice, c.formato, f.ragione_sociale fornitore, c.creato, c.creato_da FROM articoli_codici c LEFT JOIN fornitori f ON f.id = c.fornitore_id WHERE c.articolo_id = $art ORDER BY c.id")->fetchAll()]);
        case 'cod_togli': $u = str_richiedi('str_magazzino', 'M'); $in = input(); db()->prepare('DELETE FROM articoli_codici WHERE id = ? AND azienda_id = ?')->execute([(int)($in['id'] ?? 0), $az]); registra('cod_togli', 'codice ' . (int)($in['id'] ?? 0)); json_out(['ok' => true]);
        case 'mag_mancanze': $u = str_richiedi('str_magazzino', 'M'); if (!puo($u, 'rda', 'M')) errore('Per chiedere l\'acquisto serve il permesso «Richieste d\'acquisto» in modifica.', 403);
            $id = (int)(input()['id'] ?? 0); della_azienda('md_teste', $id, 'Lista'); $r = mapp_mancanze($u, $az, $id); json_out(['ok' => true] + $r);   // la RdA ha la sua transazione
        case 'mag_etichette': str_richiedi('str_magazzino'); $in = input(); json_out(['etichette' => mapp_etichette($az, (array)($in['articoli'] ?? []), (array)($in['mezzi'] ?? []), (int)($in['magazzino'] ?? 0))]);
    }
}
/** API dell'app per il magazziniere (funzione dell'app «magazzino»). */
function mapp_app_api(string $a, array $d, array $disp): void
{
    $az = (int)$d['azienda_id']; $u = $GLOBALS['APP_CTX']['u'];
    $mag = array_map('intval', db()->query('SELECT magazzino_id FROM str_magazzino_utenti WHERE utente_id = ' . (int)$disp['utente_id'])->fetchAll(PDO::FETCH_COLUMN));
    switch ($a) {
        case 'app_cod_leggi': json_out(cod_leggi($az, (string)($_GET['codice'] ?? '')));
        case 'app_cod_impara': if (!app_puo($d, 'magazzino') && !app_puo($d, 'inventario')) errore('Funzione non prevista per il tuo ruolo.', 403);
            $in = input(); $ca = (int)($in['articoloId'] ?? 0); if (!db()->query("SELECT 1 FROM articoli WHERE id = $ca AND azienda_id = $az")->fetchColumn()) errore('Articolo non trovato.');
            if (function_exists('ind_codice')) ind_codice($az, $ca, (string)($in['codice'] ?? ''), (string)($in['formato'] ?? ''), (int)($in['fornitoreId'] ?? 0) ?: null, 'app', $u['username']);   // v336: secondo il parametro «codici»
            else cod_impara($az, $ca, (string)($in['codice'] ?? ''), (string)($in['formato'] ?? ''), (int)($in['fornitoreId'] ?? 0) ?: null, $u['username']); json_out(['ok' => true]);
        case 'app_mag_liste': app_richiedi($d, 'magazzino'); json_out(['liste' => mapp_liste($az, $mag), 'furgoni' => db()->query("SELECT id, CONCAT(COALESCE(NULLIF(targa, ''), codice), ' · ', descrizione) nome FROM mezzi WHERE azienda_id = $az AND attivo = 1 AND furgone = 1 ORDER BY codice")->fetchAll(PDO::FETCH_NUM)]);
        case 'app_mag_lista': app_richiedi($d, 'magazzino'); $id = (int)($_GET['id'] ?? 0); if (!db()->query("SELECT 1 FROM md_teste WHERE id = $id AND azienda_id = $az")->fetchColumn()) errore('Lista non trovata.'); json_out(['lista' => mapp_lista($az, $id)]);
        case 'app_mag_evadi': app_richiedi($d, 'magazzino'); $in = input(); $uuid = (string)($in['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Invio non valido.');
            $id = (int)($in['id'] ?? 0); if (!db()->query("SELECT 1 FROM md_teste WHERE id = $id AND azienda_id = $az")->fetchColumn()) errore('Lista non trovata.');
            $pdo = db(); $pdo->beginTransaction(); $r = mapp_evadi($u, $az, $id, (int)($in['mezzoId'] ?? 0), (array)($in['righe'] ?? []), $uuid, (int)$d['id']); $pdo->commit(); registra('app_mag_evadi', "lista $id → doc {$r['id']}"); json_out(['ok' => true] + $r);
        case 'app_mag_mancanze': app_richiedi($d, 'magazzino'); if (!app_puo($d, 'rda')) errore('Per chiedere l\'acquisto serve la funzione dell\'app «Richieste d\'acquisto».', 403);
            $id = (int)(input()['id'] ?? 0); if (!db()->query("SELECT 1 FROM md_teste WHERE id = $id AND azienda_id = $az")->fetchColumn()) errore('Lista non trovata.');
            $r = mapp_mancanze($u, $az, $id); json_out(['ok' => true] + $r);   // la RdA ha la sua transazione
    }
}
