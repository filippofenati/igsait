<?php
/**
 * v335 (schema 204): indizi per riconoscere gli articoli — descrizioni, foto del pezzo e dell'etichetta, codici letti — raccolti dove qualcuno descrive
 * o fotografa un oggetto (ricerca nelle richieste d'acquisto, «📷 Segnala un articolo» nell'app, pezzi sconosciuti dell'inventario) e validati dall'ufficio tecnico.
 * - Non è un archivio parallelo: alla validazione il testo va nelle parole imparate (art_sinonimi), il codice in articoli_codici / articoli_fornitori (cod_impara);
 *   le foto restano negli allegati dell'indizio (tipo «art_indizio») e quelle validate sono le foto di riferimento dell'articolo.
 * - Stati: «ricerca» (foto o testo di una ricerca senza scelta, non in coda), «da_abbinare» (manca l'articolo), «da_validare» (articolo scelto: vale già
 *   per la ricerca, l'ufficio tecnico conferma o scarta), «validato», «scartato» (se era stato imparato, il testo smette di valere).
 * - Inventario: il pezzo che non si sa cos'è si conta lo stesso (riga senza articolo, legata all'indizio); l'inventario si conferma solo dopo l'abbinamento.
 */
if (!defined('PREVISTO')) exit;

const IND_STATI = ['ricerca' => 'Ricerca (non scelta)', 'da_abbinare' => 'Da abbinare', 'da_validare' => 'Da validare', 'validato' => 'Validato', 'scartato' => 'Scartato'];
const IND_FONTI = ['ricerca' => 'Ricerca dell\'articolo', 'app' => 'Segnalato dall\'app', 'inventario' => 'Inventario', 'prestazione' => 'Materiale di una prestazione', 'ddt' => 'DDT ricevuto', 'articolo' => 'Creazione dell\'articolo'];
const IND_RUOLI_FOTO = ['pezzo' => 'Foto del pezzo', 'etichetta' => 'Foto dell\'etichetta'];

function ind_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_indizi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, articolo_id INT NULL,
        stato ENUM('ricerca', 'da_abbinare', 'da_validare', 'validato', 'scartato') NOT NULL, fonte ENUM('ricerca', 'app', 'inventario') NOT NULL,
        testo VARCHAR(300) NOT NULL DEFAULT '', letto VARCHAR(500) NOT NULL DEFAULT '', codice VARCHAR(80) NOT NULL DEFAULT '', codice_formato VARCHAR(20) NOT NULL DEFAULT '', fornitore_id INT NULL,
        imparato VARCHAR(200) NOT NULL DEFAULT '', chiamata_id INT NULL, nota VARCHAR(255) NOT NULL DEFAULT '', uuid CHAR(36) NULL,
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', deciso_il DATETIME NULL, deciso_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_ind_st (azienda_id, stato, creato), KEY k_ind_art (articolo_id, stato), UNIQUE KEY u_ind_uuid (uuid),
        CONSTRAINT fk_ind_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ind_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE RESTRICT,
        CONSTRAINT fk_ind_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL,
        CONSTRAINT ck_ind_art CHECK ((stato IN ('da_validare', 'validato') AND articolo_id IS NOT NULL) OR stato IN ('ricerca', 'da_abbinare', 'scartato'))) $T");
    $t = (string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'allegati' AND column_name = 'tipo'")->fetchColumn();
    if ($t && str_starts_with($t, 'enum') && !str_contains($t, "'art_indizio'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($t, 0, -1) . ",'art_indizio') NOT NULL");
    if (function_exists('col_194') && tabella_esiste('col_voci')) col_194($pdo);   // voci del collaudo per le funzioni nuove
    // inventario: pezzo contato senza sapere l'articolo (riga legata all'indizio finché non si abbina)
    if (!colonna_esiste('mag_inventario_righe', 'indizio_id')) $pdo->exec('ALTER TABLE mag_inventario_righe MODIFY articolo_id INT NULL, ADD indizio_id INT NULL, ADD KEY k_invr_ind (indizio_id),
        ADD CONSTRAINT fk_invr_ind FOREIGN KEY (indizio_id) REFERENCES art_indizi(id) ON DELETE RESTRICT, ADD CONSTRAINT ck_invr_art CHECK (articolo_id IS NOT NULL OR indizio_id IS NOT NULL)');
}

/** Salva una foto caricata come allegato dell'indizio ($f: elemento di $_FILES; $ruolo pezzo|etichetta). */
function ind_foto_salva(int $az, int $iid, array $f, string $ruolo, string $chi): int
{
    if (($f['error'] ?? 4) !== UPLOAD_ERR_OK || $f['size'] > 15 * 1024 * 1024) errore('Foto non ricevuta o troppo grande.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: ''; if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) errore('Il file non è una foto (JPG, PNG o WEBP).');
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; @mkdir(cartella_allegati() . '/' . gmdate('Y'), 0775, true);
    if (!(is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], allegato_file($file)) : copy($f['tmp_name'], allegato_file($file)))) errore('Foto non salvata.', 500);
    $ruolo = isset(IND_RUOLI_FOTO[$ruolo]) ? $ruolo : 'pezzo';
    db()->prepare('INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, descrizione, azienda_id, divisione_id) VALUES (\'art_indizio\', ?, ?, ?, ?, ?, ?, 0, ?, ?, NULL)')
        ->execute([$iid, IND_RUOLI_FOTO[$ruolo] . ($mime === 'image/png' ? '.png' : '.jpg'), $file, $mime, (int)$f['size'], mb_substr($chi, 0, 60), $ruolo, $az]);
    return (int)db()->lastInsertId();
}
/** Foto da $_FILES[$campo] (singola o array) come elenco di file. */
function ind_files(string $campo): array
{
    $F = $_FILES[$campo] ?? null; if (!$F) return []; if (!is_array($F['name'])) return [$F]; $o = [];
    foreach ($F['name'] as $i => $_) $o[] = ['name' => $F['name'][$i], 'tmp_name' => $F['tmp_name'][$i], 'error' => $F['error'][$i], 'size' => $F['size'][$i]];
    return array_slice($o, 0, 6);
}
/** Nuovo indizio con le sue foto. $c: articoloId, testo, letto, codice, formato, fornitoreId, fonte, chiamataId, uuid, nota. */
function ind_crea(int $az, array $c, array $foto, string $chi): int
{
    $art = (int)($c['articoloId'] ?? 0) ?: null;
    if ($art && !db()->query("SELECT 1 FROM articoli WHERE id = $art AND azienda_id = $az")->fetchColumn()) $art = null;
    $forn = (int)($c['fornitoreId'] ?? 0) ?: null; if ($forn && !db()->query("SELECT 1 FROM fornitori WHERE id = $forn AND azienda_id = $az")->fetchColumn()) $forn = null;
    $fonte = isset(IND_FONTI[$c['fonte'] ?? '']) ? $c['fonte'] : 'app';
    $stato = $c['stato'] ?? ($art ? 'da_validare' : 'da_abbinare');
    $testo = mb_substr(trim((string)($c['testo'] ?? '')), 0, 300); $cod = mb_substr(trim((string)($c['codice'] ?? '')), 0, 80);
    if ($testo === '' && $cod === '' && !$foto && trim((string)($c['letto'] ?? '')) === '') errore('Fai almeno una foto o scrivi due parole sull\'articolo.');
    db()->prepare('INSERT INTO art_indizi (azienda_id, articolo_id, stato, fonte, testo, letto, codice, codice_formato, fornitore_id, chiamata_id, nota, uuid, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $art, $stato, $fonte, $testo, mb_substr(trim((string)($c['letto'] ?? '')), 0, 500), $cod, mb_substr((string)($c['formato'] ?? ''), 0, 20), $forn,
            (int)($c['chiamataId'] ?? 0) ?: null, mb_substr(trim((string)($c['nota'] ?? '')), 0, 255), ($c['uuid'] ?? '') ?: null, mb_substr($chi, 0, 60)]);
    $id = (int)db()->lastInsertId();
    foreach ($foto as [$f, $ruolo]) ind_foto_salva($az, $id, $f, $ruolo, $chi);
    return $id;
}
function ind_get(int $az, int $id): array { $x = db()->query("SELECT * FROM art_indizi WHERE id = $id AND azienda_id = $az")->fetch(); if (!$x) errore('Indizio non trovato.', 404); return $x; }

