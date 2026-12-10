<?php
/* ================= barriere: tracciabilità per codice punzonato (v301) =================
 * Le barriere si muovono come gli altri articoli (DDT di fornitore anche con consegna diretta al cantiere, richiesta al magazzino, lista di prelievo,
 * carico del furgone, scarico al cantiere dalla prestazione, resi); in più ogni riga porta il codice punzonato (un pezzo o un lotto di più pezzi).
 * - articoli.tracciato: l'articolo si movimenta per codice punzonato; articoli_barriera: caratteristiche tecniche (elemento, sezione, spessore, lunghezza,
 *   interasse, acciaio, peso).
 * - mag_lotti: un codice punzonato per articolo e arrivo (riga del DDT di fornitore, oppure storico importato con numero e data del DDT);
 *   documento di tracciabilità come allegato «mag_lotto» (o percorso nell'archivio per lo storico). Codice mancante = da completare.
 * - md_righe.lotto_id, str_movimenti.lotto_id, str_prest_righe.lotto_id: il codice segue la merce; giacenza per luogo e codice dai movimenti.
 * - Avviso: il giorno dopo l'arrivo, se il documento di tracciabilità non c'è, notifica a chi ha «Acquisti: richieste di tracciabilità ai fornitori».
 */
defined('PREVISTO') or exit;

