<?php
/* ================= registro di magazzino fiscale, valore a costo medio ponderato, inventario e chiusura dell'anno (v305) =================
 * Il registro non si scrive a mano: si legge dai movimenti che i documenti registrano già (DDT, prelievi, prestazioni, resi, rettifiche).
 * - Perimetro fiscale: magazzini e furgoni sono giacenza (i passaggi fra loro sono interni e non compaiono); il cantiere è consumo (scarico);
 *   l'esterno (fornitore, cliente, rettifica) è carico o scarico. La consegna diretta del fornitore in cantiere non passa dalla giacenza.
 * - Solo gli articoli con «Nel registro di magazzino e nell'inventario» (articoli.inventario), che generano movimenti.
 * - Valore: costo medio ponderato annuale (OIC 13; art. 92 TUIR): (valore della giacenza iniziale + valore degli acquisti dell'anno) /
 *   (quantità iniziale + quantità acquistate). Acquisti: DDT del fornitore al prezzo della fattura (in attesa della fattura: prezzo dell'ordine, «provvisorio»),
 *   carichi manuali al loro prezzo, inventario iniziale al costo indicato. Scarichi, resi, eccedenze e ammanchi si valorizzano al costo medio.
 * - Chiusura dell'anno (amministrazione): fissa quantità e valori (mag_cmp, base dell'anno dopo) e blocca ogni movimento con data nell'anno chiuso.
 * - Inventario fisico (gestionale e app): conteggi per luogo e data; la conferma crea le rettifiche (RI) in aumento e in diminuzione.
 */
defined('PREVISTO') or exit;

const REG_LUOGHI_FISCALI = ['magazzino', 'mezzo'];

