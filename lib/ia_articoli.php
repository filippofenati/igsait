<?php
/**
 * v237 — Articoli: ricerca per le richieste d'acquisto (anche dall'app) e controllo dei doppioni, con l'IA solo su pulsante.
 * - Ricerca del programma (senza IA): parole e radici, numeri e misure, codici dell'articolo e dei fornitori, parole già usate da voi (art_sinonimi).
 * - «🤖 Aiutami a trovarlo» (punto IA art_trova): l'IA mette in ordine solo i candidati trovati dal programma, spiega il perché, fa al massimo due domande.
 * - «🤖 Controlla se esiste già» (punto IA art_doppioni): giudica gli articoli simili e propone la descrizione secondo la regola aziendale. Non blocca e non salva.
 * - Le parole usate si imparano SOLO quando l'utente sceglie un articolo con un clic (art_scelta).
 */
if (!defined('PREVISTO')) exit;

/** Regola di scrittura delle descrizioni (proposta dall'analisi dell'anagrafica; si cambia in Amministrazione → Intelligenza artificiale). */
const ART_REGOLA_BASE = "Regola di scrittura delle descrizioni degli articoli IGSA (in ordine, separando i blocchi con « – »):
1. Oggetto al singolare, con l'iniziale maiuscola (Disco da taglio, Filtro olio, Scarpa antinfortunistica, Vite TE).
2. Caratteristiche che lo distinguono: tipo, uso, materiale (inox, zincato, PVC, acciaio), classe o norma (H2, UNI EN 1317, S3).
3. Misure con « x » minuscola, la virgola per i decimali e l'unità alla fine: 230x1,9 mm, Ø 160 mm, 1/2\", 16x120.
4. Marca e modello se servono a riconoscerlo (Berner, Hankook Kinergy H750).
5. Codice del produttore o del ricambio alla fine, scritto sempre « cod. » seguito dal codice senza spazi inutili (cod. 5801385296). I codici dei fornitori non vanno nella descrizione: si mettono nella scheda, per fornitore.
6. Taglia per DPI e abbigliamento: « tg 42 » alla fine; confezione: « conf. 25 kg ».
Non usare: tutto maiuscolo, abbreviazioni personali (Post., Integr., DIR.), suffissi interni (_CESPITE), descrizioni di una parola sola (Puntone, Cassetta) senza caratteristiche.
Unità di misura: pz, m, m², m³, kg, t, l, h, conf, coppia, set, servizio (non « n », « 1 », « UNO », « M », « mt »).
Esempi: Disco da taglio – inox – 230x1,9 mm · Filtro olio – cod. UFI 2511000 · Scarpa antinfortunistica alta – S3 – Agate II – tg 40 · Tubo – PVC UNI EN 1401 – Ø 160 mm · Pneumatico – 215/55 R17 – Hankook Kinergy H750 4S";
const ART_UM = ['pz', 'm', 'm²', 'm³', 'kg', 't', 'l', 'h', 'conf', 'coppia', 'set', 'servizio'];
/** Parole di cantiere → parole dell'anagrafica (la ricerca le aggiunge; il resto lo imparano le scelte). */
const ART_SIN_BASE = ['frullino' => ['smerigliatrice', 'flex'], 'flex' => ['smerigliatrice'], 'guardrail' => ['barriera', 'guard'], 'birillo' => ['cono'], 'birilli' => ['cono'], 'casco' => ['elmetto'],
    'elmetto' => ['casco'], 'giubbino' => ['giubbotto', 'giacca'], 'scarpe' => ['scarpa'], 'bullone' => ['vite', 'dado'], 'colla' => ['adesivo'], 'silicone' => ['sigillante'], 'lampeggiante' => ['lampada', 'faro'],
    'cartello' => ['segnale', 'pannello'], 'nastro' => ['nastro'], 'tubo' => ['tubo', 'tubazione'], 'gomma' => ['pneumatico'], 'gomme' => ['pneumatico'], 'batteria' => ['batteria', 'accumulatore'],
    'olio' => ['olio', 'lubrificante'], 'gasolio' => ['gasolio', 'carburante'], 'catarifrangente' => ['rifrangente'], 'vernice' => ['vernice', 'pittura'], 'spray' => ['bomboletta', 'spray']];