/** Scelta fatta da chi cerca (ricerca dell'articolo): l'indizio della ricerca (foto) o uno nuovo con il testo diventa «da validare»; le parole sono già imparate da art_scelta. */
function ind_da_scelta(int $az, int $iid, string $testo, int $art, string $imparato, int $chiamata, string $chi): void
{
    if (!tabella_esiste('art_indizi') || !ind_fonte_attiva($az, 'ricerca')) return;
    if ($iid) { $x = db()->query("SELECT * FROM art_indizi WHERE id = $iid AND azienda_id = $az AND stato = 'ricerca'")->fetch(); if (!$x) $iid = 0; }
    if (!$art) { if ($iid && $testo !== '') db()->prepare('UPDATE art_indizi SET testo = ? WHERE id = ?')->execute([mb_substr($testo, 0, 300), $iid]); return; }   // nessuno scelto: la ricerca resta fuori dalla coda
    if ($iid) db()->prepare("UPDATE art_indizi SET articolo_id = ?, stato = 'da_validare', testo = IF(? <> '', ?, testo), imparato = ?, chiamata_id = COALESCE(chiamata_id, ?) WHERE id = ?")
        ->execute([$art, $testo, mb_substr($testo, 0, 300), $imparato, $chiamata ?: null, $iid]);
    elseif ($testo !== '') { $nid = ind_crea($az, ['articoloId' => $art, 'testo' => $testo, 'fonte' => 'ricerca', 'chiamataId' => $chiamata, 'stato' => 'da_validare'], [], $chi);
        db()->prepare('UPDATE art_indizi SET imparato = ? WHERE id = ?')->execute([$imparato, $nid]); }
}

/** Toglie quanto imparato dalla scelta (le parole contano una volta in meno). */
function ind_disimpara(int $az, array $x): void
{
    if ($x['imparato'] === '' || !$x['articolo_id']) return;
    db()->prepare('UPDATE art_sinonimi SET volte = volte - 1 WHERE azienda_id = ? AND testo = ? AND articolo_id = ?')->execute([$az, $x['imparato'], $x['articolo_id']]);
    db()->prepare('DELETE FROM art_sinonimi WHERE azienda_id = ? AND testo = ? AND articolo_id = ? AND volte <= 0')->execute([$az, $x['imparato'], $x['articolo_id']]);
}
/**
 * Ufficio tecnico: conferma l'indizio sull'articolo (anche diverso da quello proposto). Il testo diventa parola imparata, il codice codice dell'articolo
 * (del fornitore se indicato), le foto foto di riferimento; i conteggi d'inventario legati prendono l'articolo.
 */