function reg_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('articoli', 'inventario')) {
        $pdo->exec('ALTER TABLE articoli ADD inventario TINYINT(1) NOT NULL DEFAULT 1');
        // proposta iniziale (indicazione di Filippo, 10/12/2026): solo articoli che generano movimenti; fuori per ora la segnaletica di cantiere, i DPI e le attrezzature
        $pdo->exec("UPDATE articoli a JOIN articoli_tipi t ON t.id = a.tipo_id SET a.inventario = IF(a.movimenta = 1 AND t.codice NOT IN ('DPI', 'ATT')" . (colonna_esiste('articoli', 'segnaletica') ? ' AND a.segnaletica = 0' : '') . ', 1, 0)');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_chiusure (azienda_id INT NOT NULL, anno SMALLINT NOT NULL, chiuso_il DATETIME NOT NULL, chiuso_da VARCHAR(60) NOT NULL DEFAULT '', note VARCHAR(1000) NOT NULL DEFAULT '',
        PRIMARY KEY (azienda_id, anno), CONSTRAINT fk_mch_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_cmp (azienda_id INT NOT NULL, anno SMALLINT NOT NULL, articolo_id INT NOT NULL, qta_iniziale DECIMAL(14,3) NOT NULL, valore_iniziale DECIMAL(14,2) NOT NULL,
        qta_acquisti DECIMAL(14,3) NOT NULL, valore_acquisti DECIMAL(14,2) NOT NULL, cmp DECIMAL(14,5) NULL, qta_finale DECIMAL(14,3) NOT NULL, valore_finale DECIMAL(14,2) NOT NULL,
        PRIMARY KEY (azienda_id, anno, articolo_id), CONSTRAINT fk_mcmp_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_mcmp_a FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_inventari (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, data DATE NOT NULL, luogo_tipo ENUM('magazzino','mezzo') NOT NULL, luogo_id INT NOT NULL,
        tipo ENUM('iniziale','periodico') NOT NULL DEFAULT 'periodico', stato ENUM('aperto','confermato','annullato') NOT NULL DEFAULT 'aperto', note VARCHAR(1000) NOT NULL DEFAULT '',
        rett_piu_id INT NULL, rett_meno_id INT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', confermato_il DATETIME NULL, confermato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_inv (azienda_id, stato), CONSTRAINT fk_inv_az FOREIGN KEY (azienda_id) REFERENCES aziende(id),
        CONSTRAINT fk_inv_p FOREIGN KEY (rett_piu_id) REFERENCES md_teste(id) ON DELETE SET NULL, CONSTRAINT fk_inv_m FOREIGN KEY (rett_meno_id) REFERENCES md_teste(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_inventario_righe (id INT AUTO_INCREMENT PRIMARY KEY, inventario_id INT NOT NULL, articolo_id INT NOT NULL, lotto_codice VARCHAR(60) NOT NULL DEFAULT '',
        quantita DECIMAL(12,3) NOT NULL, costo_unitario DECIMAL(14,5) NULL, nota VARCHAR(255) NOT NULL DEFAULT '', origine ENUM('gestionale','app') NOT NULL DEFAULT 'gestionale', uuid CHAR(36) NULL,
        contato_il DATETIME NOT NULL, contato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_invr_uuid (uuid), KEY k_invr (inventario_id, articolo_id),
        CONSTRAINT fk_invr_i FOREIGN KEY (inventario_id) REFERENCES mag_inventari(id) ON DELETE CASCADE, CONSTRAINT fk_invr_a FOREIGN KEY (articolo_id) REFERENCES articoli(id)) $T");
}
function reg_attivo(): bool { static $x = null; return $x ??= tabella_esiste('mag_chiusure'); }
/** Ultimo giorno chiuso (31/12 dell'ultimo anno chiuso) o ''. */
function reg_chiuso_fino(int $az): string { if (!reg_attivo()) return ''; $a = (int)db()->query("SELECT MAX(anno) FROM mag_chiusure WHERE azienda_id = $az")->fetchColumn(); return $a ? "$a-12-31" : ''; }
/** Blocco dei movimenti nell'anno chiuso (chiamato da mag_movimenti prima di cambiare i movimenti di un documento). */
function reg_controlla_chiusura(int $az, string $docTipo, int $docId, array $mov): void
{
    $f = reg_chiuso_fino($az); if ($f === '') return;
    $old = db()->prepare('SELECT MIN(data) FROM str_movimenti WHERE doc_tipo = ? AND doc_id = ?'); $old->execute([$docTipo, $docId]); $o = (string)$old->fetchColumn();
    $min = array_reduce($mov, fn($c, $m) => $c === '' || substr((string)$m['data'], 0, 10) < $c ? substr((string)$m['data'], 0, 10) : $c, '');
    foreach ([$o, $min] as $d) if ($d !== '' && $d <= $f) errore('Il magazzino del ' . substr($f, 0, 4) . ' è chiuso (registro di magazzino): i documenti con data fino al ' . date('d/m/Y', strtotime($f)) . ' non si cambiano. Registra la correzione con data nell\'anno aperto.');
}
/** Causale del movimento per il registro. */
function reg_causale(array $m): string
{
    $da = in_array($m['da_tipo'], REG_LUOGHI_FISCALI, true); $a = in_array($m['a_tipo'], REG_LUOGHI_FISCALI, true);
    if ($m['cc']) return (string)$m['cn'];
    if ($m['tc'] === 'SF') return 'Scarico al cantiere (materiale usato)';
    return $a ? ($m['da_tipo'] === 'cantiere' ? 'Rientro dal cantiere' : 'Carico') : ($m['a_tipo'] === 'cantiere' ? 'Scarico al cantiere' : 'Scarico');
}
/** Movimenti fiscali dell'anno (carichi e scarichi della giacenza), con il prezzo di acquisto dove serve. */
function reg_movimenti(int $az, int $anno, ?int $art = null): array
{
    $F = "'" . implode("','", REG_LUOGHI_FISCALI) . "'";
    $sql = "SELECT m.*, h.id hid, t.codice tc, h.anno ha, h.numero hn, h.riferimento hr, h.data_rif hdr, c.codice cc, c.nome cn, f.ragione_sociale fn, " . (bar_attivo() ? '(SELECT l.codice FROM mag_lotti l WHERE l.id = m.lotto_id)' : 'NULL') . " lc,
            (SELECT r.id FROM md_righe r WHERE r.testa_id = h.id AND r.articolo_id = m.articolo_id AND r.quantita = m.quantita" . (bar_attivo() ? ' AND r.lotto_id <=> m.lotto_id' : '') . " ORDER BY r.id LIMIT 1) rid,
            (SELECT i.tipo FROM mag_inventari i WHERE i.rett_piu_id = h.id) inv
        FROM str_movimenti m JOIN articoli a ON a.id = m.articolo_id LEFT JOIN md_teste h ON m.doc_tipo = 'md' AND h.id = m.doc_id LEFT JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN md_causali c ON c.id = h.causale_id
        LEFT JOIN fornitori f ON f.id = h.fornitore_id
        WHERE m.azienda_id = $az AND a.inventario = 1 AND a.movimenta = 1 AND YEAR(m.data) = $anno AND ((m.da_tipo IN ($F)) XOR (m.a_tipo IN ($F)))" . ($art ? " AND m.articolo_id = $art" : '') . '
        ORDER BY m.articolo_id, m.data, m.id';
    $MM = db()->query($sql)->fetchAll(); $rid = array_filter(array_map(fn($m) => (int)$m['rid'], $MM)); $PR = [];
    if ($rid) foreach (db()->query("SELECT r.id, r.prezzo rp, r.sconto rs,
            (SELECT x.prezzo * (1 - COALESCE(x.sconto, 0) / 100) FROM md_righe x JOIN md_teste xh ON xh.id = x.testa_id JOIN md_tipi xt ON xt.id = xh.tipo_id WHERE (xt.codice = 'FF' OR (xt.fiscale = 'fattura' AND xt.ciclo = 'passivo')) AND xh.stato <> 'annullato' AND x.origine_riga_id = r.id AND x.prezzo IS NOT NULL ORDER BY x.id DESC LIMIT 1) pff,
            (SELECT o.prezzo * (1 - COALESCE(o.sconto, 0) / 100) FROM md_righe o WHERE o.id = r.origine_riga_id AND o.prezzo IS NOT NULL) pof
            FROM md_righe r WHERE r.id IN (" . implode(',', array_unique($rid)) . ')') as $x) $PR[(int)$x['id']] = $x;
    $o = [];
    foreach ($MM as $m) { $m += ['rp' => null, 'rs' => null, 'pff' => null, 'pof' => null]; if ($m['rid'] && isset($PR[(int)$m['rid']])) $m = array_merge($m, $PR[(int)$m['rid']]);
        $car = in_array($m['a_tipo'], REG_LUOGHI_FISCALI, true); $q = (float)$m['quantita'];
        // acquisto: DDT del fornitore (prezzo della fattura, altrimenti dell'ordine: provvisorio), carico manuale, inventario iniziale; il resto vale al costo medio
        $acq = $car && (in_array($m['cc'], ['CAR_FORN', 'CAR_MAG'], true) || $m['inv'] === 'iniziale');
        $p = null; $prov = false;
        if ($acq) { if ($m['cc'] === 'CAR_FORN') { if ($m['pff'] !== null) $p = (float)$m['pff']; elseif ($m['pof'] !== null) { $p = (float)$m['pof']; $prov = true; } }
            elseif ($m['rp'] !== null) $p = (float)$m['rp'] * (1 - (float)($m['rs'] ?? 0) / 100); }
        $doc = $m['tc'] ? $m['tc'] . ' ' . $m['ha'] . '/' . $m['hn'] . ($m['hr'] ? ' (rif. ' . $m['hr'] . ($m['hdr'] ? ' del ' . date('d/m/Y', strtotime($m['hdr'])) : '') . ')' : '') : $m['doc_tipo'] . ' ' . $m['doc_id'];
        $o[(int)$m['articolo_id']][] = ['data' => $m['data'], 'doc' => $doc, 'docId' => (int)($m['hid'] ?? 0), 'causale' => $m['inv'] === 'iniziale' ? 'Inventario iniziale' : reg_causale($m), 'fornitore' => (string)$m['fn'],
            'carico' => $car ? $q : 0.0, 'scarico' => $car ? 0.0 : $q, 'lotto' => (string)($m['lc'] ?? ''), 'acquisto' => $acq ? 1 : 0, 'prezzo' => $p, 'provvisorio' => $prov ? 1 : 0];
    }
    return $o;
}
/** Situazione dell'anno per articolo: iniziale (chiusura dell'anno prima o calcolo), acquisti, costo medio ponderato, finale. */
function reg_anno(int $az, int $anno, ?int $art = null, int $prof = 0): array
{
    static $c = []; $k = "$az|$anno|" . ($art ?? 0); if (isset($c[$k])) return $c[$k];
    $I = [];   // iniziali
    $chiusoPrima = (int)db()->query("SELECT COUNT(*) FROM mag_chiusure WHERE azienda_id = $az AND anno = " . ($anno - 1))->fetchColumn();
    if ($chiusoPrima) foreach (db()->query("SELECT * FROM mag_cmp WHERE azienda_id = $az AND anno = " . ($anno - 1) . ($art ? " AND articolo_id = $art" : '')) as $x) $I[(int)$x['articolo_id']] = [(float)$x['qta_finale'], (float)$x['valore_finale']];
    elseif ($prof < 15 && (int)db()->query("SELECT COUNT(*) FROM str_movimenti WHERE azienda_id = $az AND YEAR(data) < $anno")->fetchColumn())
        foreach (reg_anno($az, $anno - 1, $art, $prof + 1)['articoli'] as $a => $x) $I[$a] = [$x['qtaFinale'], $x['valoreFinale']];
    $M = reg_movimenti($az, $anno, $art); $ids = array_unique(array_merge(array_keys($M), array_keys(array_filter($I, fn($x) => abs($x[0]) > 0.0005))));
    $A = $ids ? db()->query('SELECT id, codice, descrizione, um FROM articoli WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(PDO::FETCH_UNIQUE) : [];
    $o = [];
    foreach ($ids as $a) { $a = (int)$a; [$qi, $vi] = $I[$a] ?? [0.0, 0.0]; $L = $M[$a] ?? [];
        $qa = 0.0; $va = 0.0; $prov = 0; $senza = 0; $car = 0.0; $sca = 0.0;
        foreach ($L as $m) { $car += $m['carico']; $sca += $m['scarico']; if ($m['acquisto']) { if ($m['prezzo'] === null) { $senza++; continue; } $qa += $m['carico']; $va += $m['carico'] * $m['prezzo']; if ($m['provvisorio']) $prov++; } }
        $cmp = ($qi + $qa) > 0.0005 ? ($vi + $va) / ($qi + $qa) : null; $qf = round($qi + $car - $sca, 3);
        $g = $qi; foreach ($L as &$m) { $g += $m['carico'] - $m['scarico']; $m['giacenza'] = round($g, 3); } unset($m);
        $o[$a] = ['id' => $a, 'codice' => $A[$a]['codice'] ?? '', 'descrizione' => $A[$a]['descrizione'] ?? '', 'um' => $A[$a]['um'] ?? '', 'qtaIniziale' => round($qi, 3), 'valoreIniziale' => round($vi, 2),
            'carichi' => round($car, 3), 'scarichi' => round($sca, 3), 'qtaAcquisti' => round($qa, 3), 'valoreAcquisti' => round($va, 2), 'cmp' => $cmp === null ? null : round($cmp, 5),
            'qtaFinale' => $qf, 'valoreFinale' => $cmp === null || $qf <= 0 ? 0.0 : round($qf * $cmp, 2), 'provvisori' => $prov, 'senzaPrezzo' => $senza, 'negativa' => $qf < -0.0005 || (bool)array_filter($L, fn($m) => $m['giacenza'] < -0.0005) ? 1 : 0, 'righe' => $L];
    }
    uasort($o, fn($x, $y) => strcmp($x['codice'], $y['codice']));
    return $c[$k] = ['anno' => $anno, 'chiuso' => (int)db()->query("SELECT COUNT(*) FROM mag_chiusure WHERE azienda_id = $az AND anno = $anno")->fetchColumn() > 0, 'articoli' => $o];
}

/** Giacenza teorica di un luogo a una data, per articolo e codice punzonato: ["art|codice" => q]. */
function inv_teorica(int $az, string $tipo, int $id, string $data): array
{
    $st = db()->prepare('SELECT m.articolo_id, ' . (bar_attivo() ? "COALESCE(l.codice, '')" : "''") . " c, SUM(CASE WHEN m.a_tipo = ? AND m.a_id = ? THEN m.quantita ELSE 0 END) - SUM(CASE WHEN m.da_tipo = ? AND m.da_id = ? THEN m.quantita ELSE 0 END) q
        FROM str_movimenti m JOIN articoli a ON a.id = m.articolo_id " . (bar_attivo() ? 'LEFT JOIN mag_lotti l ON l.id = m.lotto_id ' : '') . "WHERE m.azienda_id = ? AND a.inventario = 1 AND m.data <= ? AND ((m.a_tipo = ? AND m.a_id = ?) OR (m.da_tipo = ? AND m.da_id = ?)) GROUP BY m.articolo_id, c HAVING ABS(q) > 0.0005");
    $st->execute([$tipo, $id, $tipo, $id, $az, $data, $tipo, $id, $tipo, $id]); $o = []; foreach ($st as $r) $o[(int)$r['articolo_id'] . '|' . $r['c']] = round((float)$r['q'], 3); return $o;
}
function inv_get(int $id): array { $i = db()->query("SELECT * FROM mag_inventari WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$i) errore('Inventario non trovato.', 404); return $i; }
function inv_luogo(array $i): string { return $i['luogo_tipo'] === 'magazzino' ? 'Magazzino ' . db()->query('SELECT nome FROM str_magazzini WHERE id = ' . (int)$i['luogo_id'])->fetchColumn() : 'Furgone ' . db()->query("SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = " . (int)$i['luogo_id'])->fetchColumn(); }
/** Confronto conteggi / giacenza teorica, per articolo e codice punzonato. */
function inv_confronto(array $i): array
{
    $T = inv_teorica((int)$i['azienda_id'], $i['luogo_tipo'], (int)$i['luogo_id'], $i['data']); $C = []; $K = [];
    foreach (db()->query('SELECT * FROM mag_inventario_righe WHERE inventario_id = ' . (int)$i['id'] . ' AND articolo_id IS NOT NULL ORDER BY id') as $r) { $k = (int)$r['articolo_id'] . '|' . $r['lotto_codice'];   // v335: i pezzi da riconoscere (senza articolo) restano fuori finché non si abbinano
        $C[$k] = ($C[$k] ?? 0) + (float)$r['quantita']; if ($r['costo_unitario'] !== null) $K[$k] = (float)$r['costo_unitario']; }
    $keys = array_unique(array_merge(array_keys($C), array_keys($T))); $ids = array_unique(array_map(fn($k) => (int)explode('|', $k)[0], $keys));
    $A = $ids ? db()->query('SELECT id, codice, descrizione, um, ' . (bar_attivo() ? 'tracciato' : '0 tracciato') . ' FROM articoli WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_UNIQUE) : [];
    $o = []; foreach ($keys as $k) { [$a, $c] = explode('|', $k, 2); $a = (int)$a; $ct = $C[$k] ?? null; $te = $T[$k] ?? 0.0;
        $o[] = ['articoloId' => $a, 'codice' => $A[$a]['codice'] ?? '', 'descrizione' => $A[$a]['descrizione'] ?? '', 'um' => $A[$a]['um'] ?? '', 'tracciato' => (int)($A[$a]['tracciato'] ?? 0), 'lotto' => $c,
            'contata' => $ct === null ? null : round($ct, 3), 'teorica' => $te, 'differenza' => round(($ct ?? 0) - $te, 3), 'costo' => $K[$k] ?? null]; }
    usort($o, fn($x, $y) => [$x['codice'], $x['lotto']] <=> [$y['codice'], $y['lotto']]);
    return $o;
}
/** Conteggio (gestionale o app). */
function inv_conta(array $i, int $art, float $q, string $lotto, ?float $costo, string $nota, string $chi, string $origine, ?string $uuid): int
{
    if ($i['stato'] !== 'aperto') errore('L\'inventario non è più aperto.');
    if ($uuid) { $st = db()->prepare('SELECT id FROM mag_inventario_righe WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return (int)$x; }
    $a = db()->query("SELECT id, inventario, movimenta FROM articoli WHERE id = $art AND azienda_id = " . (int)$i['azienda_id'])->fetch(); if (!$a) errore('Articolo non trovato.');
    if (!(int)$a['inventario'] || !(int)$a['movimenta']) errore('L\'articolo non è nell\'inventario (anagrafica articoli).');
    if ($q < 0) errore('La quantità non può essere negativa.');
    db()->prepare('INSERT INTO mag_inventario_righe (inventario_id, articolo_id, lotto_codice, quantita, costo_unitario, nota, origine, uuid, contato_il, contato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$i['id'], $art, bar_codice($lotto), $q, $i['tipo'] === 'iniziale' ? $costo : null, mb_substr($nota, 0, 255), $origine, $uuid, mb_substr($chi, 0, 60)]);
    return (int)db()->lastInsertId();
}
/** Conferma: rettifiche RI in aumento (RETT_PIU, dall'esterno) e in diminuzione (RETT_MENO), alla data dell'inventario. */
function inv_conferma(array $u, array $i): array
{
    $az = (int)$i['azienda_id'];
    if ((!function_exists('ind_cfg') || ind_cfg($az)['inv_ignoti'] === 'blocca') && ($n = (int)db()->query('SELECT COUNT(*) FROM mag_inventario_righe WHERE inventario_id = ' . (int)$i['id'] . ' AND articolo_id IS NULL')->fetchColumn()))   // v335; v336: parametro
        errore(($n === 1 ? "C'è un pezzo contato" : "Ci sono $n pezzi contati") . " da riconoscere: l'ufficio tecnico li abbina agli articoli (Articoli › Indizi), oppure togli quei conteggi.");
    md_inizializza($az, $u['username']); $D = inv_confronto($i); $P = []; $M = [];
    if ($i['tipo'] === 'iniziale') foreach ($D as $x) if ($x['contata'] !== null && $x['contata'] > 0 && $x['costo'] === null) errore("Inventario iniziale: manca il costo unitario di {$x['codice']}" . ($x['lotto'] !== '' ? " ({$x['lotto']})" : '') . '.');
    foreach ($D as $x) { if ($x['contata'] === null && $i['tipo'] === 'iniziale') continue; $d = $x['contata'] === null ? -$x['teorica'] : $x['differenza']; if (abs($d) < 0.0005) continue;
        $r = ['articolo_id' => $x['articoloId'], 'um' => $x['um'], 'quantita' => abs($d), 'lotto_codice' => $x['lotto'], 'note' => $x['contata'] === null ? 'non trovato al conteggio' : 'contati ' . rtrim(rtrim(number_format($x['contata'], 3, ',', ''), '0'), ',')];
        if ($d > 0) $P[] = $r + ($i['tipo'] === 'iniziale' ? ['prezzo' => $x['costo']] : []); else $M[] = $r; }
    $luogo = ['orig_tipo' => $i['luogo_tipo'], 'orig_id' => (int)$i['luogo_id']]; $ids = [null, null]; $nota = ($i['tipo'] === 'iniziale' ? 'Inventario iniziale' : 'Inventario') . " n. {$i['id']} del " . date('d/m/Y', strtotime($i['data'])) . ' — ' . inv_luogo($i);
    $mz = $i['luogo_tipo'] === 'mezzo' ? '_MZ' : '';   // furgone: rettifiche sul mezzo
    foreach ([[$P, 'RETT_PIU' . $mz, 0], [$M, 'RETT_MENO' . $mz, 1]] as [$R, $cc, $j]) { if (!$R) continue; $c = md_causale_cod($az, $cc) ?: errore("Manca la causale $cc.");
        $h = ['data' => $i['data'], 'causale_id' => (int)$c['id'], 'stato' => 'bozza', 'note' => $nota] + (str_starts_with($cc, 'RETT_PIU') ? ['dest_tipo' => $i['luogo_tipo'], 'dest_id' => (int)$i['luogo_id']] : $luogo);
        bar_righe_lotti($az, $R, (int)$c['id'], null, true, $u['username']); $ids[$j] = md_crea($az, 'RI', $h, $R, $u['username']); bar_collega_righe($ids[$j]); md_conferma($ids[$j], $u['username']); }
    db()->prepare("UPDATE mag_inventari SET stato = 'confermato', rett_piu_id = ?, rett_meno_id = ?, confermato_il = UTC_TIMESTAMP(), confermato_da = ? WHERE id = ?")->execute([$ids[0], $ids[1], $u['username'], $i['id']]);
    return ['piu' => count($P), 'meno' => count($M), 'ids' => $ids];
}
function inv_json(array $i): array
{
    $R = db()->query('SELECT r.*, a.codice, a.descrizione' . (colonna_esiste('mag_inventario_righe', 'indizio_id') ? ", (SELECT CONCAT(id, '|', IF(testo <> '', testo, letto)) FROM art_indizi WHERE id = r.indizio_id) ind" : ", NULL ind")
        . ' FROM mag_inventario_righe r LEFT JOIN articoli a ON a.id = r.articolo_id WHERE r.inventario_id = ' . (int)$i['id'] . ' ORDER BY r.articolo_id IS NULL DESC, r.id DESC')->fetchAll();   // v335: anche i pezzi da riconoscere
    $md = fn($x) => $x ? (string)db()->query("SELECT CONCAT(t.codice, ' ', h.anno, '/', h.numero) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = " . (int)$x)->fetchColumn() : '';
    return ['id' => (int)$i['id'], 'data' => $i['data'], 'luogoTipo' => $i['luogo_tipo'], 'luogoId' => (int)$i['luogo_id'], 'luogo' => inv_luogo($i), 'tipo' => $i['tipo'], 'stato' => $i['stato'], 'note' => $i['note'],
        'creato' => $i['creato'], 'creatoDa' => $i['creato_da'], 'confermatoIl' => $i['confermato_il'], 'confermatoDa' => $i['confermato_da'],
        'rettPiu' => ['id' => (int)($i['rett_piu_id'] ?? 0), 'numero' => $md($i['rett_piu_id'])], 'rettMeno' => ['id' => (int)($i['rett_meno_id'] ?? 0), 'numero' => $md($i['rett_meno_id'])],
        'confronto' => inv_confronto($i), 'daRiconoscere' => count(array_filter($R, fn($r) => $r['articolo_id'] === null)),
        'conteggi' => array_map(fn($r) => ['id' => (int)$r['id'], 'articolo' => $r['articolo_id'] !== null ? $r['codice'] . ' · ' . $r['descrizione'] : '❓ da riconoscere: ' . (explode('|', (string)$r['ind'], 2)[1] ?? '') . ' (indizio ' . explode('|', (string)$r['ind'])[0] . ')', 'indizioId' => (int)($r['indizio_id'] ?? 0), 'lotto' => $r['lotto_codice'], 'quantita' => (float)$r['quantita'],
            'costo' => $r['costo_unitario'] === null ? null : (float)$r['costo_unitario'], 'nota' => $r['nota'], 'origine' => $r['origine'], 'contatoIl' => $r['contato_il'], 'contatoDa' => $r['contato_da']], $R)];
}
/** Inventari aperti (per l'app). */
function inv_aperti(int $az): array { return reg_attivo() ? array_map(fn($i) => ['id' => (int)$i['id'], 'nome' => ($i['tipo'] === 'iniziale' ? 'Inventario iniziale' : 'Inventario') . ' del ' . date('d/m/Y', strtotime($i['data'])) . ' — ' . inv_luogo($i), 'iniziale' => $i['tipo'] === 'iniziale' ? 1 : 0],
    db()->query("SELECT * FROM mag_inventari WHERE azienda_id = $az AND stato = 'aperto' ORDER BY data, id")->fetchAll()) : []; }
/** Articoli dell'inventario per la ricerca (gestionale e app). */
function inv_cerca(int $az, string $q): array
{
    $q = trim($q); if (mb_strlen($q) < 2) return [];
    $st = db()->prepare('SELECT a.id, a.codice, a.descrizione, a.um, ' . (bar_attivo() ? 'a.tracciato' : '0 tracciato') . " FROM articoli a WHERE a.azienda_id = ? AND a.attivo = 1 AND a.inventario = 1 AND a.movimenta = 1
        AND (a.codice LIKE ? OR a.descrizione LIKE ? OR a.id IN (SELECT articolo_id FROM articoli_fornitori WHERE codice LIKE ?)) ORDER BY a.codice = ? DESC, a.codice LIMIT 30");
    $st->execute([$az, "%$q%", "%$q%", "%$q%", $q]);
    return array_map(fn($a) => ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'tracciato' => (int)$a['tracciato']], $st->fetchAll());
}

function reg_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'reg_anno':
            $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'mag_chiusura')) errore('Non hai accesso.', 403);
            $anno = (int)($_GET['anno'] ?? date('Y')); $art = (int)($_GET['articolo'] ?? 0) ?: null; $R = reg_anno($az, $anno, $art);
            if (!$art && empty($_GET['dettaglio'])) foreach ($R['articoli'] as &$x) unset($x['righe']); unset($x);
            $anni = db()->query("SELECT DISTINCT YEAR(data) FROM str_movimenti WHERE azienda_id = $az ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
            json_out(array_merge($R, ['articoli' => array_values($R['articoli'])]) + ['anni' => array_values(array_unique(array_merge([(int)date('Y')], array_map('intval', $anni)))), 'chiusoFino' => reg_chiuso_fino($az),
                'chiusure' => db()->query("SELECT anno, chiuso_il, chiuso_da, note FROM mag_chiusure WHERE azienda_id = $az ORDER BY anno DESC")->fetchAll(), 'puoChiudere' => puo($u, 'mag_chiusura', 'M') ? 1 : 0]);
        case 'reg_chiudi':
            $u = str_richiedi('mag_chiusura', 'M'); $in = input(); $anno = (int)($in['anno'] ?? 0); if ($anno < 2000 || $anno >= (int)date('Y')) errore('Si chiude solo un anno finito.');
            if ((int)db()->query("SELECT COUNT(*) FROM mag_chiusure WHERE azienda_id = $az AND anno = $anno")->fetchColumn()) errore("Il $anno è già chiuso.");
            $prima = (int)db()->query("SELECT COUNT(*) FROM str_movimenti WHERE azienda_id = $az AND YEAR(data) < $anno")->fetchColumn();
            if ($prima && !(int)db()->query("SELECT COUNT(*) FROM mag_chiusure WHERE azienda_id = $az AND anno = " . ($anno - 1))->fetchColumn()) errore('Chiudi prima l\'anno ' . ($anno - 1) . '.');
            if ((int)db()->query("SELECT COUNT(*) FROM mag_inventari WHERE azienda_id = $az AND stato = 'aperto' AND YEAR(data) = $anno")->fetchColumn()) errore("Ci sono inventari del $anno ancora aperti: confermali o annullali.");
            $R = reg_anno($az, $anno); $neg = array_filter($R['articoli'], fn($x) => $x['qtaFinale'] < -0.0005);
            if ($neg && empty($in['confermaNegativi'])) errore(count($neg) . ' articoli hanno la giacenza finale negativa: correggi con una rettifica prima di chiudere.', 409);
            $pdo = db(); $pdo->beginTransaction(); $ins = $pdo->prepare('INSERT INTO mag_cmp (azienda_id, anno, articolo_id, qta_iniziale, valore_iniziale, qta_acquisti, valore_acquisti, cmp, qta_finale, valore_finale) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($R['articoli'] as $x) $ins->execute([$az, $anno, $x['id'], $x['qtaIniziale'], $x['valoreIniziale'], $x['qtaAcquisti'], $x['valoreAcquisti'], $x['cmp'], $x['qtaFinale'], $x['valoreFinale']]);
            $pdo->prepare('INSERT INTO mag_chiusure (azienda_id, anno, chiuso_il, chiuso_da, note) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?)')->execute([$az, $anno, $u['username'], testo($in['note'] ?? '', 1000, false, 'Note')]);
            $pdo->commit(); registra('reg_chiudi', "magazzino $anno: " . count($R['articoli']) . ' articoli'); json_out(['ok' => true]);
        case 'inv_elenco':
            $u = str_richiedi('str_magazzino');
            json_out(['inventari' => array_map(fn($i) => ['id' => (int)$i['id'], 'data' => $i['data'], 'luogo' => inv_luogo($i), 'tipo' => $i['tipo'], 'stato' => $i['stato'], 'conteggi' => (int)$i['n'], 'creatoDa' => $i['creato_da']],
                db()->query("SELECT i.*, (SELECT COUNT(*) FROM mag_inventario_righe r WHERE r.inventario_id = i.id) n FROM mag_inventari i WHERE i.azienda_id = $az ORDER BY i.data DESC, i.id DESC LIMIT 200")->fetchAll()),
                'magazzini' => db()->query("SELECT id, nome FROM str_magazzini WHERE azienda_id = $az AND attivo = 1 ORDER BY centrale DESC, nome")->fetchAll(),
                'mezzi' => db()->query("SELECT id, CONCAT(COALESCE(NULLIF(targa, ''), codice), ' · ', descrizione) nome FROM mezzi WHERE azienda_id = $az AND attivo = 1 ORDER BY codice")->fetchAll(),
                'modifica' => puo($u, 'str_magazzino', 'M') ? 1 : 0, 'chiusoFino' => reg_chiuso_fino($az)]);
        case 'inv_nuovo':
            $u = str_richiedi('str_magazzino', 'M'); $in = input(); $lt = ($in['luogoTipo'] ?? '') === 'mezzo' ? 'mezzo' : 'magazzino'; $lid = (int)($in['luogoId'] ?? 0); della_azienda($lt === 'mezzo' ? 'mezzi' : 'str_magazzini', $lid, 'Luogo');
            $d = data_iso($in['data'] ?? '', 'data') ?: errore('Indica la data.'); $f = reg_chiuso_fino($az); if ($f !== '' && $d <= $f) errore('La data è in un anno di magazzino chiuso.');
            db()->prepare('INSERT INTO mag_inventari (azienda_id, data, luogo_tipo, luogo_id, tipo, note, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$az, $d, $lt, $lid, ($in['tipo'] ?? '') === 'iniziale' ? 'iniziale' : 'periodico', testo($in['note'] ?? '', 1000, false, 'Note'), $u['username']]);
            $id = (int)db()->lastInsertId(); registra('inv_nuovo', "inventario $id"); json_out(['id' => $id]);
        case 'inv_dati':
            str_richiedi('str_magazzino'); json_out(['inventario' => inv_json(inv_get((int)($_GET['id'] ?? 0)))]);
        case 'inv_cerca':
            str_richiedi('str_magazzino'); json_out(['articoli' => inv_cerca($az, (string)($_GET['q'] ?? ''))]);
        case 'inv_conta':
            $u = str_richiedi('str_magazzino', 'M'); $in = input(); $i = inv_get((int)($in['id'] ?? 0));
            inv_conta($i, (int)($in['articoloId'] ?? 0), (float)(numero_dec_o_null($in['quantita'] ?? null, 'Quantità', 9999999, 3) ?? errore('Indica la quantità.')), (string)($in['lotto'] ?? ''),
                numero_dec_o_null($in['costo'] ?? null, 'Costo unitario', 99999999, 5), (string)($in['nota'] ?? ''), $u['username'], 'gestionale', null);
            json_out(['inventario' => inv_json($i)]);
        case 'inv_conta_togli':
            $u = str_richiedi('str_magazzino', 'M'); $in = input(); $i = inv_get((int)($in['id'] ?? 0)); if ($i['stato'] !== 'aperto') errore('L\'inventario non è più aperto.');
            db()->prepare('DELETE FROM mag_inventario_righe WHERE id = ? AND inventario_id = ?')->execute([(int)($in['rigaId'] ?? 0), $i['id']]); json_out(['inventario' => inv_json($i)]);
        case 'inv_conferma': case 'inv_annulla':
            $u = str_richiedi('str_magazzino', 'M'); $in = input(); $i = inv_get((int)($in['id'] ?? 0)); if ($i['stato'] !== 'aperto') errore('L\'inventario non è più aperto.');
            if ($a === 'inv_annulla') { db()->exec("UPDATE mag_inventari SET stato = 'annullato' WHERE id = {$i['id']}"); json_out(['ok' => true]); }
            $pdo = db(); $pdo->beginTransaction(); $r = inv_conferma($u, $i); $pdo->commit(); registra('inv_conferma', "inventario {$i['id']}: +{$r['piu']} -{$r['meno']}");
            json_out(['ok' => true] + $r + ['inventario' => inv_json(inv_get((int)$i['id']))]);
    }
}