const ART_STOP = ['di', 'da', 'per', 'con', 'il', 'lo', 'la', 'le', 'gli', 'i', 'e', 'ed', 'in', 'a', 'al', 'del', 'della', 'dei', 'delle', 'un', 'una', 'uno', 'mi', 'serve', 'servono', 'che', 'cod', 'codice', 'tipo', 'nr', 'n'];

function art_ia_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS art_sinonimi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, testo VARCHAR(200) NOT NULL, articolo_id INT NOT NULL, volte INT NOT NULL DEFAULT 1,
        ultimo DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ultimo_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_artsin (azienda_id, testo, articolo_id), KEY k_artsin_art (articolo_id),
        CONSTRAINT fk_artsin_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_artsin_art FOREIGN KEY (articolo_id) REFERENCES articoli(id) ON DELETE CASCADE) $T");
    ia_tabelle($pdo, $T);   // colonna «scelta» delle chiamate
}
function art_regola(): string { return impostazione('art_regola', '') ?: ART_REGOLA_BASE; }

/* ---------------- ricerca del programma (senza IA) ---------------- */
/** Testo normalizzato: minuscolo, senza accenti, misure separate (230x1,9 → 230 1.9). */
function art_norm(string $t): string
{
    $t = mb_strtolower(trim($t)); $t = strtr($t, ['×' => 'x', 'ø' => ' ', 'Ø' => ' ', '’' => "'", '"' => ' pollici ']);
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t;
    $t = preg_replace('/(\d),(\d)/', '$1.$2', $t);
    $t = preg_replace('/(\d)\s*x\s*(?=\d)/', '$1 ', $t);
    $t = preg_replace(['/\b([a-z]{1,3})\.(?=\d)/', '/(\d)(mm|cm|mt|ml|kg|lt|ah|w|v)\b/'], ['$1 ', '$1 $2'], $t);   // D.160 → D 160; 50ml → 50 ml
    $t = preg_replace('/[^a-z0-9.\/]+/', ' ', $t);
    return trim(preg_replace('/\s+/', ' ', $t));
}
/** Parole (radici) e numeri di un testo normalizzato. */
function art_token(string $n): array
{
    $W = []; $N = [];
    foreach (explode(' ', $n) as $t) {
        $t = trim($t, './'); if ($t === '' || in_array($t, ART_STOP, true)) continue;
        if (preg_match('/^\d+(\.\d+)?$/', $t)) { $N[(string)(float)$t] = 1; continue; }
        if (preg_match('/\d/', $t)) { $W[$t] = 1; continue; }   // codici con lettere e numeri
        if (strlen($t) < 2) continue;
        $W[strlen($t) >= 5 ? substr($t, 0, strlen($t) >= 7 ? 5 : 4) : $t] = 1;
    }
    return [$W, $N];
}
/** Articoli attivi della divisione con le parole (descrizione, codice, codici e descrizioni dei fornitori). */
function art_indice(int $az): array
{
    static $c = [];
    if (isset($c[$az])) return $c[$az];
    $F = [];
    foreach (db()->query("SELECT f.articolo_id, GROUP_CONCAT(CONCAT_WS(' ', f.codice, f.descrizione) SEPARATOR ' ') x FROM articoli_fornitori f JOIN articoli a ON a.id = f.articolo_id WHERE a.azienda_id = $az GROUP BY f.articolo_id") as $x) $F[(int)$x['articolo_id']] = $x['x'];
    $st = db()->prepare("SELECT a.id, a.codice, a.descrizione, a.um, t.nome tipo, t.codice tc FROM articoli a JOIN articoli_tipi t ON t.id = a.tipo_id WHERE a.azienda_id = ? AND a.attivo = 1 AND " . in_div('articoli', 'a'));
    $st->execute([$az]); $I = [];
    foreach ($st as $a) { [$W, $N] = art_token(art_norm($a['descrizione'] . ' ' . ($F[(int)$a['id']] ?? '')));
        $I[(int)$a['id']] = ['id' => (int)$a['id'], 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'tipo' => $a['tipo'], 'tc' => $a['tc'], 'dpi' => $a['tc'] === 'DPI' ? 1 : 0,
            'w' => $W, 'n' => $N, 'cod' => [art_norm($a['codice'])] + array_map('art_norm', preg_split('/\s+/', (string)($F[(int)$a['id']] ?? '')))]; }
    return $c[$az] = $I;
}
/** Candidati per un testo: punteggio da parole, numeri, codici e parole già usate (art_sinonimi). */
/** $acquisto: solo merce, attrezzature, DPI, servizi e altro (non le voci dell'elenco prezzi «contabilità») */
function art_candidati(int $az, string $testo, int $lim = 60, array $escludi = [], bool $acquisto = false): array
{
    $n = art_norm($testo); if ($n === '') return [];
    [$W, $N] = art_token($n);
    foreach (explode(' ', $n) as $t) foreach (ART_SIN_BASE[$t] ?? [] as $s) foreach (art_token($s)[0] as $k => $v) $W[$k] = $W[$k] ?? 0.6;   // sinonimi di base: peso minore
    $I = art_indice($az); $P = [];
    $st = db()->prepare('SELECT articolo_id, testo, volte FROM art_sinonimi WHERE azienda_id = ?'); $st->execute([$az]);
    foreach ($st as $s) { if (!isset($I[(int)$s['articolo_id']])) continue;
        if ($s['testo'] === $n) $P[(int)$s['articolo_id']] = ($P[(int)$s['articolo_id']] ?? 0) + 40 + 5 * min(10, (int)$s['volte']);
        else { [$sw] = art_token($s['testo']); $com = count(array_intersect_key($sw, $W)); if ($sw && $com / count($sw) >= 0.6) $P[(int)$s['articolo_id']] = ($P[(int)$s['articolo_id']] ?? 0) + 8 * $com; } }
    $tok = array_filter(explode(' ', $n), fn($t) => strlen($t) >= 4 && preg_match('/\d/', $t));
    foreach ($I as $id => $a) {
        if (isset($escludi[$id]) || ($acquisto && $a['tc'] === 'CON')) continue;
        $p = $P[$id] ?? 0;
        foreach ($W as $w => $peso) { if (isset($a['w'][$w])) $p += 3 * $peso; elseif (strlen($w) >= 4) foreach ($a['w'] as $x => $_) if (str_starts_with($x, $w) || str_starts_with($w, $x)) { $p += 1.5 * $peso; break; } }
        foreach ($N as $x => $_) if (isset($a['n'][$x])) $p += 4;
        foreach ($tok as $t) foreach ($a['cod'] as $c) if ($c !== '' && ($c === $t || (strlen($t) >= 6 && str_contains($c, $t)))) { $p += 60; break; }
        if ($p > 0) $P[$id] = $p;
    }
    foreach ($escludi as $id => $_) unset($P[$id]);
    if ($acquisto) foreach ($P as $id => $_) if ($I[$id]['tc'] === 'CON') unset($P[$id]);
    arsort($P); $O = [];
    foreach (array_slice($P, 0, $lim, true) as $id => $p) { $a = $I[$id]; $O[] = ['id' => $id, 'codice' => $a['codice'], 'descrizione' => $a['descrizione'], 'um' => $a['um'], 'tipo' => $a['tipo'], 'dpi' => $a['dpi'], 'punti' => round($p, 1)]; }
    return $O;
}
/** Scelta dell'utente (clic): impara le parole usate e la segna accanto alla chiamata all'IA. */
function art_scelta(array $u, int $az, string $testo, int $art, int $chiamata = 0, int $indizio = 0): void
{
    $n = mb_substr(art_norm($testo), 0, 200);
    $subito = !function_exists('ind_cfg') || ind_cfg($az)['impara'] === 'subito';   // v336: con «solo dopo la validazione» le parole si imparano alla conferma dell'ufficio tecnico
    if ($art) { $st = db()->prepare('SELECT descrizione FROM articoli WHERE id = ? AND azienda_id = ?'); $st->execute([$art, $az]); $d = $st->fetchColumn(); if ($d === false) errore('Articolo non trovato.');
        if ($subito && $n !== '' && mb_strlen($n) >= 3) db()->prepare('INSERT INTO art_sinonimi (azienda_id, testo, articolo_id, volte, ultimo, ultimo_da) VALUES (?, ?, ?, 1, UTC_TIMESTAMP(), ?)
            ON DUPLICATE KEY UPDATE volte = volte + 1, ultimo = VALUES(ultimo), ultimo_da = VALUES(ultimo_da)')->execute([$az, $n, $art, mb_substr($u['username'], 0, 60)]);
        ia_scelta($chiamata, $u, "articolo $art: $d"); }
    else ia_scelta($chiamata, $u, 'nessuno: descrizione libera');
    if (function_exists('ind_da_scelta')) ind_da_scelta($az, $indizio, trim($testo), $art, $art && $subito && mb_strlen($n) >= 3 ? $n : '', $chiamata, $u['username']);   // v335: indizio da validare per l'ufficio tecnico
}

/* ---------------- IA: trovare l'articolo (pulsante) ---------------- */
/** $foto: [mime, base64] facoltativa. $risposte: [[domanda, risposta]]. */
function art_ia_trova(array $u, int $az, string $testo, array $risposte, ?array $foto, bool $salva = true): array
{
    $testo = trim($testo); $letto = '';
    if ($foto && mb_strlen($testo) < 4) {   // solo la foto: prima si legge etichetta o pezzo, poi si cercano i candidati
        $r = ia_chiama($u, $az, 'art_trova', 'foto', "Sei un magazziniere esperto di cantieri stradali, mezzi e attrezzature. Guarda la foto (etichetta, pezzo, confezione) e rispondi SOLO con JSON: {\"descrizione\": \"cos'è, con misure e materiale se si vedono\", \"marca\": \"\", \"codici\": [\"codici leggibili\"]}. Se non si capisce, scrivilo nella descrizione.",
            [['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $foto[0], 'data' => $foto[1]]], ['type' => 'text', 'text' => 'Cosa c\'è in questa foto?']], false, 600);
        $o = ia_json($r['testo']) ?: []; $letto = trim(($o['descrizione'] ?? '') . ' ' . ($o['marca'] ?? '') . ' ' . implode(' ', (array)($o['codici'] ?? [])));
        if ($letto === '') errore('Dalla foto non si capisce: scrivi due parole su cosa ti serve.');
    }
    $cerca = trim($testo . ' ' . $letto . ' ' . implode(' ', array_map(fn($x) => (string)($x[1] ?? ''), $risposte)));
    // v335: la foto della ricerca si tiene come indizio (fuori dalla coda finché non si sceglie l'articolo); con le risposte alle domande è la stessa ricerca
    $iid = 0; if ($salva && $foto && function_exists('ind_crea') && tabella_esiste('art_indizi') && ind_fonte_attiva($az, 'ricerca') && !empty($_FILES['foto']) && !$risposte)
        $iid = ind_crea($az, ['testo' => $testo, 'letto' => $letto, 'fonte' => 'ricerca', 'stato' => 'ricerca'], [[$_FILES['foto'], 'pezzo']], $u['username']);
    $C = art_candidati($az, $cerca, 60, [], true);
    if (!$C) return ['proposte' => [], 'domande' => [], 'nessuno' => 1, 'letto' => $letto, 'messaggio' => 'Nell\'anagrafica non c\'è niente di simile: la riga resta con la tua descrizione e l\'articolo lo crea l\'ufficio acquisti.', 'chiamataId' => 0, 'indizioId' => $iid, 'confronto' => 0];
    $el = implode("\n", array_map(fn($a) => "{$a['id']} | {$a['descrizione']} | um {$a['um']} | {$a['tipo']} | cod. {$a['codice']}", $C));
    $sys = "Sei un magazziniere esperto di cantieri stradali e autostradali (segnaletica, barriere, manutenzione del verde, mezzi e attrezzature). Un capo cantiere descrive con parole sue l'articolo che gli serve; tu scegli SOLO tra i candidati dell'anagrafica elencati (id | descrizione | unità | tipo | codice). Non inventare articoli né id. Rispondi SOLO con JSON:
{\"proposte\": [{\"id\": numero, \"motivo\": \"perché corrisponde, in poche parole semplici\", \"probabilita\": \"alta|media|bassa\"}] (al massimo 5, in ordine, solo se plausibili),
 \"domande\": [{\"testo\": \"domanda breve e concreta\", \"opzioni\": [\"2-5 risposte brevi\"]}] (al massimo 2, solo se servono per scegliere tra le proposte, per esempio misura o materiale; nessuna se è chiaro),
 \"nessuno\": true se nessun candidato corrisponde,
 \"descrizione\": \"se nessuno corrisponde, la descrizione dell'articolo da creare secondo la regola sotto\"}
Scrivi in italiano semplice, senza termini tecnici del programma.\n\n" . art_regola();
    $msg = "RICHIESTA DEL CAPO CANTIERE: $testo" . ($letto !== '' ? "\nLETTO DALLA FOTO: $letto" : '') . ($risposte ? "\nRISPOSTE ALLE DOMANDE:\n" . implode("\n", array_map(fn($x) => '- ' . ($x[0] ?? '') . ': ' . ($x[1] ?? ''), $risposte)) : '') . "\n\nCANDIDATI:\n$el";
    $blocchi = [['type' => 'text', 'text' => $msg]];
    if ($foto && $letto === '') array_unshift($blocchi, ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $foto[0], 'data' => $foto[1]]]);
    $r = ia_chiama($u, $az, 'art_trova', mb_substr($testo ?: $letto, 0, 40), $sys, $blocchi, false, 1500);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha risposto in modo leggibile: riprova o scegli dall\'elenco.');
    $Cid = array_column($C, null, 'id'); $P = []; $D = [];
    foreach (array_slice((array)($o['proposte'] ?? []), 0, 5) as $p) { $id = (int)($p['id'] ?? 0); if (!isset($Cid[$id]) || isset($P[$id])) continue;   // solo articoli veri dell'elenco
        $mot = mb_substr((string)($p['motivo'] ?? ''), 0, 300); if (ia_non_nei_dati($mot, $msg . ' ' . $Cid[$id]['descrizione'], [])) $mot = 'Motivo non mostrato: citava dati che non sono nella richiesta né nell\'articolo.';   // contro le invenzioni
        $P[$id] = $Cid[$id] + ['motivo' => $mot, 'probabilita' => in_array($p['probabilita'] ?? '', ['alta', 'media', 'bassa'], true) ? $p['probabilita'] : 'media']; }
    foreach (array_slice((array)($o['domande'] ?? []), 0, 2) as $q) { $op = array_values(array_filter(array_map(fn($x) => mb_substr(trim((string)$x), 0, 60), (array)($q['opzioni'] ?? []))));
        if (trim((string)($q['testo'] ?? '')) !== '' && count($op) >= 2) $D[] = ['testo' => mb_substr((string)$q['testo'], 0, 200), 'opzioni' => array_slice($op, 0, 5)]; }
    $desc = mb_substr((string)($o['descrizione'] ?? ''), 0, 200); $aggiunte = $desc !== '' ? ia_parole_aggiunte($desc, $msg) : [];
    if ($aggiunte) $desc = '';   // descrizione proposta con parole non dette dall'utente: scartata (PR-19)
    $altri = array_slice(array_values(array_filter($C, fn($a) => !isset($P[$a['id']]))), 0, 8);   // per scegliere a mano se le proposte non vanno
    $PP = array_values($P); if (function_exists('ind_con_foto')) { $PP = ind_con_foto($az, $PP); $altri = ind_con_foto($az, $altri); }   // v335: foto di riferimento accanto ai candidati
    // «🤖 Confronta le foto» solo se c'è la foto, nessuna proposta è sicura e qualche candidato ha una foto di riferimento
    $cm = function_exists('ind_cfg') ? ind_cfg($az)['confronto'] : 'incerto';   // v336: parametro mai / se incerto / sempre
    $conf = $foto && $cm !== 'mai' && ($cm === 'sempre' || !array_filter($PP, fn($a) => $a['probabilita'] === 'alta')) && array_filter(array_merge($PP, $altri), fn($a) => !empty($a['foto'])) ? 1 : 0;
    return ['proposte' => $PP, 'indizioId' => $iid, 'confronto' => $conf, 'domande' => count($risposte) >= 2 ? [] : $D, 'nessuno' => $P ? 0 : 1, 'letto' => $letto,
        'descrizione' => $desc, 'scartato' => $aggiunte ? 'La descrizione proposta conteneva parole che non hai scritto (' . implode(', ', $aggiunte) . '): non la mostro.' : '', 'altri' => $altri,
        'chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}

/* ---------------- IA: doppioni alla creazione dell'articolo (pulsante) ---------------- */
function art_ia_doppioni(array $u, int $az, array $in): array
{
    $desc = trim((string)($in['descrizione'] ?? '')); if (mb_strlen($desc) < 3) errore('Scrivi prima la descrizione dell\'articolo.'); $desc_in = $desc;
    $cod = trim((string)($in['codice'] ?? '')); $fc = implode(' ', array_map(fn($f) => trim(($f['codice'] ?? '') . ' ' . ($f['descrizione'] ?? '')), (array)($in['fornitori'] ?? [])));
    $id = (int)($in['id'] ?? 0); $C = art_candidati($az, "$desc $cod $fc", 30, $id ? [$id => 1] : []);
    $tipi = db()->query("SELECT codice, nome FROM articoli_tipi WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine")->fetchAll(PDO::FETCH_KEY_PAIR);
    $sys = "Sei il responsabile dell'anagrafica articoli di un'impresa di lavori stradali. Stai controllando un articolo che un utente sta per creare o modificare. Per ogni articolo simile già in anagrafica (id | descrizione | unità | tipo | codice) dì se è:
- \"stesso\": è lo stesso articolo (stesso oggetto, misure, materiale e codice del produttore, anche se scritto diversamente);
- \"variante\": stesso oggetto ma misura, materiale, taglia o modello diverso;
- \"diverso\": non c'entra.
Proponi poi la descrizione dell'articolo nuovo scritta secondo la regola, l'unità di misura (una tra: " . implode(', ', ART_UM) . ") e il tipo (codice tra: " . implode(', ', array_map(fn($k, $v) => "$k = $v", array_keys($tipi), $tipi)) . ").
Rispondi SOLO con JSON: {\"giudizi\": [{\"id\": numero, \"esito\": \"stesso|variante|diverso\", \"motivo\": \"breve\"}] (solo stesso e variante), \"descrizione\": \"...\", \"um\": \"...\", \"tipo\": \"codice\", \"note\": \"eventuali dubbi\"}.\n\n" . art_regola();
    $msg = "ARTICOLO DA CREARE: $desc\nCodice: $cod\nUnità di misura: " . ($in['um'] ?? '') . "\nCodici e descrizioni dei fornitori: $fc\n\nARTICOLI SIMILI IN ANAGRAFICA:\n" . (implode("\n", array_map(fn($a) => "{$a['id']} | {$a['descrizione']} | um {$a['um']} | {$a['tipo']} | cod. {$a['codice']}", $C)) ?: 'nessuno');
    $r = ia_chiama($u, $az, 'art_doppioni', mb_substr($desc, 0, 40), $sys, [['type' => 'text', 'text' => $msg]], false, 1500);
    $o = ia_json($r['testo']); if (!$o) errore('L\'intelligenza artificiale non ha risposto in modo leggibile: riprova.');
    $Cid = array_column($C, null, 'id'); $G = [];
    foreach ((array)($o['giudizi'] ?? []) as $g) { $gid = (int)($g['id'] ?? 0); if (!isset($Cid[$gid]) || !in_array($g['esito'] ?? '', ['stesso', 'variante'], true)) continue;
        $mot = mb_substr((string)($g['motivo'] ?? ''), 0, 300); if (ia_non_nei_dati($mot, $msg, [])) $mot = 'Motivo non mostrato: citava dati che non sono negli articoli.';
        $G[] = $Cid[$gid] + ['esito' => $g['esito'], 'motivo' => $mot]; }
    usort($G, fn($a, $b) => ($a['esito'] === 'stesso' ? 0 : 1) <=> ($b['esito'] === 'stesso' ? 0 : 1));
    $desc = mb_substr((string)($o['descrizione'] ?? ''), 0, 200); $agg = $desc !== '' ? ia_parole_aggiunte($desc, "$desc_in $cod $fc " . ($in['um'] ?? '')) : [];
    return ['giudizi' => $G, 'simili' => count($C), 'descrizione' => $agg ? '' : $desc, 'scartato' => $agg ? 'La descrizione proposta aggiungeva dati che non hai scritto (' . implode(', ', $agg) . '): non la mostro.' : '', 'um' => in_array($o['um'] ?? '', ART_UM, true) ? $o['um'] : '',
        'tipo' => isset($tipi[$o['tipo'] ?? '']) ? $o['tipo'] : '', 'note' => mb_substr((string)($o['note'] ?? ''), 0, 500), 'chiamataId' => (int)$r['uso']['id'], 'costo' => $r['uso']['costo']];
}
/** Foto caricata (gestionale o app): [mime, base64], ridotta lato client; massimo 5 MB. */
function art_foto_input(): ?array
{
    $f = $_FILES['foto'] ?? null; if (!$f || ($f['error'] ?? 4) === 4) return null;
    if ($f['error'] !== 0 || $f['size'] > 5 * 1024 * 1024) errore('Foto non valida o troppo grande (massimo 5 MB).');
    $m = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); if (!in_array($m, ['image/jpeg', 'image/png', 'image/webp'], true)) errore('La foto deve essere JPG, PNG o WEBP.');
    return [$m, base64_encode((string)file_get_contents($f['tmp_name']))];
}
/** Dati del corpo: JSON o multipart (campo «dati» con JSON e «foto»). */
function art_input(): array { $j = isset($_POST['dati']) ? json_decode((string)$_POST['dati'], true) : null; return is_array($j) ? $j : input(); }

/* ---------------- API del gestionale ---------------- */
function art_ia_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'ia_info':
            richiedi(); json_out(['punti' => ia_info()]);
        case 'art_cerca':   // ricerca del programma, senza IA
            richiedi_perm('rda', 'L'); $L = art_candidati($az, (string)($_GET['q'] ?? ''), 15, [], true); json_out(['articoli' => function_exists('ind_con_foto') ? ind_con_foto($az, $L) : $L]);
        case 'art_ia_trova':
            $u = richiedi_perm('rda', 'M'); $in = art_input();
            $ris = array_values(array_filter(array_map(fn($x) => [mb_substr((string)($x['domanda'] ?? ''), 0, 200), mb_substr((string)($x['risposta'] ?? ''), 0, 100)], (array)($in['risposte'] ?? [])), fn($x) => $x[1] !== ''));
            json_out(['ok' => true] + art_ia_trova($u, $az, mb_substr((string)($in['testo'] ?? ''), 0, 300), array_slice($ris, 0, 2), art_foto_input()));
        case 'art_scelta':
            $u = richiedi_perm('rda', 'M'); $in = input(); art_scelta($u, $az, (string)($in['testo'] ?? ''), (int)($in['articoloId'] ?? 0), (int)($in['chiamataId'] ?? 0), (int)($in['indizioId'] ?? 0)); json_out(['ok' => true]);
        case 'art_ia_doppioni':
            $u = richiedi_acq('M'); json_out(['ok' => true] + art_ia_doppioni($u, $az, input()));
        case 'ia_scelta':   // scelta dopo una proposta che non passa da art_scelta (doppioni)
            $u = richiedi(); $in = input(); ia_scelta((int)($in['chiamataId'] ?? 0), $u, (string)($in['scelta'] ?? '')); json_out(['ok' => true]);
    }
}