function ind_valida(array $u, int $az, int $id, int $art, ?int $forn): array
{
    $x = ind_get($az, $id); if (!in_array($x['stato'], ['da_abbinare', 'da_validare', 'ricerca'], true)) errore('L\'indizio è già stato deciso.');
    $a = db()->query("SELECT id, codice, descrizione, inventario, movimenta FROM articoli WHERE id = $art AND azienda_id = $az")->fetch(); if (!$a) errore('Scegli l\'articolo.');
    $chi = $u['username'];
    foreach (db()->query("SELECT r.id, i.stato FROM mag_inventario_righe r JOIN mag_inventari i ON i.id = r.inventario_id WHERE r.indizio_id = $id AND r.articolo_id IS NULL")->fetchAll() as $r) {
        if ($r['stato'] !== 'aperto') errore('L\'inventario di questo pezzo non è più aperto.');
        if (!(int)$a['inventario'] || !(int)$a['movimenta']) errore("{$a['codice']} non è nell'inventario (anagrafica articoli): scegli un articolo che va in inventario o correggi l'anagrafica."); }
    if ($x['imparato'] !== '' && (int)$x['articolo_id'] !== $art) ind_disimpara($az, $x);   // l'utente aveva scelto un altro articolo
    $testo = $x['testo'] !== '' ? $x['testo'] : $x['letto']; $imp = $x['imparato'];
    if ($testo !== '' && ($imp === '' || (int)$x['articolo_id'] !== $art)) { $n = mb_substr(art_norm($testo), 0, 200);
        if (mb_strlen($n) >= 3) { db()->prepare('INSERT INTO art_sinonimi (azienda_id, testo, articolo_id, volte, ultimo, ultimo_da) VALUES (?, ?, ?, 1, UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE volte = volte + 1, ultimo = VALUES(ultimo), ultimo_da = VALUES(ultimo_da)')
            ->execute([$az, $n, $art, mb_substr($chi, 0, 60)]); $imp = $n; } }
    $forn = $forn ?: ($x['fornitore_id'] ? (int)$x['fornitore_id'] : null);
    if ($x['codice'] !== '' && (empty($x['codice_imparato']) || (int)$x['articolo_id'] !== $art)) { if (!empty($x['codice_imparato'])) ind_codice_togli($az, $x);
        if ($x['fonte'] === 'ddt' && $forn) db()->prepare("INSERT IGNORE INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, '', 0, 'dal DDT ricevuto')")->execute([$art, $forn, mb_substr($x['codice'], 0, 60)]);
        else cod_impara($az, $art, $x['codice'], $x['codice_formato'], $forn, $chi); }
    db()->prepare("UPDATE art_indizi SET articolo_id = ?, stato = 'validato', imparato = ?, fornitore_id = ?, deciso_il = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?")->execute([$art, $imp, $forn, mb_substr($chi, 0, 60), $id]);
    $n = db()->prepare('UPDATE mag_inventario_righe SET articolo_id = ? WHERE indizio_id = ? AND articolo_id IS NULL'); $n->execute([$art, $id]);
    registra('ind_valida', "indizio $id → {$a['codice']}");
    return ['ok' => true, 'inventario' => $n->rowCount()];
}
function ind_scarta(array $u, int $az, int $id, string $nota): void
{
    $x = ind_get($az, $id); if ($x['stato'] === 'scartato') return; if ($x['stato'] === 'validato') errore('L\'indizio è già validato.');
    if (db()->query("SELECT 1 FROM mag_inventario_righe WHERE indizio_id = $id AND articolo_id IS NULL")->fetchColumn())
        errore('È un pezzo contato in inventario: abbinalo a un articolo, oppure chi gestisce l\'inventario toglie il conteggio.');
    ind_disimpara($az, $x); ind_codice_togli($az, $x);
    db()->prepare("UPDATE art_indizi SET stato = 'scartato', nota = ?, deciso_il = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?")->execute([mb_substr($nota, 0, 255), mb_substr($u['username'], 0, 60), $id]);
    registra('ind_scarta', "indizio $id");
}