function bar_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('articoli', 'tracciato')) $pdo->exec('ALTER TABLE articoli ADD tracciato TINYINT(1) NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS articoli_barriera (articolo_id INT NOT NULL PRIMARY KEY, elemento VARCHAR(40) NOT NULL DEFAULT '', sezione VARCHAR(30) NOT NULL DEFAULT '',
        spessore_mm DECIMAL(6,2) NULL, lunghezza_mm INT NULL, interasse_mm INT NULL, acciaio VARCHAR(20) NOT NULL DEFAULT '', peso_kg DECIMAL(9,3) NULL,
        CONSTRAINT fk_artb_a FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mag_lotti (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, articolo_id INT NULL, codice VARCHAR(60) NULL, fornitore_id INT NULL,
        md_riga_id INT NULL, origine ENUM('ddt','storico') NOT NULL DEFAULT 'ddt', ddt_numero VARCHAR(30) NOT NULL DEFAULT '', ddt_data DATE NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '',
        quantita DECIMAL(12,3) NULL, percorso_doc VARCHAR(500) NOT NULL DEFAULT '', richiesta_doc_il DATETIME NULL, note VARCHAR(500) NOT NULL DEFAULT '',
        creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_ml_cod (azienda_id, codice), KEY k_ml_art (articolo_id), KEY k_ml_riga (md_riga_id), KEY k_ml_forn (fornitore_id),
        CONSTRAINT fk_ml_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ml_art FOREIGN KEY (articolo_id) REFERENCES articoli(id),
        CONSTRAINT fk_ml_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL, CONSTRAINT fk_ml_riga FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE SET NULL) $T");
    foreach (['md_righe', 'str_movimenti', 'str_prest_righe'] as $t) if (!colonna_esiste($t, 'lotto_id'))
        $pdo->exec("ALTER TABLE $t ADD lotto_id INT NULL, ADD KEY k_{$t}_lotto (lotto_id), ADD CONSTRAINT fk_{$t}_lotto FOREIGN KEY (lotto_id) REFERENCES mag_lotti(id) ON DELETE SET NULL");
    $e = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($e && !str_contains($e, "'mag_lotto'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($e, 0, -1) . ",'mag_lotto') NOT NULL");
}
function bar_attivo(): bool { static $x = null; return $x ??= colonna_esiste('md_righe', 'lotto_id'); }

/** Righe di un documento (md_salva): codice punzonato → lotto. Se la merce entra da fuori (causale da «esterno»: DDT del fornitore, anche consegnato
 *  in cantiere) il codice nasce con la riga (anche vuoto = «manca il codice»); altrimenti deve essere un codice già arrivato. Alla conferma le righe tracciate
 *  che non entrano devono avere il codice. */
function bar_righe_lotti(int $az, array &$R, ?int $causale, ?int $fornitore, bool $conferma, string $chi): void
{
    if (!bar_attivo()) return;
    $T = bar_tracciati(array_column($R, 'articolo_id'));
    $entra = $causale && db()->query("SELECT da_tipo FROM md_causali WHERE id = $causale")->fetchColumn() === 'esterno';
    foreach ($R as $i => &$r) {
        $cod = bar_codice($r['lotto_codice'] ?? ''); unset($r['lotto_codice']); $r['lotto_id'] = null;
        $art = (int)($r['articolo_id'] ?? 0); if (!$art || !isset($T[$art])) continue;
        $cosa = 'Riga ' . ($i + 1); $rid = (int)($r['id'] ?? 0);
        if ($entra) {
            $l = $rid ? db()->query("SELECT id FROM mag_lotti WHERE md_riga_id = $rid AND origine = 'ddt' AND articolo_id = $art")->fetchColumn() : false;
            if (!$l && $cod !== '') { $st = db()->prepare("SELECT id FROM mag_lotti WHERE azienda_id = ? AND articolo_id = ? AND codice = ? AND origine = 'ddt' AND md_riga_id IS NULL"); $st->execute([$az, $art, $cod]); $l = $st->fetchColumn(); }
            if ($l) db()->prepare('UPDATE mag_lotti SET codice = ?, fornitore_id = COALESCE(?, fornitore_id) WHERE id = ?')->execute([$cod !== '' ? mb_substr($cod, 0, 60) : null, $fornitore, $l]);
            else { db()->prepare("INSERT INTO mag_lotti (azienda_id, articolo_id, codice, fornitore_id, origine, creato_da) VALUES (?, ?, ?, ?, 'ddt', ?)")->execute([$az, $art, $cod !== '' ? mb_substr($cod, 0, 60) : null, $fornitore, $chi]); $l = db()->lastInsertId(); }
            $r['lotto_id'] = (int)$l; continue;
        }
        if ($cod === '') { if ($conferma) errore("$cosa: indica il codice punzonato (l'articolo si movimenta per codice)."); continue; }
        $st = db()->prepare('SELECT id FROM mag_lotti WHERE azienda_id = ? AND articolo_id = ? AND codice = ? ORDER BY id DESC LIMIT 1'); $st->execute([$az, $art, $cod]);
        $r['lotto_id'] = (int)$st->fetchColumn() ?: errore("$cosa: il codice punzonato «{$cod}» non risulta arrivato per questo articolo.");
    }
    unset($r);
}
/** Codice punzonato pulito: «//», «/», «-» = manca (stringa vuota). */
function bar_codice($c): string { $c = trim(preg_replace('/\s+/', ' ', (string)$c)); return in_array($c, ['//', '/', '-', '--'], true) ? '' : mb_substr($c, 0, 60); }
/** Articoli tracciati (id => 1) fra quelli indicati. */
function bar_tracciati(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids || !bar_attivo()) return [];
    return array_fill_keys(array_map('intval', db()->query('SELECT id FROM articoli WHERE tracciato = 1 AND id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN)), 1);
}
/** Dopo il salvataggio di un documento: i lotti nuovi si collegano alla riga d'arrivo (DDT, carico). */
function bar_collega_righe(int $testa): void
{
    if (!bar_attivo()) return;
    db()->exec("UPDATE mag_lotti l JOIN md_righe r ON r.lotto_id = l.id SET l.md_riga_id = r.id, l.quantita = r.quantita WHERE r.testa_id = $testa AND l.origine = 'ddt' AND (l.md_riga_id IS NULL OR l.md_riga_id = r.id)");
    // lotti nati da righe poi tolte (bozza modificata): spariscono se nessuno li usa
    db()->exec("DELETE l FROM mag_lotti l WHERE l.origine = 'ddt' AND l.md_riga_id IS NULL AND NOT EXISTS (SELECT 1 FROM md_righe r WHERE r.lotto_id = l.id)
        AND NOT EXISTS (SELECT 1 FROM str_movimenti m WHERE m.lotto_id = l.id) AND NOT EXISTS (SELECT 1 FROM str_prest_righe p WHERE p.lotto_id = l.id) AND NOT EXISTS (SELECT 1 FROM allegati a WHERE a.tipo = 'mag_lotto' AND a.ref_id = l.id)");
}
/** Giacenza per codice punzonato in un luogo: [lotto_id => quantità]. */
function bar_giacenze_luogo(int $az, string $tipo, int $id, int $articolo): array
{
    $st = db()->prepare("SELECT lotto_id, SUM(CASE WHEN a_tipo = ? AND a_id = ? THEN quantita ELSE 0 END) - SUM(CASE WHEN da_tipo = ? AND da_id = ? THEN quantita ELSE 0 END) q
        FROM str_movimenti WHERE azienda_id = ? AND articolo_id = ? AND lotto_id IS NOT NULL AND ((a_tipo = ? AND a_id = ?) OR (da_tipo = ? AND da_id = ?)) GROUP BY lotto_id HAVING q > 0.0005");
    $st->execute([$tipo, $id, $tipo, $id, $az, $articolo, $tipo, $id, $tipo, $id]); $o = []; foreach ($st as $r) $o[(int)$r['lotto_id']] = round((float)$r['q'], 3); return $o;
}
/** Stato della tracciabilità di un lotto: ok, manca_documento, manca_codice. */
function bar_stato(array $l): string
{
    if (($l['codice'] ?? '') === '' || $l['codice'] === null) return 'manca_codice';
    return (int)($l['n_doc'] ?? 0) || ($l['percorso_doc'] ?? '') !== '' ? 'ok' : 'manca_documento';
}
const BAR_STATI = ['ok' => 'tracciabilità presente', 'manca_documento' => 'manca il documento di tracciabilità', 'manca_codice' => 'manca il codice punzonato'];

/** Avvisi giornalieri: lotti arrivati da almeno un giorno senza documento → notifica a chi chiede la tracciabilità ai fornitori (una volta per lotto). */
function bar_avvisi(): array
{
    if (!bar_attivo() || impostazione('bar_avvisi_giorno', '') === gmdate('Y-m-d')) return ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('bar_avvisi_giorno', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d')]);
    $n = 0;
    foreach (db()->query("SELECT l.azienda_id, h.fornitore_id, f.ragione_sociale fn, CONCAT(t.codice, ' ', h.anno, '/', h.numero) dn, h.riferimento, GROUP_CONCAT(l.id) ids, COUNT(*) c
        FROM mag_lotti l JOIN md_righe r ON r.id = l.md_riga_id JOIN md_teste h ON h.id = r.testa_id JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN fornitori f ON f.id = h.fornitore_id
        WHERE l.origine = 'ddt' AND l.richiesta_doc_il IS NULL AND l.percorso_doc = '' AND h.stato <> 'annullato' AND h.data <= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
          AND NOT EXISTS (SELECT 1 FROM allegati a WHERE a.tipo = 'mag_lotto' AND a.ref_id = l.id) GROUP BY l.azienda_id, h.id")->fetchAll() as $g) {
        $az = (int)$g['azienda_id']; $div = divisione_di($az, 'strade'); if (!$div) continue;
        $R = array_keys(array_filter(permessi_div((int)$div), fn($f) => ($f['acq_tracciabilita'] ?? 'N') === 'M'));
        $U = $R ? db()->query('SELECT DISTINCT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ' . (int)$div . ' AND a.ruolo IN (' . implode(',', array_map(fn($x) => db()->quote($x), $R)) . ')')->fetchAll(PDO::FETCH_COLUMN) : [];
        $ins = db()->prepare("INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, '#strlotti', ?)");
        foreach ($U as $u) $ins->execute([$u, $az, $div, mb_substr("Tracciabilità mancante: {$g['dn']}" . ($g['riferimento'] ? " (rif. {$g['riferimento']})" : '') . " di " . ($g['fn'] ?: 'fornitore') . ": {$g['c']} codici punzonati senza documento. Chiedila al fornitore e caricala in Magazzino › Codici punzonati.", 0, 500)]);
        db()->exec('UPDATE mag_lotti SET richiesta_doc_il = UTC_TIMESTAMP() WHERE id IN (' . implode(',', array_map('intval', explode(',', $g['ids']))) . ')'); $n++;
    }
    return ['avvisi' => $n];
}

/** Codici interni del foglio «CODICI INCIDENTE» non ancora in anagrafica (10/12/2026): da creare come articoli quando Filippo lo decide. Spariscono dal «Da fare» quando esistono. */
const BAR_CODICI_DA_CREARE = ['10.01.06556', '10.21.01109', '10.21.01110', '10.21.01111', '10.32.00110', '10.45.00027', '20.40.07289', '2N.4000SP3.S275', '3N.4000SP3.S275', 'CI.120*65SP4.4000',
    'CS.120-80-5.BROH3BL6', 'D.2N.SINGOLA.DX.4F', 'D.TUBOS.DIST', 'D.TUBOS.L250', 'P.BROH2-17', 'P.BROHBL6.DX', 'TP.60X32X5.BROH42F-9', 'TP.70X5.SAGOM'];
/** «📝 Da fare» della pagina dei codici punzonati, con i numeri di oggi. */
function bar_note(int $az): array
{
    $n = fn(string $q) => (int)db()->query($q)->fetchColumn();
    $es = db()->query("SELECT codice FROM articoli WHERE azienda_id = $az AND codice IN (" . implode(',', array_map(fn($c) => db()->quote($c), BAR_CODICI_DA_CREARE)) . ')')->fetchAll(PDO::FETCH_COLUMN);
    $doc = "NOT EXISTS (SELECT 1 FROM allegati a WHERE a.tipo = 'mag_lotto' AND a.ref_id = l.id) AND l.percorso_doc = ''";
    return ['tracciati' => $n("SELECT COUNT(*) FROM articoli WHERE azienda_id = $az AND tracciato = 1"),
        'codiciDaCreare' => array_values(array_diff(BAR_CODICI_DA_CREARE, $es)),
        'storico' => $n("SELECT COUNT(*) FROM mag_lotti WHERE azienda_id = $az AND origine = 'storico'"),
        'senzaDocumento' => $n("SELECT COUNT(*) FROM mag_lotti l WHERE l.azienda_id = $az AND l.origine = 'ddt' AND $doc"),
        'chiesti' => $n("SELECT COUNT(*) FROM mag_lotti l WHERE l.azienda_id = $az AND l.origine = 'ddt' AND l.richiesta_doc_il IS NOT NULL AND $doc"),
        'senzaCodice' => $n("SELECT COUNT(*) FROM mag_lotti WHERE azienda_id = $az AND codice IS NULL")];
}

function bar_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'bar_lotti':   // Magazzino › Codici punzonati: elenco con filtri, giacenza per luogo, stato della tracciabilità
            $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'str_documenti')) errore('Non hai accesso.', 403);
            $q = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['stato'] ?? ''); $art = (int)($_GET['articolo'] ?? 0);
            $W = ['l.azienda_id = ?']; $P = [$az];
            if ($q !== '') { $W[] = '(l.codice LIKE ? OR a.codice LIKE ? OR a.descrizione LIKE ? OR l.descrizione LIKE ? OR f.ragione_sociale LIKE ? OR l.ddt_numero = ?)'; array_push($P, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%", $q); }
            if ($art) { $W[] = 'l.articolo_id = ?'; $P[] = $art; }
            $sql = "SELECT l.*, a.codice ac, a.descrizione ad, f.ragione_sociale fn, COALESCE(h.riferimento, l.ddt_numero) ddt, COALESCE(h.data_rif, h.data, l.ddt_data) ddt_data, h.id testa_id, CONCAT(t.codice, ' ', h.anno, '/', h.numero) doc,
                (SELECT COUNT(*) FROM allegati x WHERE x.tipo = 'mag_lotto' AND x.ref_id = l.id) n_doc
                FROM mag_lotti l LEFT JOIN articoli a ON a.id = l.articolo_id LEFT JOIN fornitori f ON f.id = l.fornitore_id LEFT JOIN md_righe r ON r.id = l.md_riga_id
                LEFT JOIN md_teste h ON h.id = r.testa_id LEFT JOIN md_tipi t ON t.id = h.tipo_id WHERE " . implode(' AND ', $W) . ' ORDER BY COALESCE(h.data, l.ddt_data) DESC, l.id DESC LIMIT 1500';
            $s = db()->prepare($sql); $s->execute($P); $L = [];
            foreach ($s as $l) { $x = ['id' => (int)$l['id'], 'codice' => (string)$l['codice'], 'articoloId' => (int)$l['articolo_id'], 'articolo' => $l['ac'] ? $l['ac'] . ' · ' . $l['ad'] : '', 'descrizione' => $l['descrizione'],
                'fornitore' => (string)$l['fn'], 'ddt' => (string)$l['ddt'], 'ddtData' => $l['ddt_data'], 'doc' => (string)$l['doc'], 'testaId' => (int)$l['testa_id'], 'quantita' => $l['quantita'] === null ? null : (float)$l['quantita'],
                'origine' => $l['origine'], 'percorsoDoc' => $l['percorso_doc'], 'nDoc' => (int)$l['n_doc'], 'richiestaIl' => $l['richiesta_doc_il'], 'stato' => bar_stato($l)];
                if ($st === '' || $st === $x['stato'] || ($st === 'da_fare' && $x['stato'] !== 'ok')) $L[] = $x; }
            // dove si trova: giacenze per luogo dai movimenti
            if ($L) { $ids = implode(',', array_column($L, 'id')); $G = [];
                foreach (db()->query("SELECT lotto_id, tipo, id, SUM(q) q FROM (SELECT lotto_id, a_tipo tipo, a_id id, quantita q FROM str_movimenti WHERE lotto_id IN ($ids) UNION ALL SELECT lotto_id, da_tipo, da_id, -quantita FROM str_movimenti WHERE lotto_id IN ($ids)) x
                    WHERE tipo <> 'esterno' GROUP BY lotto_id, tipo, id HAVING ABS(SUM(q)) > 0.0005") as $g) $G[(int)$g['lotto_id']][] = ['tipo' => $g['tipo'], 'id' => (int)$g['id'], 'q' => round((float)$g['q'], 3)];
                $nomi = function ($t, $i) { static $c = []; $k = "$t|$i"; if (isset($c[$k])) return $c[$k];
                    $sql = ['magazzino' => "SELECT nome FROM str_magazzini WHERE id = $i", 'mezzo' => "SELECT COALESCE(NULLIF(targa, ''), codice) FROM mezzi WHERE id = $i", 'cantiere' => "SELECT codice FROM cantieri WHERE id = $i"][$t] ?? null;
                    return $c[$k] = $sql ? (string)(db()->query($sql)->fetchColumn() ?: "$t $i") : "$t $i"; };
                foreach ($L as &$x) $x['dove'] = array_map(fn($g) => ['luogo' => ['magazzino' => 'Magazzino', 'mezzo' => 'Mezzo', 'cantiere' => 'Cantiere'][$g['tipo']] ?? $g['tipo'], 'nome' => $nomi($g['tipo'], $g['id']), 'q' => $g['q']], $G[$x['id']] ?? []); unset($x); }
            $T = ['totale' => (int)db()->query("SELECT COUNT(*) FROM mag_lotti WHERE azienda_id = $az")->fetchColumn()];
            json_out(['lotti' => $L, 'stati' => BAR_STATI, 'totali' => $T, 'modifica' => puo($u, 'str_magazzino', 'M') || puo($u, 'str_documenti', 'M') ? 1 : 0]);
        case 'bar_note':
            $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'str_documenti')) errore('Non hai accesso.', 403); json_out(bar_note($az));
        case 'bar_lotto':   // scheda: movimenti del codice
            $u = str_richiedi(); if (!puo($u, 'str_magazzino') && !puo($u, 'str_documenti')) errore('Non hai accesso.', 403); $id = (int)($_GET['id'] ?? 0); della_azienda('mag_lotti', $id, 'Codice punzonato');
            $M = db()->query("SELECT m.data, m.quantita, m.da_tipo, m.a_tipo, m.doc_tipo, m.doc_id, CONCAT(t.codice, ' ', h.anno, '/', h.numero) doc, k.codice kc, p.anno pa, p.numero pn, p.id pid
                FROM str_movimenti m LEFT JOIN md_teste h ON m.doc_tipo = 'md' AND h.id = m.doc_id LEFT JOIN md_tipi t ON t.id = h.tipo_id LEFT JOIN cantieri k ON k.id = h.cantiere_id
                LEFT JOIN v_str_prestazioni p ON p.id = h.prestazione_id WHERE m.lotto_id = $id ORDER BY m.data, m.id")->fetchAll();
            json_out(['movimenti' => array_map(fn($m) => ['data' => $m['data'], 'quantita' => (float)$m['quantita'], 'da' => MD_LUOGHI[$m['da_tipo']] ?? $m['da_tipo'], 'a' => MD_LUOGHI[$m['a_tipo']] ?? $m['a_tipo'], 'doc' => (string)$m['doc'], 'docId' => (int)$m['doc_id'],
                'cantiere' => (string)$m['kc'], 'prestazione' => $m['pid'] ? sprintf('P%d/%04d', $m['pa'], $m['pn']) : '', 'prestazioneId' => (int)$m['pid']], $M)]);
        case 'bar_lotto_salva':   // completare il codice punzonato o le note (il resto viene dai documenti)
            $u = str_richiedi(); if (!puo($u, 'str_magazzino', 'M') && !puo($u, 'str_documenti', 'M')) errore('Non hai i permessi.', 403); $in = input(); $id = (int)($in['id'] ?? 0); della_azienda('mag_lotti', $id, 'Codice punzonato');
            $c = trim(testo($in['codice'] ?? '', 60, false, 'Codice punzonato')); db()->prepare('UPDATE mag_lotti SET codice = ?, note = ? WHERE id = ?')->execute([$c !== '' ? $c : null, testo($in['note'] ?? '', 500, false, 'Note'), $id]);
            registra('bar_lotto_salva', "lotto $id: $c"); json_out(['ok' => true]);
        case 'bar_lotti_scelta':   // codici punzonati disponibili di un articolo in un luogo (per le righe dei documenti e della prestazione)
            $u = str_richiedi(); $art = (int)($_GET['articolo'] ?? 0); della_azienda('articoli', $art, 'Articolo');
            $tipo = (string)($_GET['tipo'] ?? ''); $lid = (int)($_GET['luogo'] ?? 0); $G = in_array($tipo, ['magazzino', 'mezzo', 'cantiere'], true) && $lid ? bar_giacenze_luogo($az, $tipo, $lid, $art) : [];
            $L = db()->query("SELECT id, codice FROM mag_lotti WHERE azienda_id = $az AND articolo_id = $art AND codice IS NOT NULL ORDER BY id DESC LIMIT 300")->fetchAll();
            json_out(['lotti' => array_map(fn($l) => ['id' => (int)$l['id'], 'codice' => $l['codice'], 'qui' => $G[(int)$l['id']] ?? null], $L)]);
    }
}