/** Foto di riferimento (validate) per articolo: [articolo => [allegato, …]] (le più recenti prima, al massimo $n). */
function ind_foto_rif(int $az, array $art, int $n = 3): array
{
    $art = array_values(array_filter(array_map('intval', $art))); if (!$art || !tabella_esiste('art_indizi')) return [];
    $o = []; foreach (db()->query("SELECT i.articolo_id a, al.id, al.descrizione r FROM art_indizi i JOIN allegati al ON al.tipo = 'art_indizio' AND al.ref_id = i.id
        WHERE i.azienda_id = $az AND i.stato = 'validato' AND i.articolo_id IN (" . implode(',', $art) . ') ORDER BY al.descrizione = \'pezzo\' DESC, i.deciso_il DESC, al.id DESC') as $x)
        if (count($o[(int)$x['a']] ?? []) < $n) $o[(int)$x['a']][] = (int)$x['id'];
    return $o;
}
/** Aggiunge «foto» (prima foto di riferimento) agli articoli di un elenco. */
function ind_con_foto(int $az, array $L): array
{
    $F = ind_foto_rif($az, array_column($L, 'id'), 1);
    foreach ($L as &$a) $a['foto'] = $F[(int)$a['id']][0] ?? 0; unset($a);
    return $L;
}

/** Coda dell'ufficio tecnico e storico. */
function ind_elenco(int $az, string $stato, string $q, int $lim = 200): array
{
    $W = ["i.azienda_id = $az"]; $P = [];
    if ($stato === 'coda') $W[] = "i.stato IN ('da_abbinare', 'da_validare')"; elseif (isset(IND_STATI[$stato])) { $W[] = 'i.stato = ?'; $P[] = $stato; }
    if (($q = trim($q)) !== '') { $W[] = '(i.testo LIKE ? OR i.letto LIKE ? OR i.codice LIKE ? OR a.codice LIKE ? OR a.descrizione LIKE ? OR i.creato_da LIKE ?)'; array_push($P, ...array_fill(0, 6, "%$q%")); }
    $st = db()->prepare("SELECT i.*, a.codice ac, a.descrizione ad, a.um, f.ragione_sociale forn,
        (SELECT CONCAT(m.id, '|', DATE_FORMAT(m.data, '%d/%m/%Y'), '|', r.quantita, '|', COALESCE(g.nome, z.targa, '')) FROM mag_inventario_righe r JOIN mag_inventari m ON m.id = r.inventario_id
            LEFT JOIN str_magazzini g ON m.luogo_tipo = 'magazzino' AND g.id = m.luogo_id LEFT JOIN mezzi z ON m.luogo_tipo = 'mezzo' AND z.id = m.luogo_id WHERE r.indizio_id = i.id LIMIT 1) inv
        FROM art_indizi i LEFT JOIN articoli a ON a.id = i.articolo_id LEFT JOIN fornitori f ON f.id = i.fornitore_id WHERE " . implode(' AND ', $W) . " ORDER BY i.stato = 'da_abbinare' DESC, i.creato DESC LIMIT $lim");
    $st->execute($P); $L = $st->fetchAll(); if (!$L) return [];
    $FT = []; foreach (db()->query("SELECT id, ref_id, descrizione FROM allegati WHERE tipo = 'art_indizio' AND ref_id IN (" . implode(',', array_column($L, 'id')) . ') ORDER BY id') as $f) $FT[(int)$f['ref_id']][] = ['id' => (int)$f['id'], 'ruolo' => $f['descrizione']];
    $RIF = ind_foto_rif($az, array_column($L, 'articolo_id'), 3);
    return array_map(function ($x) use ($FT, $RIF) { $inv = $x['inv'] ? explode('|', $x['inv'], 4) : null;
        return ['id' => (int)$x['id'], 'stato' => $x['stato'], 'fonte' => $x['fonte'], 'testo' => $x['testo'], 'letto' => $x['letto'], 'codice' => $x['codice'], 'fornitore' => $x['forn'] ?? '', 'fornitoreId' => (int)$x['fornitore_id'],
            'articoloId' => (int)$x['articolo_id'], 'articolo' => $x['articolo_id'] ? $x['ac'] . ' · ' . $x['ad'] : '', 'um' => $x['um'] ?? '', 'nota' => $x['nota'], 'creato' => $x['creato'], 'creatoDa' => $x['creato_da'],
            'decisoIl' => $x['deciso_il'], 'decisoDa' => $x['deciso_da'], 'foto' => $FT[(int)$x['id']] ?? [], 'rif' => $RIF[(int)$x['articolo_id']] ?? [],
            'inventario' => $inv ? ['id' => (int)$inv[0], 'data' => $inv[1], 'quantita' => (float)$inv[2], 'luogo' => $inv[3]] : null]; }, $L);
}
function ind_conteggi(int $az): array
{
    if (!tabella_esiste('art_indizi')) return ['da_abbinare' => 0, 'da_validare' => 0];
    return array_map('intval', db()->query("SELECT stato, COUNT(*) FROM art_indizi WHERE azienda_id = $az AND stato IN ('da_abbinare', 'da_validare') GROUP BY stato")->fetchAll(PDO::FETCH_KEY_PAIR)) + ['da_abbinare' => 0, 'da_validare' => 0];
}
/** Foto dell'indizio (o di riferimento) come [mime, base64] per l'IA. */
function ind_foto_b64(int $allegato): ?array
{
    $a = db()->query("SELECT file, mime FROM allegati WHERE id = $allegato AND tipo = 'art_indizio'")->fetch(); if (!$a) return null;
    $p = allegato_file($a['file']); return is_file($p) ? [$a['mime'], base64_encode((string)file_get_contents($p))] : null;
}

/** Proposta dell'IA per un indizio (stesso lavoro di «Aiutami a trovarlo», con la foto e il testo salvati). */
function ind_proponi(array $u, int $az, int $id): array
{
    $x = ind_get($az, $id); $f = db()->query("SELECT id FROM allegati WHERE tipo = 'art_indizio' AND ref_id = $id ORDER BY descrizione = 'etichetta' DESC, id LIMIT 1")->fetchColumn();
    $testo = trim($x['testo'] . ' ' . $x['codice']); $foto = $f ? ind_foto_b64((int)$f) : null;
    if ($testo === '' && !$foto) errore('L\'indizio non ha né testo né foto.');
    $r = art_ia_trova($u, $az, $testo, [], $foto, false);
    if ($r['letto'] !== '' && $x['letto'] === '') db()->prepare('UPDATE art_indizi SET letto = ? WHERE id = ?')->execute([mb_substr($r['letto'], 0, 500), $id]);
    return $r;
}

/**
 * «🤖 Confronta le foto»: la foto di chi cerca accanto alle foto di riferimento dei candidati (al massimo 5 con foto); l'IA dice quale è lo stesso oggetto
 * o nessuno. Si sceglie solo tra i candidati mandati.
 */
function ind_confronta(array $u, int $az, array $foto, array $cand): array
{
    $cand = array_values(array_unique(array_filter(array_map('intval', $cand)))); $F = ind_foto_rif($az, $cand, 1); $C = [];
    $mx = ind_cfg($az)['confronto_max']; foreach ($cand as $c) if (isset($F[$c]) && count($C) < $mx) $C[$c] = $F[$c][0];
    if (!$C) errore('Nessuno dei candidati ha ancora una foto di riferimento validata: scegli dall\'elenco o lascia la descrizione.');
    $A = db()->query('SELECT id, codice, descrizione, um FROM articoli WHERE azienda_id = ' . $az . ' AND id IN (' . implode(',', array_keys($C)) . ')')->fetchAll(PDO::FETCH_UNIQUE);
    $B = [['type' => 'text', 'text' => 'FOTO DA RICONOSCERE:'], ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $foto[0], 'data' => $foto[1]]]];
    foreach ($C as $id => $al) { $p = ind_foto_b64($al); if (!$p || !isset($A[$id])) continue;
        $B[] = ['type' => 'text', 'text' => "CANDIDATO id $id: {$A[$id]['descrizione']} (codice {$A[$id]['codice']}, um {$A[$id]['um']})"]; $B[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $p[0], 'data' => $p[1]]]; }
    $sys = "Sei un magazziniere esperto di cantieri stradali. Confronta la FOTO DA RICONOSCERE con la foto di ciascun CANDIDATO (articoli dell'anagrafica). Dì quale candidato è lo stesso oggetto: forma, colore, attacchi, scritte, marca, misure visibili. Non inventare: se nessuno è chiaramente lo stesso oggetto, rispondi id null.
Rispondi SOLO con JSON: {\"id\": numero o null, \"probabilita\": \"alta|media|bassa\", \"motivo\": \"cosa coincide o cosa è diverso, in parole semplici\", \"altri\": [{\"id\": numero, \"motivo\": \"breve\"}] (candidati possibili ma meno probabili)}.";
    $r = ia_chiama($u, $az, 'art_confronta', 'confronto foto', $sys, $B, false, 800);
    $o = ia_json($r['testo']) ?: []; $id = (int)($o['id'] ?? 0); if (!isset($C[$id])) $id = 0;
    $mot = mb_substr((string)($o['motivo'] ?? ''), 0, 300);
    $alt = array_values(array_filter(array_map(fn($y) => ['id' => (int)($y['id'] ?? 0), 'motivo' => mb_substr((string)($y['motivo'] ?? ''), 0, 200)], (array)($o['altri'] ?? [])), fn($y) => isset($C[$y['id']]) && $y['id'] !== $id));
    $art = fn($i) => ['id' => $i, 'codice' => $A[$i]['codice'], 'descrizione' => $A[$i]['descrizione'], 'um' => $A[$i]['um'], 'foto' => $C[$i]];
    return ['scelto' => $id ? $art($id) + ['motivo' => $mot, 'probabilita' => in_array($o['probabilita'] ?? '', ['alta', 'media', 'bassa'], true) ? $o['probabilita'] : 'media'] : null,
        'altri' => array_map(fn($y) => $art($y['id']) + ['motivo' => $y['motivo']], $alt), 'messaggio' => $id ? '' : ($mot ?: 'Nessun candidato sembra lo stesso oggetto.'),
        'confrontati' => count($C), 'chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}

/** Riga d'inventario per un pezzo che non si sa cos'è (dall'app): l'indizio va «da abbinare», la riga attende l'articolo. */
function ind_inventario(int $az, int $inv, int $iid, float $q, string $nota, string $uuid, string $chi): int
{
    $i = db()->query("SELECT * FROM mag_inventari WHERE id = $inv AND azienda_id = $az")->fetch(); if (!$i) errore('Inventario non trovato.'); if ($i['stato'] !== 'aperto') errore('L\'inventario non è più aperto.');
    if ($q < 0 || $q > 1e7) errore('Quantità non valida.');
    $st = db()->prepare('SELECT id FROM mag_inventario_righe WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetchColumn()) return (int)$x;
    db()->prepare("INSERT INTO mag_inventario_righe (inventario_id, articolo_id, indizio_id, lotto_codice, quantita, costo_unitario, nota, origine, uuid, contato_il, contato_da) VALUES (?, NULL, ?, '', ?, NULL, ?, 'app', ?, UTC_TIMESTAMP(), ?)")
        ->execute([$inv, $iid, round($q, 3), mb_substr($nota, 0, 255), $uuid, mb_substr($chi, 0, 60)]);
    return (int)db()->lastInsertId();
}

/** API del gestionale (ufficio tecnico: funzione «art_indizi»). */
function ind_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'ind_elenco':
            $u = richiedi(); if (!puo($u, 'art_indizi') && !puo($u, 'art_indizi_abbina') && !puo($u, acq_funzione()) && !puo($u, 'str_magazzino')) errore('Non hai accesso agli indizi sugli articoli.', 403);
            json_out(['indizi' => ind_elenco($az, (string)($_GET['stato'] ?? 'coda'), (string)($_GET['q'] ?? '')), 'conteggi' => ind_conteggi($az), 'stati' => IND_STATI, 'fonti' => IND_FONTI,
                'valida' => puo($u, 'art_indizi', 'M') ? 1 : 0, 'abbina' => puo($u, 'art_indizi_abbina', 'M') || puo($u, 'art_indizi', 'M') ? 1 : 0, 'crea' => puo($u, 'art_crea', 'M') ? 1 : 0,
                'admin' => $u['ruolo'] === 'admin' ? 1 : 0, 'cfg' => ind_cfg($az), 'scelte' => IND_CFG_SCELTE]);
        case 'ind_valida':
            $u = richiedi_perm('art_indizi', 'M'); $in = input(); $L = array_map('intval', (array)($in['ids'] ?? [$in['id'] ?? 0])); $o = ['validati' => 0, 'inventario' => 0, 'errori' => []];
            foreach ($L as $id) { $pdo = db(); $pdo->beginTransaction();
                try { $art = (int)($in['articoloId'] ?? 0) ?: (int)db()->query("SELECT articolo_id FROM art_indizi WHERE id = $id AND azienda_id = $az")->fetchColumn();
                    $r = ind_valida($u, $az, $id, $art, (int)($in['fornitoreId'] ?? 0) ?: null); $pdo->commit(); $o['validati']++; $o['inventario'] += $r['inventario']; }
                catch (ErroreApp $e) { $pdo->rollBack(); $o['errori'][] = "#$id: " . $e->getMessage(); } }
            if (!$o['validati'] && $o['errori']) errore(implode(' ', $o['errori']));
            json_out(['ok' => true] + $o);
        case 'ind_abbina':
            $u = richiedi_perm('art_indizi_abbina', 'M'); $in = input(); ind_abbina($u, $az, (int)($in['id'] ?? 0), (int)($in['articoloId'] ?? 0)); json_out(['ok' => true]);
        case 'ind_cfg':
            richiedi(); json_out(['cfg' => ind_cfg($az), 'scelte' => IND_CFG_SCELTE]);
        case 'ind_cfg_salva':
            $u = richiedi(['admin']); json_out(['ok' => true, 'cfg' => ind_cfg_salva($az, input())]);
        case 'ind_scarta':
            $u = richiedi_perm('art_indizi', 'M'); $in = input(); foreach (array_map('intval', (array)($in['ids'] ?? [$in['id'] ?? 0])) as $id) ind_scarta($u, $az, $id, (string)($in['nota'] ?? ''));
            json_out(['ok' => true]);
        case 'ind_proponi':
            $u = richiedi(); if (!puo($u, 'art_indizi', 'M') && !puo($u, 'art_indizi_abbina', 'M')) errore('Non puoi abbinare gli indizi.', 403); $r = ind_proponi($u, $az, (int)(input()['id'] ?? 0));
            $r['proposte'] = ind_con_foto($az, $r['proposte']); $r['altri'] = ind_con_foto($az, $r['altri'] ?? []); json_out(['ok' => true] + $r);
        case 'art_rif':   // foto di riferimento e indizi validati della scheda dell'articolo
            richiedi(); $art = (int)($_GET['articolo'] ?? 0);
            $L = db()->query("SELECT i.id, i.testo, i.letto, i.codice, i.fonte, i.creato_da, i.deciso_da, i.deciso_il FROM art_indizi i WHERE i.azienda_id = $az AND i.articolo_id = $art AND i.stato = 'validato' ORDER BY i.deciso_il DESC LIMIT 50")->fetchAll();
            $FT = []; if ($L) foreach (db()->query("SELECT id, ref_id, descrizione FROM allegati WHERE tipo = 'art_indizio' AND ref_id IN (" . implode(',', array_column($L, 'id')) . ')') as $f) $FT[(int)$f['ref_id']][] = (int)$f['id'];
            json_out(['indizi' => array_map(fn($x) => $x + ['foto' => $FT[(int)$x['id']] ?? []], $L)]);
        case 'art_ia_confronta':
            $u = richiedi_perm('rda', 'M'); $in = art_input(); $foto = art_foto_input();
            if (!$foto && ($iid = (int)($in['indizioId'] ?? 0))) { $f = db()->query("SELECT al.id FROM allegati al JOIN art_indizi i ON i.id = al.ref_id WHERE al.tipo = 'art_indizio' AND i.id = $iid AND i.azienda_id = $az ORDER BY al.descrizione = 'pezzo' DESC LIMIT 1")->fetchColumn(); $foto = $f ? ind_foto_b64((int)$f) : null; }
            if (!$foto) errore('Manca la foto da confrontare.');
            json_out(['ok' => true] + ind_confronta($u, $az, $foto, (array)($in['candidati'] ?? [])));
    }
}

/** API dell'app: «📷 Segnala un articolo», pezzi da riconoscere dell'inventario, confronto delle foto nella ricerca. */
function ind_app_api(string $a, array $d): void
{
    $az = (int)$d['azienda_id']; $dip = (int)$d['id'];
    $st = db()->prepare('SELECT username FROM utenti WHERE id = ?'); $st->execute([(int)($d['utente_id'] ?? 0)]); $chi = (string)($st->fetchColumn() ?: mb_substr('app:' . trim($d['cognome'] . ' ' . $d['nome']), 0, 60));
    switch ($a) {
        case 'app_art_indizio':
            $uuid = strtolower((string)($_POST['uuid'] ?? '')); if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Segnalazione non valida.');
            $in = json_decode((string)($_POST['dati'] ?? '{}'), true) ?: []; $inv = (int)($in['inventarioId'] ?? 0);
            $fonteApp = $inv ? 'inventario' : (($in['fonte'] ?? '') === 'ricerca' && app_puo($d, 'rda') ? 'ricerca' : 'app');   // 1.33.0: anche dalla richiesta d'acquisto (senza rete)
            app_richiedi($d, $fonteApp === 'ricerca' ? 'rda' : ($inv ? 'inventario' : 'articoli')); if (!ind_fonte_attiva($az, $fonteApp)) errore('La raccolta di questi indizi è spenta (parametri di «Riconoscere gli articoli»).');
            $st = db()->prepare('SELECT id FROM art_indizi WHERE uuid = ?'); $st->execute([$uuid]); if ($x = $st->fetchColumn()) json_out(['ok' => true, 'id' => (int)$x, 'doppia' => true]);
            $foto = []; foreach (['pezzo', 'etichetta'] as $r) foreach (ind_files($r) as $f) $foto[] = [$f, $r];
            $pdo = db(); $pdo->beginTransaction();
            try {
                $id = ind_crea($az, ['articoloId' => $inv ? 0 : (int)($in['articoloId'] ?? 0), 'testo' => (string)($in['testo'] ?? ''), 'codice' => (string)($in['codice'] ?? ''), 'formato' => (string)($in['formato'] ?? ''),
                    'fonte' => $fonteApp, 'uuid' => $uuid, 'nota' => (string)($in['nota'] ?? '')], $foto, $chi);
                if ($inv) ind_inventario($az, $inv, $id, (float)($in['quantita'] ?? 0), (string)($in['nota'] ?? ''), $uuid, $chi);
                db()->prepare("INSERT IGNORE INTO app_invii (uuid, tipo, ref_id, dipendente_id, ricevuto) VALUES (?, 'indizio', ?, ?, UTC_TIMESTAMP())")->execute([$uuid, $id, $dip]);
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
            json_out(['ok' => true, 'id' => $id]);
        case 'app_ind_ia': case 'app_ind_scelta':   // v336 (app 1.32.0): «📷 Inquadra» → «🤖 Riconosci» e scelta dell'articolo, per chi segnala, conta, prepara o chiede
            if (!app_puo($d, 'articoli') && !app_puo($d, 'inventario') && !app_puo($d, 'rda') && !app_puo($d, 'magazzino')) errore('Questa funzione dell\'app non è prevista per il tuo ruolo.', 403);
            $st = db()->prepare('SELECT id, username, ruolo FROM utenti WHERE id = ? AND attivo = 1'); $st->execute([(int)($d['utente_id'] ?? 0)]); $u = $st->fetch() ?: errore('Il tuo utente non è attivo: chiedi all\'ufficio.', 403);
            if ($a === 'app_ind_scelta') { $in = input(); $iid = (int)($in['indizioId'] ?? 0); art_scelta($u, $az, (string)($in['testo'] ?? ''), (int)($in['articoloId'] ?? 0), (int)($in['chiamataId'] ?? 0), $iid);
                if (!empty($in['invia']) && !(int)($in['articoloId'] ?? 0) && $iid)   // 1.33.0: non riconosciuto → all'ufficio tecnico da abbinare
                    db()->prepare("UPDATE art_indizi SET stato = 'da_abbinare', testo = IF(? <> '', ?, testo) WHERE id = ? AND azienda_id = ? AND stato = 'ricerca'")->execute([trim((string)($in['testo'] ?? '')), mb_substr(trim((string)($in['testo'] ?? '')), 0, 300), $iid, $az]);
                json_out(['ok' => true]); }
            $in = art_input(); $foto = art_foto_input(); if (!$foto && mb_strlen(trim((string)($in['testo'] ?? ''))) < 3) errore('Inquadra l\'articolo o scrivi cos\'è.');
            $r = art_ia_trova($u, $az, mb_substr((string)($in['testo'] ?? ''), 0, 300), [], $foto, !isset($in['salva']) || !empty($in['salva']));
            $r['proposte'] = ind_con_foto($az, $r['proposte']); $r['altri'] = ind_con_foto($az, $r['altri'] ?? []); json_out(['ok' => true] + $r);
        case 'app_ind_cerca':   // ricerca dell'articolo per chi segnala o conta (senza IA), con la foto di riferimento
            if (!app_puo($d, 'articoli') && !app_puo($d, 'inventario') && !app_puo($d, 'rda')) errore('Questa funzione dell\'app non è prevista per il tuo ruolo.', 403);
            json_out(['articoli' => ind_con_foto($az, art_candidati($az, (string)($_GET['q'] ?? ''), 8, [], true))]);   // senza le voci di contabilità
        case 'app_art_confronta':
            if (!app_puo($d, 'articoli') && !app_puo($d, 'inventario') && !app_puo($d, 'rda') && !app_puo($d, 'magazzino')) errore('Questa funzione dell\'app non è prevista per il tuo ruolo.', 403);
            $st = db()->prepare('SELECT id, username, ruolo FROM utenti WHERE id = ? AND attivo = 1'); $st->execute([(int)($d['utente_id'] ?? 0)]); $u = $st->fetch() ?: errore('Il tuo utente non è attivo.', 403);
            $in = art_input(); $foto = art_foto_input(); if (!$foto) errore('Manca la foto da confrontare.');
            json_out(['ok' => true] + ind_confronta($u, $az, $foto, (array)($in['candidati'] ?? [])));
    }
}

/* ---------- v336 (schema 205): parametri, abbinare ≠ validare, codici letti, indizi da prestazioni e DDT, creazione degli articoli ---------- */
const IND_CFG_BASE = ['impara' => 'subito', 'codici' => 'verificabile', 'fonti' => ['ricerca' => 1, 'app' => 1, 'inventario' => 1, 'prestazione' => 1, 'ddt' => 1],
    'confronto' => 'incerto', 'confronto_max' => 5, 'simili' => 'avviso', 'simili_soglia' => 70, 'foto_obbligatoria' => 0, 'codice_diverso' => 'avviso', 'inv_ignoti' => 'blocca'];
const IND_CFG_SCELTE = ['impara' => ['subito', 'validato'], 'codici' => ['subito', 'verificabile', 'validato'], 'confronto' => ['mai', 'incerto', 'sempre'],
    'simili' => ['nessuno', 'avviso', 'conferma'], 'codice_diverso' => ['avviso', 'blocco'], 'inv_ignoti' => ['blocca', 'escludi']];

function ind_205(PDO $pdo): void
{
    $pdo->exec("ALTER TABLE art_indizi MODIFY fonte ENUM('ricerca', 'app', 'inventario', 'prestazione', 'ddt', 'articolo') NOT NULL");
    if (!colonna_esiste('art_indizi', 'codice_imparato')) $pdo->exec('ALTER TABLE art_indizi ADD codice_imparato TINYINT(1) NOT NULL DEFAULT 0 AFTER codice_formato, ADD rif VARCHAR(80) NOT NULL DEFAULT \'\' AFTER nota');
    if (function_exists('col_194') && tabella_esiste('col_voci')) col_194($pdo);
}
/** Parametri dell'azienda (Magazzino › Riconoscere gli articoli › ⚙ Parametri). */
function ind_cfg(int $az): array
{
    $j = json_decode(impostazione("art_cfg_$az", ''), true); $c = IND_CFG_BASE;
    if (is_array($j)) { foreach (IND_CFG_SCELTE as $k => $v) if (in_array($j[$k] ?? null, $v, true)) $c[$k] = $j[$k];
        foreach ($c['fonti'] as $k => $_) if (isset($j['fonti'][$k])) $c['fonti'][$k] = empty($j['fonti'][$k]) ? 0 : 1;
        $c['confronto_max'] = max(1, min(8, (int)($j['confronto_max'] ?? 5))); $c['simili_soglia'] = max(30, min(100, (int)($j['simili_soglia'] ?? 70))); $c['foto_obbligatoria'] = empty($j['foto_obbligatoria']) ? 0 : 1; }
    return $c;
}
function ind_cfg_salva(int $az, array $in): array
{
    $c = IND_CFG_BASE; foreach (IND_CFG_SCELTE as $k => $v) if (in_array($in[$k] ?? null, $v, true)) $c[$k] = $in[$k];
    foreach ($c['fonti'] as $k => $_) $c['fonti'][$k] = empty($in['fonti'][$k]) ? 0 : 1;
    $c['confronto_max'] = max(1, min(8, (int)($in['confronto_max'] ?? 5))); $c['simili_soglia'] = max(30, min(100, (int)($in['simili_soglia'] ?? 70))); $c['foto_obbligatoria'] = empty($in['foto_obbligatoria']) ? 0 : 1;
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["art_cfg_$az", json_encode($c)]);
    registra('ind_cfg', json_encode($c)); return $c;
}
function ind_fonte_attiva(int $az, string $f): bool { return !empty(ind_cfg($az)['fonti'][$f]); }

/**
 * Codice letto e articolo scelto (app, DDT): secondo il parametro «codici» il codice vale subito (come prima), vale subito e va in coda
 * all'ufficio tecnico (verificabile: scartandolo si toglie), oppure vale solo dopo la validazione.
 */
function ind_codice(int $az, int $art, string $codice, string $formato, ?int $forn, string $fonte, string $chi, string $rif = ''): void
{
    $codice = trim($codice); if ($codice === '' || !$art) return;
    $m = ind_cfg($az)['codici']; $fatto = false;
    if ($m !== 'validato') { if ($fonte === 'ddt' && $forn) { $n = db()->prepare("INSERT IGNORE INTO articoli_fornitori (articolo_id, fornitore_id, codice, descrizione, preferito, note) VALUES (?, ?, ?, '', 0, 'dal DDT ricevuto')"); $n->execute([$art, $forn, mb_substr($codice, 0, 60)]); $fatto = $n->rowCount() > 0; }
        else { $prima = (int)db()->query("SELECT COUNT(*) FROM articoli_codici WHERE azienda_id = $az AND articolo_id = $art")->fetchColumn(); cod_impara($az, $art, $codice, $formato, $forn, $chi); $fatto = (int)db()->query("SELECT COUNT(*) FROM articoli_codici WHERE azienda_id = $az AND articolo_id = $art")->fetchColumn() > $prima; } }
    if ($m === 'subito' || !tabella_esiste('art_indizi') || !ind_fonte_attiva($az, $fonte === 'ddt' ? 'ddt' : 'app')) return;
    if ($m === 'verificabile' && !$fatto) return;   // codice già noto per l'articolo: niente da verificare
    $id = ind_crea($az, ['articoloId' => $art, 'codice' => $codice, 'formato' => $formato, 'fornitoreId' => $forn, 'fonte' => $fonte === 'ddt' ? 'ddt' : 'app', 'stato' => 'da_validare'], [], $chi);
    db()->prepare('UPDATE art_indizi SET codice_imparato = ?, rif = ? WHERE id = ?')->execute([$fatto ? 1 : 0, mb_substr($rif, 0, 80), $id]);
}
/** Toglie il codice imparato con un indizio scartato. */
function ind_codice_togli(int $az, array $x): void
{
    if (empty($x['codice_imparato']) || !$x['articolo_id'] || $x['codice'] === '') return;
    db()->prepare('DELETE FROM articoli_codici WHERE azienda_id = ? AND articolo_id = ? AND codice = ?')->execute([$az, $x['articolo_id'], $x['codice']]);
    db()->prepare("DELETE FROM articoli_fornitori WHERE articolo_id = ? AND codice = ? AND note IN ('codice letto', 'dal DDT ricevuto')" . ($x['fornitore_id'] ? ' AND fornitore_id = ' . (int)$x['fornitore_id'] : ''))->execute([$x['articolo_id'], $x['codice']]);
}
/** Chi abbina (senza validare): l'indizio prende l'articolo e passa «da validare». */
function ind_abbina(array $u, int $az, int $id, int $art): void
{
    $x = ind_get($az, $id); if (!in_array($x['stato'], ['da_abbinare', 'da_validare', 'ricerca'], true)) errore('L\'indizio è già stato deciso.');
    if (!db()->query("SELECT 1 FROM articoli WHERE id = $art AND azienda_id = $az")->fetchColumn()) errore('Scegli l\'articolo.');
    if ($x['imparato'] !== '' && (int)$x['articolo_id'] !== $art) { ind_disimpara($az, $x); $x['imparato'] = ''; }
    db()->prepare("UPDATE art_indizi SET articolo_id = ?, stato = 'da_validare', imparato = ?, nota = TRIM(CONCAT(nota, ?)) WHERE id = ?")->execute([$art, $x['imparato'], ' · abbinato da ' . $u['username'], $id]);
    registra('ind_abbina', "indizio $id → articolo $art");
}
/** Codice letto diverso dall'articolo scelto: articolo del codice (o null). */
function ind_codice_altro(int $az, int $art, string $codice, ?int $forn): ?array
{
    $codice = trim($codice); if ($codice === '' || !$art) return null;
    $q = db()->prepare('SELECT a.id, a.codice, a.descrizione FROM articoli_codici c JOIN articoli a ON a.id = c.articolo_id WHERE c.azienda_id = ? AND c.codice = ? AND c.articolo_id <> ? LIMIT 1'); $q->execute([$az, $codice, $art]);
    if ($x = $q->fetch()) return $x;
    if ($forn) { $q = db()->prepare('SELECT a.id, a.codice, a.descrizione FROM articoli_fornitori f JOIN articoli a ON a.id = f.articolo_id WHERE f.fornitore_id = ? AND f.codice = ? AND f.articolo_id <> ? AND a.azienda_id = ? LIMIT 1'); $q->execute([$forn, $codice, $art, $az]); if ($x = $q->fetch()) return $x; }
    $q = db()->prepare('SELECT id, codice, descrizione FROM articoli WHERE azienda_id = ? AND codice = ? AND id <> ? LIMIT 1'); $q->execute([$az, $codice, $art]);
    return $q->fetch() ?: null;
}
/** Testo libero (materiale di una prestazione, riga del DDT senza articolo): indizio «da abbinare», se la fonte è attiva. */
function ind_da_testo(int $az, string $fonte, string $testo, string $codice, ?int $forn, string $rif, string $chi): void
{
    if (!tabella_esiste('art_indizi') || !ind_fonte_attiva($az, $fonte) || (trim($testo) === '' && trim($codice) === '')) return;
    $id = ind_crea($az, ['testo' => $testo, 'codice' => $codice, 'fornitoreId' => $forn, 'fonte' => $fonte, 'stato' => 'da_abbinare'], [], $chi);
    db()->prepare('UPDATE art_indizi SET rif = ? WHERE id = ?')->execute([mb_substr($rif, 0, 80), $id]);
}
/** Foto (data URL) dell'articolo creato: indizio validato «articolo», foto di riferimento. */
function ind_foto_articolo(int $az, int $art, string $dataUrl, string $chi): void
{
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#', $dataUrl, $m)) errore('Foto non valida.');
    $tmp = tempnam(sys_get_temp_dir(), 'art'); file_put_contents($tmp, base64_decode($m[2]));
    $id = ind_crea($az, ['articoloId' => $art, 'fonte' => 'articolo', 'stato' => 'validato', 'testo' => ''], [[['tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => 0], 'pezzo']], $chi);
    db()->prepare('UPDATE art_indizi SET deciso_il = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?')->execute([mb_substr($chi, 0, 60), $id]); @unlink($tmp);
}

/** Articoli simili a quello che si sta creando: «forte» se il punteggio raggiunge la soglia (in % del punteggio pieno delle parole e dei numeri scritti) o se coincide un codice. */
function ind_simili(int $az, string $testo, int $escludi = 0): array
{
    $n = art_norm($testo); if ($n === '') return []; [$W, $N] = art_token($n); $max = 3 * array_sum($W) + 4 * count($N); $pc = ind_cfg($az)['simili_soglia'] / 100;
    return array_map(fn($a) => $a + ['forte' => $max > 0 && $a['punti'] >= $pc * $max ? 1 : 0], art_candidati($az, $testo, 8, $escludi ? [$escludi => 1] : []));
}
