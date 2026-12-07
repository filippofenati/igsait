<?php
/**
 * Formazione interna dell'area sicurezza (Strade e autostrade, v205).
 *
 * - Materiale formativo: documenti della gestione documentale (allegati di tipo «documento») nella categoria
 *   Sicurezza › Formazione interna della divisione, collegati al committente (allegati_link «cliente») e con la lingua (allegati.lingua).
 *   Le schede IGSA si generano dai testi in lib/modelli/formazione_<lingua>.json; chi gestisce ne aggiunge altre caricando documenti.
 * - Test mensile da 15 minuti dall'app: 20 domande (una per argomento + le altre sugli errori), almeno 6 con immagine e al massimo 4 di base,
 *   opzioni in ordine casuale, nella lingua dell'operaio. Livello e immagine delle domande nel blocco «meta» di formazione_it.json;
 *   immagini in lib/modelli: fi_sch_<schema>.jpg (schemi ASPI ritagliati senza titolo) e fi_fig_<nome>.svg (disegni senza testo).
 *   La prova (domande scelte, ordine, risposte) è una riga di fi_test: punteggi ed errori per argomento si calcolano da lì.
 * - Azioni correttive (tabella unica azioni_correttive dalla v231, origine «formazione»; prima fi_azioni) per chi non raggiunge la sufficienza e refresh formativo: evento del calendario del personale
 *   (tipo «Verbale di formazione») con docente, verbale, foto ed esito di ciascuno (fi_refresh, fi_refresh_part), compilabile dall'app.
 */
if (!defined('PREVISTO')) exit;

const FI_LINGUE = ['it', 'ar', 'ro', 'bn', 'en', 'sq', 'fr', 'ur', 'mk'];
const FI_RTL = ['ar', 'ur'];
/** Argomenti: codice => [scheda, colore]. L'ordine è quello delle schede e del test. */
const FI_ARGOMENTI = ['dpi' => ['FI-01', '#f39200'], 'cri' => ['FI-02', '#1565c0'], 'mezzo' => ['FI-03', '#6a4c93'], 'piedi' => ['FI-04', '#c62828'], 'bandiera' => ['FI-05', '#ef6c00'],
    'posa' => ['FI-06', '#2e7d32'], 'rimozione' => ['FI-07', '#00838f'], 'protezione' => ['FI-08', '#455a64'], 'notte' => ['FI-09', '#283593'], 'galleria' => ['FI-10', '#5d4037'],
    'piste' => ['FI-11', '#ad1457'], 'banchina' => ['FI-12', '#558b2f'], 'schemi' => ['FI-13', '#0277bd'],
    'mobili' => ['FI-14', '#e65100'], 'ordine' => ['FI-15', '#6d4c41']];   // v207: cantieri mobili; cantiere in ordine (FOD, ricovero mezzi, vigilanza)
const FI_DOMANDE = 20;       // domande del test (v206: 20, con immagini e livelli)
const FI_MAX_BASE = 4;       // al massimo 4 domande di livello 1 (base) per test
const FI_MIN_IMG = 6;        // almeno 6 domande con immagine (schemi, situazioni, cartelli)
const FI_MINUTI = 15;        // tempo del test
const FI_SOGLIA_OK = 80;     // da qui: complimenti
const FI_SOGLIA_SUFF = 60;   // sotto: insufficiente (azione correttiva)
const FI_AZIONI = ['ripasso' => 'Ripasso delle schede', 'refresh' => 'Refresh formativo', 'affiancamento' => 'Affiancamento sul campo', 'richiamo' => 'Richiamo verbale', 'altro' => 'Altro'];

/* ---------------- tabelle (schema 128) ---------------- */
function fi_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('allegati', 'lingua')) $pdo->exec('ALTER TABLE allegati ADD lingua CHAR(2) NULL AFTER descrizione');   // lingua del documento (materiale formativo; vuota = tutte)
    $tipi = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'allegati' AND COLUMN_NAME = 'tipo'")->fetchColumn();
    if ($tipi && !str_contains($tipi, "'fi_refresh'")) $pdo->exec('ALTER TABLE allegati MODIFY tipo ' . substr($tipi, 0, -1) . ",'fi_refresh') NOT NULL");   // foto del refresh formativo
    $pdo->exec("CREATE TABLE IF NOT EXISTS fi_test (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, mese CHAR(7) NOT NULL, lingua CHAR(2) NOT NULL DEFAULT 'it',
        domande TEXT NOT NULL, assegnato DATETIME NOT NULL, iniziato DATETIME NULL, consegnato DATETIME NULL, risposte TEXT NULL, corrette TINYINT NULL, totale TINYINT NOT NULL, punteggio TINYINT NULL,
        UNIQUE KEY u_fit_dip_mese (dipendente_id, mese), KEY k_fit_az (azienda_id, mese),
        CONSTRAINT fk_fit_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_fit_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fi_azioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, dipendente_id INT NOT NULL, test_id INT NULL, tipo VARCHAR(14) NOT NULL DEFAULT 'refresh',
        argomenti VARCHAR(200) NOT NULL DEFAULT '', descrizione TEXT NULL, scadenza DATE NULL, stato VARCHAR(10) NOT NULL DEFAULT 'aperta', evento_id INT NULL, esito TEXT NULL,
        creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', chiuso DATETIME NULL, chiuso_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_fia_az (azienda_id, stato), KEY k_fia_dip (dipendente_id), KEY k_fia_ev (evento_id), KEY k_fia_test (test_id),
        CONSTRAINT fk_fia_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_fia_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_fia_test FOREIGN KEY (test_id) REFERENCES fi_test(id) ON DELETE SET NULL, CONSTRAINT fk_fia_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fi_refresh (evento_id INT NOT NULL PRIMARY KEY, docente_id INT NULL, argomenti VARCHAR(200) NOT NULL DEFAULT '', verbale TEXT NULL,
        compilato DATETIME NULL, compilato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_fir_doc (docente_id),
        CONSTRAINT fk_fir_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE CASCADE, CONSTRAINT fk_fir_doc FOREIGN KEY (docente_id) REFERENCES dipendenti(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fi_refresh_part (evento_id INT NOT NULL, dipendente_id INT NOT NULL, esito VARCHAR(12) NOT NULL DEFAULT '', note VARCHAR(255) NOT NULL DEFAULT '',
        PRIMARY KEY (evento_id, dipendente_id), KEY k_firp_dip (dipendente_id),
        CONSTRAINT fk_firp_ev FOREIGN KEY (evento_id) REFERENCES fi_refresh(evento_id) ON DELETE CASCADE, CONSTRAINT fk_firp_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE) $T");
    fi_domande_tabella($pdo, $T);
    // funzioni dell'app: test e materiale per caposquadra e operai; docente del refresh nessuno (si assegna dai permessi)
    $ins = $pdo->prepare('INSERT IGNORE INTO permessi_div (divisione_id, ruolo, funzione, livello) VALUES (?, ?, ?, ?)');
    foreach ($pdo->query("SELECT id FROM divisioni WHERE codice = 'strade'")->fetchAll(PDO::FETCH_COLUMN) as $ds) {
        foreach ($pdo->query('SELECT codice FROM ruoli_div WHERE divisione_id = ' . (int)$ds)->fetchAll(PDO::FETCH_COLUMN) as $r) {
            $ins->execute([$ds, $r, 'app_formazione', in_array($r, ['caposquadra', 'operaio'], true) ? 'M' : 'N']);
            $ins->execute([$ds, $r, 'app_formazione_docente', 'N']);
            $ins->execute([$ds, $r, 'str_formazione', $r === 'titolare' ? 'M' : 'N']);
        }
        fi_categoria((int)$ds, $pdo);
    }
}

/** Categoria «Formazione interna» (sotto «Sicurezza» della divisione; creata se manca). */
/** v207 (schema 129): domande modificate o aggiunte dal gestionale. Le domande del programma sono in lib/modelli/formazione_<lingua>.json;
 *  una riga con lo stesso id le sostituisce (testi, livello, immagine, attiva), una riga con id nuovo (argomento + numero da 901) le aggiunge.
 *  testi = {lingua: [domanda, giusta, errata, errata, spiegazione]}: le lingue presenti sono quelle in cui la domanda si può proporre. */
function fi_domande_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS fi_domande (id VARCHAR(20) NOT NULL PRIMARY KEY, argomento VARCHAR(20) NOT NULL, livello TINYINT NOT NULL DEFAULT 2, img VARCHAR(50) NOT NULL DEFAULT '',
        attiva TINYINT(1) NOT NULL DEFAULT 1, testi MEDIUMTEXT NULL, modificato DATETIME NOT NULL, modificato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_fid_arg (argomento),
        CONSTRAINT ck_fid_liv CHECK (livello BETWEEN 1 AND 3), CONSTRAINT ck_fid_testi CHECK (testi IS NULL OR JSON_VALID(testi))) $T");
}

function fi_categoria(int $div, ?PDO $pdo = null): int
{
    $pdo ??= db();
    $st = $pdo->prepare("SELECT c.id FROM doc_categorie c JOIN doc_categorie p ON p.id = c.padre_id WHERE c.divisione_id = ? AND c.nome = 'Formazione interna' AND p.nome = 'Sicurezza' AND p.padre_id IS NULL ORDER BY c.id LIMIT 1");
    $st->execute([$div]); if ($id = (int)$st->fetchColumn()) return $id;
    $st = $pdo->prepare("SELECT id FROM doc_categorie WHERE divisione_id = ? AND nome = 'Sicurezza' AND padre_id IS NULL AND ambito = 'archivio' ORDER BY id LIMIT 1"); $st->execute([$div]); $padre = (int)$st->fetchColumn();
    if (!$padre) { $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES ('Sicurezza', NULL, 2, ?, 'archivio')")->execute([$div]); $padre = (int)$pdo->lastInsertId(); }
    $ord = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) + 1 FROM doc_categorie WHERE padre_id = $padre")->fetchColumn();
    $pdo->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, divisione_id, ambito) VALUES ('Formazione interna', ?, ?, ?, 'archivio')")->execute([$padre, $ord, $div]);
    return (int)$pdo->lastInsertId();
}
/** Categorie del materiale: «Formazione interna» e le sue sottocategorie. */
function fi_categorie(int $div): array
{
    $root = fi_categoria($div); $C = [$root]; $nuove = [$root];
    for ($i = 0; $nuove && $i < 3; $i++) { $nuove = db()->query('SELECT id FROM doc_categorie WHERE padre_id IN (' . implode(',', $nuove) . ')')->fetchAll(PDO::FETCH_COLUMN); $C = array_merge($C, array_map('intval', $nuove)); }
    return $C;
}
function fi_div_strade(int $az): int
{
    return (int)db()->query("SELECT id FROM divisioni WHERE codice = 'strade' ORDER BY id LIMIT 1")->fetchColumn();
}

/* ---------------- testi (schede, domande, interfaccia) ---------------- */
function fi_testi(string $l): array
{
    static $c = [];
    if (!in_array($l, FI_LINGUE, true)) $l = 'it';
    if (isset($c[$l])) return $c[$l];
    $it = $c['it'] ??= json_decode((string)file_get_contents(__DIR__ . '/modelli/formazione_it.json'), true) ?: [];
    if ($l === 'it') return $it;
    $f = __DIR__ . "/modelli/formazione_$l.json";
    $x = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    // ciò che manca resta in italiano
    foreach (['ui', 'argomenti', 'schede', 'domande'] as $k) $x[$k] = ($x[$k] ?? []) + ($it[$k] ?? []);
    $x['lingua'] = $l; $x['rtl'] = in_array($l, FI_RTL, true);
    return $c[$l] = $x;
}
function fi_lingue_elenco(): array
{
    return array_map(fn($l) => ['codice' => $l, 'nome' => fi_testi($l)['nome'] ?? $l, 'rtl' => in_array($l, FI_RTL, true) ? 1 : 0], FI_LINGUE);
}
/** Lingua del materiale e del test per il dipendente: quella della cittadinanza se c'è tra le lingue della formazione, altrimenti italiano. */
function fi_lingua_dip(array $d): string
{
    if (empty($d['cittadinanza_id'])) return 'it';
    $st = db()->prepare('SELECT lingua FROM cittadinanze_lingue WHERE cittadinanza_id = ?'); $st->execute([(int)$d['cittadinanza_id']]); $l = (string)$st->fetchColumn();
    return in_array($l, FI_LINGUE, true) ? $l : ($l !== '' && $l !== 'it' ? 'en' : 'it');
}
/** Testi di una lingua così come sono nel file (senza il ripiego sull'italiano). */
function fi_file_lingua(string $l): array
{
    static $c = [];
    return $c[$l] ??= (is_file($f = __DIR__ . "/modelli/formazione_$l.json") ? (json_decode((string)file_get_contents($f), true) ?: []) : []);
}
/** Banca delle domande: quelle del programma con le modifiche e le aggiunte del gestionale.
 *  id => [arg, liv, img, attiva, t => [lingua => 5 testi], stato => programma|modificata|nuova, modificato, modificatoDa]. */
function fi_banca(bool $rileggi = false): array
{
    static $B = null; if ($B !== null && !$rileggi) return $B;
    $B = []; $M = fi_file_lingua('it')['meta'] ?? [];
    foreach (fi_file_lingua('it')['domande'] ?? [] as $id => $x) {
        $t = ['it' => $x]; foreach (FI_LINGUE as $l) if ($l !== 'it' && isset(fi_file_lingua($l)['domande'][$id])) $t[$l] = fi_file_lingua($l)['domande'][$id];
        $B[$id] = ['arg' => fi_argomento($id), 'liv' => (int)($M[$id][0] ?? 1), 'img' => (string)($M[$id][1] ?? ''), 'attiva' => 1, 't' => $t, 'stato' => 'programma', 'modificato' => null, 'modificatoDa' => ''];
    }
    if (tabella_esiste('fi_domande')) foreach (db()->query('SELECT * FROM fi_domande') as $r) {
        $t = json_decode((string)$r['testi'], true) ?: [];
        $B[$r['id']] = ['arg' => $r['argomento'], 'liv' => (int)$r['livello'], 'img' => $r['img'], 'attiva' => (int)$r['attiva'], 't' => $t ?: ($B[$r['id']]['t'] ?? []),
            'stato' => isset($B[$r['id']]) ? 'modificata' : 'nuova', 'modificato' => $r['modificato'], 'modificatoDa' => $r['modificato_da']];
    }
    return $B;
}
/** Testi di una domanda nella lingua; se la lingua manca, in italiano (per il gestionale e per chi ha cambiato lingua). */
function fi_dom(string $id, string $l): array { $q = fi_banca()[$id]['t'] ?? []; return $q[$l] ?? $q['it'] ?? ['?', '?', '?', '?', '']; }
/** Domande che si possono proporre in una lingua: attive e tradotte in quella lingua. */
function fi_disponibili(string $l): array { return array_keys(array_filter(fi_banca(), fn($q) => $q['attiva'] && isset($q['t'][$l]) && isset(FI_ARGOMENTI[$q['arg']]))); }
/** Salva una domanda dal gestionale (modifica di una del programma o domanda nuova).
 *  $in: id ('' = nuova), argomento, livello, img, attiva, testi {lingua: [5]}, traduzioniValide (se l'italiano cambia e non è spuntato, le traduzioni non riscritte decadono). */
function fi_domanda_salva(array $in, string $chi): string
{
    $B = fi_banca(); $id = (string)($in['id'] ?? ''); $vecchia = $id !== '' ? ($B[$id] ?? null) : null;
    if ($id !== '' && !$vecchia) errore('Domanda non trovata.', 404);
    $arg = (string)($in['argomento'] ?? ($vecchia['arg'] ?? '')); if (!isset(FI_ARGOMENTI[$arg])) errore('Argomento non valido.');
    if ($vecchia && $vecchia['arg'] !== $arg) errore("L'argomento di una domanda esistente non si cambia: creane una nuova.");
    $liv = max(1, min(3, (int)($in['livello'] ?? 2))); $img = (string)($in['img'] ?? ''); if ($img !== '' && !fi_img_file($img)) errore('Immagine non valida.');
    $pulisci = fn($x) => array_map(fn($v) => trim(mb_substr((string)$v, 0, 600)), array_pad(array_slice(array_values((array)$x), 0, 5), 5, ''));
    $T = [];
    foreach ((array)($in['testi'] ?? []) as $l => $x) { if (!in_array($l, FI_LINGUE, true)) continue; $x = $pulisci($x); if ($x[0] === '' && $x[1] === '') continue;
        foreach ([0 => 'la domanda', 1 => 'la risposta giusta', 2 => 'la prima risposta sbagliata', 3 => 'la seconda risposta sbagliata'] as $k => $n) if ($x[$k] === '') errore('Manca ' . $n . ' in ' . (fi_testi($l)['nome'] ?? $l) . '.');
        $T[$l] = $x; }
    if (!isset($T['it'])) errore('Il testo in italiano è obbligatorio.');
    // italiano cambiato: le traduzioni rimaste uguali a prima non valgono più (salvo conferma)
    if ($vecchia && ($vecchia['t']['it'] ?? null) !== $T['it'] && empty($in['traduzioniValide']))
        foreach ($T as $l => $x) if ($l !== 'it' && ($vecchia['t'][$l] ?? null) === $x) unset($T[$l]);
    if ($id === '') { $n = 900; foreach (array_keys($B) as $k) if (fi_argomento($k) === $arg && preg_match('/(\d+)$/', $k, $m) && (int)$m[1] > $n) $n = (int)$m[1]; $id = $arg . ($n + 1); }
    db()->prepare('INSERT INTO fi_domande (id, argomento, livello, img, attiva, testi, modificato, modificato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE livello = VALUES(livello), img = VALUES(img), attiva = VALUES(attiva), testi = VALUES(testi), modificato = VALUES(modificato), modificato_da = VALUES(modificato_da)')
        ->execute([$id, $arg, $liv, $img, empty($in['attiva']) ? 0 : 1, json_encode($T, JSON_UNESCAPED_UNICODE), $chi]);
    fi_banca(true); return $id;
}
/** Una domanda del programma torna com'era (si cancella la modifica); una domanda nuova si cancella solo se mai usata in un test, altrimenti si disattiva. */
function fi_domanda_ripristina(string $id): string
{
    $B = fi_banca(); if (!isset($B[$id]) || $B[$id]['stato'] === 'programma') errore('Niente da ripristinare.');
    if ($B[$id]['stato'] === 'nuova' && db()->query('SELECT 1 FROM fi_test WHERE domande LIKE ' . db()->quote('%"' . $id . '"%') . ' LIMIT 1')->fetchColumn()) {
        db()->prepare('UPDATE fi_domande SET attiva = 0, modificato = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]); fi_banca(true); return 'disattivata';
    }
    db()->prepare('DELETE FROM fi_domande WHERE id = ?')->execute([$id]); fi_banca(true); return $B[$id]['stato'] === 'nuova' ? 'eliminata' : 'ripristinata';
}
/** Proposta di traduzione automatica (Claude, chiave nelle impostazioni). Restituisce {lingua: [5]} per le lingue chieste. */
function fi_traduci(array $it, array $lingue): array
{
    $k = posta_decifra(impostazione('fi_ai_chiave', '')); if ($k === '') errore('Traduzione automatica non configurata: inserisci la chiave nella banca delle domande.');
    $lingue = array_values(array_intersect($lingue, FI_LINGUE)); $lingue = array_values(array_diff($lingue, ['it'])); if (!$lingue) return [];
    $nomi = []; foreach ($lingue as $l) $nomi[$l] = fi_testi($l)['nome'] ?? $l;
    $prompt = "Traduci dall'italiano questa domanda di un test di sicurezza per operai che lavorano su strada e in autostrada (cantieri, segnaletica, sbandieramento). "
        . "Lingue: " . json_encode($nomi, JSON_UNESCAPED_UNICODE) . ". Frasi semplici e brevi, termini tecnici chiari, sigle e numeri invariati (CRI, DPI, fig. II 398, km/h, metri). "
        . "Elementi: [domanda, risposta giusta, risposta sbagliata, risposta sbagliata, spiegazione]. Rispondi SOLO con JSON {codice_lingua: [5 stringhe]}.

" . json_encode(array_values($it), JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => ['x-api-key: ' . $k, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['model' => impostazione('fi_ai_modello', 'claude-sonnet-4-5'), 'max_tokens' => 4000, 'messages' => [['role' => 'user', 'content' => $prompt]]], JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false || $code !== 200) errore('Traduzione non riuscita (' . ($err ?: "HTTP $code") . ').');
    $txt = (string)(json_decode($r, true)['content'][0]['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
    $J = json_decode($txt, true); if (!is_array($J)) errore('Traduzione non riuscita: risposta non leggibile.');
    $O = []; foreach ($lingue as $l) if (isset($J[$l]) && is_array($J[$l]) && count($J[$l]) >= 4) $O[$l] = array_map('strval', array_pad(array_slice(array_values($J[$l]), 0, 5), 5, ''));
    return $O;
}
/** Livello (1 base, 2 pratica, 3 complessa) e immagine di una domanda. */
function fi_meta(string $id): array { $q = fi_banca()[$id] ?? null; return ['liv' => (int)($q['liv'] ?? 1), 'img' => (string)($q['img'] ?? '')]; }
/** File dell'immagine di una domanda: sch:<schema> → fi_sch_<schema>.jpg, fig:<nome> → fi_fig_<nome>.svg. */
function fi_img_file(string $ref): ?array
{
    if (!preg_match('/^(sch|fig):([A-Za-z0-9_]{1,40})$/', $ref, $m)) return null;
    $f = __DIR__ . '/modelli/' . ($m[1] === 'sch' ? "fi_sch_{$m[2]}.jpg" : "fi_fig_{$m[2]}.svg");
    return is_file($f) ? [$f, $m[1] === 'sch' ? 'image/jpeg' : 'image/svg+xml'] : null;
}
/** Immagini disponibili per le domande (riferimenti sch:/fig:). */
function fi_immagini(): array
{
    $R = []; foreach (glob(__DIR__ . '/modelli/fi_{sch,fig}_*.{jpg,svg}', GLOB_BRACE) ?: [] as $f) if (preg_match('/fi_(sch|fig)_([A-Za-z0-9_]+)\.(jpg|svg)$/', $f, $m)) $R[] = $m[1] . ':' . $m[2];
    sort($R); return $R;
}
/** Immagine come data URI (app: funziona anche senza altre chiamate). */
function fi_img_uri(string $ref): string { $x = $ref !== '' ? fi_img_file($ref) : null; return $x ? 'data:' . $x[1] . ';base64,' . base64_encode((string)file_get_contents($x[0])) : ''; }
function fi_argomento(string $idDomanda): string { return preg_replace('/\d+$/', '', $idDomanda); }
function fi_esito(?int $p): string { return $p === null ? '' : ($p >= FI_SOGLIA_OK ? 'ottimo' : ($p >= FI_SOGLIA_SUFF ? 'sufficiente' : 'insufficiente')); }

/* ---------------- scheda HTML (materiale IGSA) ---------------- */
function fi_icona(string $a, int $px = 96): string
{
    $s = [
        'dpi' => '<path d="M30 14h12l8 10 8-10h12l14 18-10 10v44H26V42L16 32z" fill="#ff8f00"/><rect x="26" y="56" width="48" height="7" fill="#fff59d"/><rect x="26" y="70" width="48" height="7" fill="#fff59d"/><path d="M50 24v62" stroke="#e65100" stroke-width="3"/>',
        'cri' => '<rect x="34" y="30" width="32" height="56" rx="6" fill="#1565c0"/><rect x="40" y="38" width="20" height="14" rx="2" fill="#bbdefb"/><circle cx="44" cy="64" r="3" fill="#fff"/><circle cx="56" cy="64" r="3" fill="#fff"/><circle cx="44" cy="74" r="3" fill="#fff"/><circle cx="56" cy="74" r="3" fill="#fff"/><path d="M58 30V10" stroke="#0d47a1" stroke-width="5" stroke-linecap="round"/><path d="M70 20q8 10 0 20M76 14q14 16 0 32" stroke="#1565c0" stroke-width="4" fill="none" stroke-linecap="round"/>',
        'mezzo' => '<rect x="10" y="38" width="52" height="32" rx="3" fill="#6a4c93"/><path d="M62 46h16l10 12v12H62z" fill="#8e6cc0"/><rect x="66" y="50" width="12" height="8" fill="#e1d5f5"/><circle cx="26" cy="74" r="8" fill="#333"/><circle cx="74" cy="74" r="8" fill="#333"/><rect x="30" y="28" width="12" height="10" rx="2" fill="#ffb300"/><path d="M22 24l6 5M50 24l-6 5M36 18v8" stroke="#ffb300" stroke-width="3" stroke-linecap="round"/>',
        'piedi' => '<circle cx="48" cy="18" r="8" fill="#c62828"/><path d="M48 28l-6 24 10 12-4 22M42 52l-12 20M46 34l-14 10M50 34l14 8" stroke="#c62828" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M66 66h22m-8-7 8 7-8 7" stroke="#333" stroke-width="4" fill="none" stroke-linecap="round"/>',
        'bandiera' => '<path d="M30 10v80" stroke="#5d4037" stroke-width="6" stroke-linecap="round"/><path d="M33 14q20-8 36 2t26 0v32q-12 8-26 0t-36 2z" fill="#ff6d00"/>',
        'posa' => '<path d="M38 86l12-70 12 70z" fill="#ff6d00"/><path d="M42 64h16M45 46h10" stroke="#fff" stroke-width="7"/><rect x="28" y="84" width="44" height="6" rx="2" fill="#333"/><path d="M70 20l18 30H52z" fill="#fff" stroke="#c62828" stroke-width="5" stroke-linejoin="round"/>',
        'rimozione' => '<rect x="34" y="40" width="52" height="30" rx="3" fill="#00838f"/><path d="M34 48H18L10 60v10h24z" fill="#26a69a"/><circle cx="24" cy="74" r="8" fill="#333"/><circle cx="72" cy="74" r="8" fill="#333"/><path d="M84 22H50m8-8-8 8 8 8" stroke="#00838f" stroke-width="5" fill="none" stroke-linecap="round"/><circle cx="90" cy="60" r="5" fill="#ffb300"/>',
        'protezione' => '<path d="M50 8l32 12v24c0 22-14 36-32 46C32 80 18 66 18 44V20z" fill="#455a64"/><path d="M36 48l10 10 20-22" stroke="#fff" stroke-width="7" fill="none" stroke-linecap="round" stroke-linejoin="round"/>',
        'notte' => '<path d="M60 12a34 34 0 1 0 28 52A28 28 0 0 1 60 12z" fill="#283593"/><circle cx="72" cy="30" r="3" fill="#fff59d"/><circle cx="84" cy="44" r="2" fill="#fff59d"/><rect x="20" y="64" width="16" height="22" rx="3" fill="#ffb300"/><path d="M28 56v-6M16 60l-4-4M40 60l4-4" stroke="#ffb300" stroke-width="3" stroke-linecap="round"/>',
        'galleria' => '<path d="M8 88V50a42 42 0 0 1 84 0v38H72V54a22 22 0 0 0-44 0v34z" fill="#5d4037"/><path d="M28 88V54a22 22 0 0 1 44 0v34" fill="#212121"/><path d="M50 88V70" stroke="#ffeb3b" stroke-width="3" stroke-dasharray="5 4"/>',
        'piste' => '<rect x="10" y="30" width="22" height="58" rx="2" fill="#ad1457"/><rect x="14" y="38" width="14" height="12" fill="#f8bbd0"/><path d="M32 52h58" stroke="#c62828" stroke-width="8"/><path d="M40 52h8M58 52h8M76 52h8" stroke="#fff" stroke-width="8"/><circle cx="21" cy="22" r="7" fill="#43a047"/>',
        'schemi' => '<rect x="8" y="14" width="84" height="72" rx="4" fill="#e3f2fd" stroke="#0277bd" stroke-width="4"/><path d="M8 40h84M8 62h84" stroke="#90a4ae" stroke-width="3" stroke-dasharray="8 6"/><path d="M84 30L40 52H14" stroke="#ff6d00" stroke-width="5" fill="none"/><circle cx="72" cy="36" r="4" fill="#ff6d00"/><circle cx="58" cy="43" r="4" fill="#ff6d00"/><circle cx="44" cy="50" r="4" fill="#ff6d00"/><circle cx="84" cy="28" r="7" fill="#1565c0"/><path d="M81 25l6 6M86 25v6h-5" stroke="#fff" stroke-width="2" fill="none"/>',
        'banchina' => '<path d="M6 88h88" stroke="#5d4037" stroke-width="5"/><path d="M14 88q2-18-4-30M24 88q0-22 8-34M34 88q-2-16-8-26M74 88q2-20 10-30M84 88q-2-14-6-22" stroke="#558b2f" stroke-width="4" fill="none" stroke-linecap="round"/><circle cx="56" cy="60" r="16" fill="none" stroke="#333" stroke-width="5"/><path d="M42 52l28 16M42 68l28-16" stroke="#9e9e9e" stroke-width="4"/>',
        'mobili' => '<rect x="4" y="40" width="40" height="30" rx="3" fill="#e65100"/><rect x="50" y="40" width="40" height="30" rx="3" fill="#ff9800"/><circle cx="14" cy="74" r="7" fill="#333"/><circle cx="36" cy="74" r="7" fill="#333"/><circle cx="60" cy="74" r="7" fill="#333"/><circle cx="82" cy="74" r="7" fill="#333"/><path d="M58 46l12 12 12-12" stroke="#fff" stroke-width="5" fill="none"/><circle cx="24" cy="32" r="5" fill="#ffeb3b"/><circle cx="70" cy="32" r="5" fill="#ffeb3b"/>',
        'ordine' => '<path d="M20 36h60l-6 54H26z" fill="#6d4c41"/><rect x="14" y="26" width="72" height="10" rx="3" fill="#8d6e63"/><path d="M40 26v-8h20v8" stroke="#8d6e63" stroke-width="5" fill="none"/><path d="M36 50l6 30M50 50v30M64 50l-6 30" stroke="#d7ccc8" stroke-width="4"/>',
    ];
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="' . $px . '" height="' . $px . '" aria-hidden="true">' . ($s[$a] ?? '') . '</svg>';
}
/** Scheda di sintesi in una lingua: pagina HTML autonoma (si apre nel gestionale, nell'app anche senza rete, si stampa). */
function fi_scheda_html(string $codice, string $l, string $committente = ''): string
{
    $T = fi_testi($l); $S = $T['schede'][$codice] ?? null; if (!$S) return '';
    $a = (string)array_search($codice, array_map(fn($x) => $x[0], FI_ARGOMENTI), true); $col = FI_ARGOMENTI[$a][1] ?? '#f39200';
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); $u = $T['ui']; $rtl = in_array($l, FI_RTL, true);
    $li = fn($L, $ok) => implode('', array_map(fn($x) => '<li><span class="b ' . ($ok ? 'si' : 'no') . '">' . ($ok ? '✔' : '✖') . '</span><span>' . $h($x) . '</span></li>', (array)$L));
    $num = implode('', array_map(fn($n) => '<div class="n"><b dir="ltr">' . $h($n[0]) . '</b><span>' . $h($n[1]) . '</span></div>', (array)($S['n'] ?? [])));
    return '<!DOCTYPE html><html lang="' . $h($l) . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($codice . ' ' . $S['t']) . '</title><style>
*{box-sizing:border-box}body{margin:0;font-family:"Segoe UI",Roboto,"Noto Sans","Noto Sans Arabic","Noto Sans Bengali","Noto Nastaliq Urdu",Arial,sans-serif;background:#f2f2f2;color:#1a1a1a}
.p{max-width:760px;margin:0 auto;background:#fff;min-height:100vh}.h{background:' . $col . ';color:#fff;display:flex;gap:14px;align-items:center;padding:16px 18px}
.h .ic{background:#fff;border-radius:18px;padding:6px;flex:0 0 auto}.h small{display:block;font-size:13px;opacity:.9;letter-spacing:.5px}.h h1{margin:2px 0;font-size:28px;line-height:1.15}.h p{margin:0;font-size:15px;opacity:.95}
.c{padding:14px 18px}h2{font-size:17px;margin:14px 0 8px;display:flex;align-items:center;gap:8px}h2.si{color:#1b5e20}h2.no{color:#b71c1c}
ul{list-style:none;margin:0;padding:0}li{display:flex;gap:10px;align-items:flex-start;padding:9px 10px;margin:6px 0;border-radius:10px;font-size:18px;line-height:1.3}
ul.si li{background:#e8f5e9}ul.no li{background:#ffebee}.b{flex:0 0 30px;height:30px;border-radius:50%;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700}.b.si{background:#2e7d32}.b.no{background:#c62828}
.ns{display:flex;flex-wrap:wrap;gap:10px;margin-top:6px}.n{flex:1 1 150px;border:3px solid ' . $col . ';border-radius:12px;padding:8px 10px;text-align:center}.n b{display:block;font-size:26px;color:' . $col . '}.n span{font-size:14px}
.f{margin:16px 0 6px;padding:14px;border-radius:12px;background:#fff8e1;border-inline-start:8px solid ' . $col . ';font-size:20px;font-weight:700}
.e{display:flex;gap:10px;align-items:center;background:#b71c1c;color:#fff;padding:12px 18px;font-size:15px}.e b{font-size:30px;background:#fff;color:#b71c1c;border-radius:10px;padding:2px 10px}
.z{padding:10px 18px 16px;font-size:12px;color:#666}@media print{body{background:#fff}.p{min-height:0}li,.n,.f{break-inside:avoid}}
</style></head><body><div class="p"><div class="h"><div class="ic">' . fi_icona($a, 84) . '</div><div><small>' . $h($u['scheda'] . ' ' . $codice . ($committente !== '' ? ' · ' . $committente : '')) . '</small><h1>' . $h($S['t']) . '</h1><p>' . $h($S['st']) . '</p></div></div>
<div class="c"><h2 class="si">✔ ' . $h($u['fai']) . '</h2><ul class="si">' . $li($S['si'], true) . '</ul><h2 class="no">✖ ' . $h($u['mai']) . '</h2><ul class="no">' . $li($S['no'], false) . '</ul>
' . ($num ? '<h2>🔢 ' . $h($u['numeri']) . '</h2><div class="ns">' . $num . '</div>' : '') . '<div class="f">' . $h($S['f']) . '</div></div>
<div class="e"><b>112</b><span>' . $h($u['nue']) . '<br>📻 ' . $h($u['salaRadio']) . '</span></div><div class="z">' . $h($u['nota']) . '</div></div></body></html>';
}

/** Genera (o aggiorna) le schede IGSA come documenti della gestione documentale: una per scheda, lingua e committente. */
function fi_genera(int $az, array $committenti, array $lingue, string $chi): array
{
    $div = fi_div_strade($az); if (!$div) errore('Manca la divisione Strade e autostrade.');
    $cat = fi_categoria($div); $n = ['creati' => 0, 'aggiornati' => 0];
    $lingue = array_values(array_intersect(FI_LINGUE, $lingue)) ?: FI_LINGUE;
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir) && !@mkdir($dir, 0750, true)) errore('Impossibile salvare i file sul server.', 500);
    $pdo = db();
    foreach ($committenti as $cli) {
        $st = $pdo->prepare('SELECT ragione_sociale FROM clienti WHERE id = ? AND azienda_id = ?'); $st->execute([(int)$cli, $az]); $nome = $st->fetchColumn(); if ($nome === false) continue;
        foreach (FI_ARGOMENTI as [$cod]) foreach ($lingue as $l) {
            $T = fi_testi($l); $html = fi_scheda_html($cod, $l, (string)$nome); if ($html === '') continue;
            $titolo = $cod . ' · ' . ($T['schede'][$cod]['t'] ?? '');
            $file = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', $cod . ' ' . (fi_testi('it')['schede'][$cod]['t'] ?? '') . ' (' . strtoupper($l) . ').html'), 0, 200);
            $q = $pdo->prepare("SELECT a.id, a.file FROM allegati a JOIN allegati_link k ON k.allegato_id = a.id AND k.oggetto = 'cliente' AND k.ref_id = ? WHERE a.tipo = 'documento' AND a.azienda_id = ? AND a.categoria_id = ? AND a.lingua = ? AND a.descrizione LIKE ? LIMIT 1");
            $q->execute([(int)$cli, $az, $cat, $l, $cod . ' · %']); $x = $q->fetch();
            if ($x) { file_put_contents(cartella_allegati() . '/' . $x['file'], $html);
                $pdo->prepare('UPDATE allegati SET nome = ?, descrizione = ?, dimensione = ?, data_doc = CURDATE(), caricato = UTC_TIMESTAMP(), caricato_da = ? WHERE id = ?')->execute([$file, mb_substr($titolo, 0, 255), strlen($html), $chi, $x['id']]); $n['aggiornati']++; continue; }
            $f = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; file_put_contents(cartella_allegati() . '/' . $f, $html);
            $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, descrizione, lingua, data_doc, azienda_id, divisione_id, creato_da) VALUES ('documento', 0, ?, ?, 'text/html', ?, ?, ?, ?, ?, CURDATE(), ?, ?, ?)")
                ->execute([$file, $f, strlen($html), $chi, $cat, mb_substr($titolo, 0, 255), $l, $az, $div, $chi]);
            $pdo->prepare("INSERT INTO allegati_link (allegato_id, oggetto, ref_id) VALUES (?, 'cliente', ?)")->execute([(int)$pdo->lastInsertId(), (int)$cli]);
            $n['creati']++;
        }
    }
    $x = fi_genera_doc($az, $committenti, $lingue, $chi); $n['creati'] += $x['creati']; $n['aggiornati'] += $x['aggiornati'];
    return $n;
}

/* ---------------- documenti ASPI allegati: originali in italiano e traduzioni (v206) ---------------- */
/** Documenti tradotti o sintetizzati: codice => in italiano c'è anche l'HTML (sintesi) o solo l'originale. */
const FI_DOC_SINTESI = ['DI-2019', 'ASPI-HSE'];
function fi_doc_testi(string $l): array
{
    static $c = [];
    if (!in_array($l, FI_LINGUE, true)) $l = 'it';
    if (isset($c[$l])) return $c[$l];
    $it = $c['it'] ??= json_decode((string)file_get_contents(__DIR__ . '/modelli/formazione_doc_it.json'), true) ?: [];
    if ($l === 'it') return $it;
    $f = __DIR__ . "/modelli/formazione_doc_$l.json";
    $x = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    $x['ui'] = ($x['ui'] ?? []) + ($it['ui'] ?? []); $x['docs'] = $x['docs'] ?? []; $x['cri'] = $it['cri'] ?? [];
    return $c[$l] = $x;
}
/** Documento tradotto (o sintesi) come pagina HTML autonoma nello stile delle schede. */
function fi_doc_html(string $cod, string $l, string $committente = ''): string
{
    $T = fi_doc_testi($l); $D = $T['docs'][$cod] ?? null; if (!$D) return '';
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); $u = $T['ui']; $rtl = in_array($l, FI_RTL, true); $sint = in_array($cod, FI_DOC_SINTESI, true);
    $b = '';
    foreach ($D['b'] as [$k, $v]) {
        if ($k === 'h') $b .= '<h2>' . $h($v) . '</h2>';
        elseif ($k === 'p') $b .= '<p>' . $h($v) . '</p>';
        elseif ($k === 'nota') $b .= '<p class="nt">⚠️ ' . $h($v) . '</p>';
        elseif ($k === 'li' || $k === 'ol') { $t = $k === 'ol' ? 'ol' : 'ul'; $b .= "<$t>" . implode('', array_map(fn($x) => '<li>' . $h($x) . '</li>', (array)$v)) . "</$t>"; }
        elseif ($k === 'img') { $src = fi_img_uri((string)$v); if ($src) $b .= '<img src="' . $src . '" alt="">'; }
        elseif ($k === 'tab' && $v === 'cri') {
            $col = $u['cricol'] ?? $T['cri']['col']; $b .= '<div class="tw"><table dir="ltr"><tr>' . implode('', array_map(fn($c) => '<th>' . $h($c) . '</th>', $col)) . '</tr>';
            foreach ($T['cri']['righe'] as $r) $b .= '<tr' . ($r[0] === '3' ? ' class="t3"' : '') . '>' . implode('', array_map(fn($c) => '<td>' . $h($c) . '</td>', $r)) . '</tr>';
            $b .= '</table></div>';
        }
    }
    return '<!DOCTYPE html><html lang="' . $h($l) . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($D['t']) . '</title><style>
*{box-sizing:border-box}body{margin:0;font-family:"Segoe UI",Roboto,"Noto Sans","Noto Sans Arabic","Noto Sans Bengali","Noto Nastaliq Urdu",Arial,sans-serif;background:#f2f2f2;color:#1a1a1a}
.p{max-width:820px;margin:0 auto;background:#fff;min-height:100vh}.h{background:#123a4a;color:#fff;padding:16px 18px;border-bottom:6px solid #f39200}.h small{display:block;font-size:13px;opacity:.85}.h h1{margin:4px 0;font-size:25px;line-height:1.2}.h p{margin:0;font-size:15px;opacity:.95}
.c{padding:10px 18px 18px;font-size:17px;line-height:1.45}h2{font-size:18px;margin:18px 0 6px;color:#123a4a;border-bottom:2px solid #f39200;padding-bottom:3px}p{margin:8px 0}ul,ol{margin:6px 0;padding-inline-start:24px}li{margin:5px 0}
.nt{background:#fff8e1;border-inline-start:6px solid #f39200;padding:8px 10px;border-radius:6px}img{display:block;max-width:100%;margin:10px 0;border:1px solid #ddd;border-radius:6px}
.tw{overflow-x:auto}table{border-collapse:collapse;font-size:14px;width:100%}th,td{border:1px solid #ccc;padding:4px 6px;text-align:left;white-space:nowrap}th{background:#123a4a;color:#fff}tr.t3 td{background:#fff3e0;font-weight:600}
.z{padding:10px 18px 16px;font-size:12px;color:#666;border-top:1px solid #eee}@media print{body{background:#fff}.p{min-height:0}}
</style></head><body><div class="p"><div class="h"><small>' . $h(($u['doc'] ?? '') . ' ' . $cod . ($committente !== '' ? ' · ' . $committente : '')) . '</small><h1>' . $h($D['t']) . '</h1><p>' . $h($D['st']) . '</p></div>
<div class="c">' . $b . '</div><div class="z">' . $h($sint ? $u['sintesi'] : $u['trad']) . '</div></div></body></html>';
}
/** Salva (o aggiorna) un documento della formazione per committente, codice e lingua: descrizione «<codice> · <titolo>». */
function fi_doc_salva(int $az, int $div, int $cat, int $cli, string $cod, string $lingua, string $titolo, string $nome, string $mime, string $dati, string $chi): string
{
    $pdo = db();
    $q = $pdo->prepare("SELECT a.id, a.file FROM allegati a JOIN allegati_link k ON k.allegato_id = a.id AND k.oggetto = 'cliente' AND k.ref_id = ? WHERE a.tipo = 'documento' AND a.azienda_id = ? AND a.categoria_id = ? AND a.lingua = ? AND a.descrizione LIKE ? AND a.mime = ? LIMIT 1");
    $q->execute([$cli, $az, $cat, $lingua, $cod . ' · %', $mime]); $x = $q->fetch();
    $desc = mb_substr($cod . ' · ' . $titolo, 0, 255); $nome = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', $nome), 0, 200);
    if ($x) { file_put_contents(cartella_allegati() . '/' . $x['file'], $dati);
        $pdo->prepare('UPDATE allegati SET nome = ?, descrizione = ?, dimensione = ?, data_doc = CURDATE(), caricato = UTC_TIMESTAMP(), caricato_da = ? WHERE id = ?')->execute([$nome, $desc, strlen($dati), $chi, $x['id']]); return 'aggiornati'; }
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir) && !@mkdir($dir, 0750, true)) errore('Impossibile salvare i file sul server.', 500);
    $f = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; file_put_contents(cartella_allegati() . '/' . $f, $dati);
    $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, descrizione, lingua, data_doc, azienda_id, divisione_id, creato_da) VALUES ('documento', 0, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, ?, ?)")
        ->execute([$nome, $f, $mime, strlen($dati), $chi, $cat, $desc, $lingua, $az, $div, $chi]);
    $pdo->prepare("INSERT INTO allegati_link (allegato_id, oggetto, ref_id) VALUES (?, 'cliente', ?)")->execute([(int)$pdo->lastInsertId(), $cli]);
    return 'creati';
}
/** Traduzioni (e sintesi) dei documenti ASPI per i committenti scelti. In italiano solo le sintesi: per gli altri vale l'originale. */
function fi_genera_doc(int $az, array $committenti, array $lingue, string $chi): array
{
    $div = fi_div_strade($az); if (!$div) errore('Manca la divisione Strade e autostrade.');
    $cat = fi_categoria($div); $n = ['creati' => 0, 'aggiornati' => 0]; $lingue = array_values(array_intersect(FI_LINGUE, $lingue)) ?: FI_LINGUE;
    foreach ($committenti as $cli) {
        $st = db()->prepare('SELECT ragione_sociale FROM clienti WHERE id = ? AND azienda_id = ?'); $st->execute([(int)$cli, $az]); $nome = $st->fetchColumn(); if ($nome === false) continue;
        // i documenti del committente solo dove ne sono caricati gli originali (DI 2019 vale per tutti, lo standard HSE va con i documenti ASPI)
        $q = db()->prepare("SELECT DISTINCT SUBSTRING_INDEX(a.descrizione, ' · ', 1) FROM allegati a JOIN allegati_link k ON k.allegato_id = a.id AND k.oggetto = 'cliente' AND k.ref_id = ? WHERE a.tipo = 'documento' AND a.azienda_id = ? AND a.categoria_id = ? AND a.mime <> 'text/html'");
        $q->execute([(int)$cli, $az, $cat]); $orig = $q->fetchAll(PDO::FETCH_COLUMN);
        $aspi = (bool)array_filter($orig, fn($c) => preg_match('/^(ASPI|DT3)-/', $c));
        foreach (array_keys(fi_doc_testi('it')['docs']) as $cod) foreach ($lingue as $l) {
            if (!($cod === 'DI-2019' || in_array($cod, $orig, true) || ($cod === 'ASPI-HSE' && $aspi))) continue;
            if ($l === 'it' && !in_array($cod, FI_DOC_SINTESI, true)) continue;
            if ($l !== 'it' && !isset(fi_doc_testi($l)['docs'][$cod])) continue;   // traduzione non ancora disponibile
            $html = fi_doc_html($cod, $l, (string)$nome); if ($html === '') continue;
            $n[fi_doc_salva($az, $div, $cat, (int)$cli, $cod, $l, fi_doc_testi($l)['docs'][$cod]['t'], $cod . ' (' . strtoupper($l) . ').html', 'text/html', $html, $chi)]++;
        }
    }
    return $n;
}
/** Originali (PDF in italiano) dei documenti ASPI, collegati ai committenti: [['codice', 'titolo', 'nome', 'base64'], ...]. */
function fi_originali_importa(int $az, array $committenti, array $files, string $chi): array
{
    $div = fi_div_strade($az); $cat = fi_categoria($div); $n = ['creati' => 0, 'aggiornati' => 0];
    foreach ($files as $f) {
        $dati = base64_decode((string)($f['base64'] ?? ''), true); if ($dati === false || !str_starts_with($dati, '%PDF')) errore('Originale non valido: ' . ($f['nome'] ?? '?'));
        foreach ($committenti as $cli) $n[fi_doc_salva($az, $div, $cat, (int)$cli, (string)$f['codice'], 'it', (string)$f['titolo'], (string)$f['nome'], 'application/pdf', $dati, $chi)]++;
    }
    return $n;
}

/** Materiale formativo dell'azienda: documenti nelle categorie della formazione interna, con committenti collegati e lingua. */
function fi_materiali(int $az, ?string $lingua = null): array
{
    $div = fi_div_strade($az); if (!$div) return [];
    $C = fi_categorie($div);
    $L = db()->query("SELECT a.id, a.nome, a.mime, a.dimensione, a.descrizione, a.lingua, a.caricato, a.caricato_da, a.categoria_id, c.nome categoria,
            (SELECT GROUP_CONCAT(k.ref_id) FROM allegati_link k WHERE k.allegato_id = a.id AND k.oggetto = 'cliente') clienti
        FROM allegati a LEFT JOIN doc_categorie c ON c.id = a.categoria_id WHERE a.tipo = 'documento' AND a.azienda_id = $az AND a.categoria_id IN (" . implode(',', $C) . ')' .
        ($lingua !== null ? ' AND (a.lingua IS NULL OR a.lingua = ' . db()->quote($lingua) . ')' : '') . ' ORDER BY a.descrizione, a.nome, a.lingua')->fetchAll();
    return array_map(fn($r) => ['id' => (int)$r['id'], 'nome' => $r['nome'], 'titolo' => $r['descrizione'] !== '' ? $r['descrizione'] : $r['nome'], 'mime' => $r['mime'], 'dimensione' => (int)$r['dimensione'],
        'lingua' => $r['lingua'] ?? '', 'caricato' => $r['caricato'], 'caricatoDa' => $r['caricato_da'], 'categoria' => $r['categoria'] ?? '', 'igsa' => preg_match('/^FI-\d\d · /u', (string)$r['descrizione']) || ($r['mime'] === 'text/html' && preg_match('/^[A-Z][A-Z0-9-]+ · /u', (string)$r['descrizione'])) ? 1 : 0,
        'committenti' => array_map('intval', array_filter(explode(',', (string)$r['clienti'])))], $L);
}

/** Materiale aggiunto da chi gestisce la formazione: documento della gestione documentale (Formazione interna), con lingua e committenti. */
function fi_materiale_carica(int $az, array $files, string $titolo, string $lingua, array $clienti, int $categoria, string $chi): int
{
    $div = fi_div_strade($az); $C = fi_categorie($div); if (!in_array($categoria, $C, true)) $categoria = $C[0];
    if ($lingua !== '' && !in_array($lingua, FI_LINGUE, true)) errore('Lingua non valida.');
    if (!$files || !is_array($files['name'] ?? null)) errore('Nessun file ricevuto.');
    $ok = ['application/pdf' => 1, 'image/jpeg' => 1, 'image/png' => 1, 'video/mp4' => 1, 'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 1, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 1, 'application/zip' => 1];
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir) && !@mkdir($dir, 0750, true)) errore('Impossibile salvare il file sul server.', 500);
    $fi = new finfo(FILEINFO_MIME_TYPE); $n = 0; $pdo = db();
    $clienti = array_values(array_filter(array_unique(array_map('intval', $clienti)), fn($c) => $c && $pdo->query("SELECT 1 FROM clienti WHERE id = $c AND azienda_id = $az")->fetchColumn()));
    foreach ($files['name'] as $i => $nome) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) errore("Caricamento di \"$nome\" non riuscito (file troppo grande o interrotto)."); if ($files['size'][$i] > 40 * 1024 * 1024) errore("\"$nome\" supera 40 MB.");
        $mime = $fi->file($files['tmp_name'][$i]) ?: ''; if (!isset($ok[$mime])) errore("\"$nome\": formato non ammesso (PDF, immagini, video MP4, PowerPoint, Word).");
        if ($mime === 'application/zip') $mime = str_ends_with(strtolower((string)$nome), '.pptx') ? 'application/vnd.openxmlformats-officedocument.presentationml.presentation' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        $f = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; if (!move_uploaded_file($files['tmp_name'][$i], cartella_allegati() . '/' . $f)) errore('Impossibile salvare il file sul server.', 500);
        $nn = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename((string)$nome)), 0, 200);
        $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, descrizione, lingua, data_doc, azienda_id, divisione_id, creato_da) VALUES ('documento', 0, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, ?, ?)")
            ->execute([$nn, $f, $mime, (int)$files['size'][$i], $chi, $categoria, mb_substr($titolo !== '' ? $titolo : preg_replace('/\.[^.]+$/', '', $nn), 0, 255), $lingua ?: null, $az, $div, $chi]);
        $id = (int)$pdo->lastInsertId(); foreach ($clienti as $c) $pdo->prepare("INSERT INTO allegati_link (allegato_id, oggetto, ref_id) VALUES (?, 'cliente', ?)")->execute([$id, $c]);
        $n++;
    }
    return $n;
}

/* ---------------- test ---------------- */
const FI_MESI_NO_RIPETI = 12;   // una domanda non torna prima di 12 mesi
/** Sceglie le domande per il dipendente nella lingua del test: mai una domanda già vista negli ultimi 12 mesi;
 *  una per argomento e le restanti soprattutto negli argomenti dove ha sbagliato; almeno FI_MIN_IMG con immagine, al massimo FI_MAX_BASE di base. */
function fi_scegli(int $dip, string $l = 'it', ?string $mese = null): array
{
    $mese ??= substr(pr_oggi(), 0, 7); $da = date('Y-m', strtotime($mese . '-01 -' . (FI_MESI_NO_RIPETI - 1) . ' months'));
    $D = fi_disponibili($l); if (count($D) < FI_DOMANDE) $D = array_values(array_unique(array_merge($D, fi_disponibili('it'))));   // lingua con poche domande: si completa in italiano
    $vista = []; $errArg = [];
    foreach (db()->query("SELECT mese, domande, risposte, consegnato FROM fi_test WHERE dipendente_id = $dip AND mese <> " . db()->quote($mese) . ' ORDER BY mese') as $t) {
        $Q = json_decode($t['domande'], true) ?: []; $R = json_decode((string)$t['risposte'], true) ?: [];
        foreach ($Q as $k => [$id, $perm]) {
            $vista[$id] = $t['mese'];
            if ($t['consegnato'] !== null && $t['mese'] >= $da && !(isset($R[$k]) && $R[$k] >= 0 && ($perm[$R[$k]] ?? -1) === 0)) $errArg[fi_argomento($id)] = ($errArg[fi_argomento($id)] ?? 0) + 1;
        }
    }
    // escluse quelle viste negli ultimi 12 mesi; se non bastano (banca piccola) si riprendono le viste da più tempo
    $nuove = array_values(array_filter($D, fn($id) => ($vista[$id] ?? '') < $da));
    if (count($nuove) < FI_DOMANDE) { $vecchie = array_diff($D, $nuove); usort($vecchie, fn($x, $y) => strcmp($vista[$x], $vista[$y])); $nuove = array_merge($nuove, array_slice($vecchie, 0, FI_DOMANDE - count($nuove))); }
    // peso: prima le mai viste, poi le viste da più tempo; le domande di base pesano di più (si scelgono meno); gli argomenti sbagliati di meno
    $pr = []; foreach ($nuove as $id) $pr[$id] = (isset($vista[$id]) ? 2000 : 0) + random_int(0, 999) + (fi_meta($id)['liv'] === 1 ? 700 : 0) - 250 * min(4, $errArg[fi_argomento($id)] ?? 0);
    usort($nuove, fn($x, $y) => $pr[$x] <=> $pr[$y]);
    $scelte = []; $base = 0; $img = 0; $perArg = [];
    $prendi = function ($id) use (&$scelte, &$base, &$img, &$perArg) { $scelte[] = $id; $m = fi_meta($id); if ($m['liv'] === 1) $base++; if ($m['img'] !== '') $img++; $perArg[fi_argomento($id)] = ($perArg[fi_argomento($id)] ?? 0) + 1; };
    foreach (array_keys(FI_ARGOMENTI) as $a) foreach ($nuove as $id) if (fi_argomento($id) === $a) { $prendi($id); break; }
    foreach ([true, false] as $soloImg) foreach ($nuove as $id) {
        if (count($scelte) >= FI_DOMANDE || in_array($id, $scelte, true)) continue;
        $m = fi_meta($id); if ($soloImg && ($m['img'] === '' || $img >= FI_MIN_IMG)) continue;
        if ($m['liv'] === 1 && $base >= FI_MAX_BASE) continue;
        if (($perArg[fi_argomento($id)] ?? 0) >= 3) continue;   // al massimo 3 domande per argomento
        $prendi($id);
    }
    foreach ($nuove as $id) if (count($scelte) < FI_DOMANDE && !in_array($id, $scelte, true)) $prendi($id);   // se i vincoli lasciano posti vuoti
    shuffle($scelte);
    return array_map(function ($id) { $p = [0, 1, 2]; shuffle($p); return [$id, $p]; }, $scelte);
}
/** Dipendenti che fanno il test: in forza nella divisione Strade, con utente e la funzione «test e materiale» dell'app. */
function fi_partecipanti(int $az): array
{
    $R = [];
    foreach (db()->query("SELECT * FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' AND utente_id IS NOT NULL ORDER BY cognome, nome") as $d) if (app_puo($d, 'formazione')) $R[(int)$d['id']] = $d;
    return $R;
}
/** Assegna il test del mese a chi non l'ha ancora (idempotente). */
function fi_assegna(int $az, string $mese, ?array $solo = null): int
{
    if (!preg_match('/^\d{4}-\d\d$/', $mese)) errore('Mese non valido.');
    $n = 0; $ins = db()->prepare('INSERT IGNORE INTO fi_test (azienda_id, dipendente_id, mese, lingua, domande, assegnato, totale) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    foreach ($solo ?? fi_partecipanti($az) as $d) {
        $id = (int)$d['id']; if (db()->query("SELECT 1 FROM fi_test WHERE dipendente_id = $id AND mese = " . db()->quote($mese))->fetchColumn()) continue;
        $l = fi_lingua_dip($d); $Q = fi_scegli($id, $l, $mese); $ins->execute([$az, $id, $mese, $l, json_encode($Q), count($Q)]); $n += $ins->rowCount();
    }
    return $n;
}
/** Giro del cron: test del mese per tutte le aziende con la divisione Strade. */
function fi_assegna_tutte(): array
{
    $R = []; if (!tabella_esiste('fi_test')) return $R; $mese = substr(pr_oggi(), 0, 7);
    foreach (db()->query("SELECT DISTINCT azienda_id FROM v_dipendenti_strade WHERE stato = 'in_forza'")->fetchAll(PDO::FETCH_COLUMN) as $az) { try { $R[$az] = fi_assegna((int)$az, $mese); } catch (Throwable $x) { $R[$az] = $x->getMessage(); } }
    return $R;
}
function fi_stato(array $t): string
{
    if ($t['consegnato'] !== null) return 'fatto';
    if ($t['mese'] < substr(pr_oggi(), 0, 7)) return 'scaduto';
    return $t['iniziato'] !== null ? 'in_corso' : 'da_fare';
}
/** Domande del test nella lingua (testo e opzioni nell'ordine mostrato). */
function fi_domande_test(array $t, string $l): array
{
    return array_map(function ($q, $k) use ($l) { [$id, $p] = $q; $x = fi_dom($id, $l); return ['n' => $k + 1, 'id' => $id, 'argomento' => fi_argomento($id), 'testo' => $x[0], 'opzioni' => array_map(fn($i) => $x[1 + $i], $p), 'img' => fi_meta($id)['img']]; },
        json_decode($t['domande'], true) ?: [], array_keys(json_decode($t['domande'], true) ?: []));
}
/** Correzione: per ogni domanda la risposta data, la giusta (indici mostrati) e la spiegazione. */
function fi_correzione(array $t, string $l): array
{
    $Q = json_decode($t['domande'], true) ?: []; $R = json_decode((string)$t['risposte'], true) ?: []; $C = [];
    foreach ($Q as $k => [$id, $p]) { $x = fi_dom($id, $l); $g = array_search(0, $p, true); $r = isset($R[$k]) && $R[$k] >= 0 ? (int)$R[$k] : -1;
        $C[] = ['n' => $k + 1, 'id' => $id, 'argomento' => fi_argomento($id), 'testo' => $x[0], 'opzioni' => array_map(fn($i) => $x[1 + $i], $p), 'risposta' => $r, 'giusta' => (int)$g, 'ok' => $r === (int)$g, 'spiegazione' => $x[4] ?? '', 'img' => fi_meta($id)['img']]; }
    return $C;
}
/** Consegna: calcola punteggio e salva (risposte = indici mostrati, -1 = non risposta). */
function fi_consegna(array $t, array $risposte): array
{
    if ($t['consegnato'] !== null) errore('Test già consegnato.');
    $Q = json_decode($t['domande'], true) ?: []; $R = []; $ok = 0;
    foreach ($Q as $k => [$id, $p]) { $r = isset($risposte[$k]) && is_numeric($risposte[$k]) ? (int)$risposte[$k] : -1; if ($r < -1 || $r > 2) $r = -1; $R[] = $r; if ($r >= 0 && ($p[$r] ?? -1) === 0) $ok++; }
    $pt = $Q ? (int)round($ok * 100 / count($Q)) : 0;
    db()->prepare('UPDATE fi_test SET risposte = ?, corrette = ?, punteggio = ?, consegnato = UTC_TIMESTAMP(), iniziato = COALESCE(iniziato, UTC_TIMESTAMP()) WHERE id = ? AND consegnato IS NULL')->execute([json_encode($R), $ok, $pt, $t['id']]);
    return db()->query('SELECT * FROM fi_test WHERE id = ' . (int)$t['id'])->fetch();
}
/** Argomenti sbagliati in un test consegnato (codice => numero di errori). */
function fi_errori_arg(array $t): array
{
    $E = []; if ($t['consegnato'] === null) return $E; $R = json_decode((string)$t['risposte'], true) ?: [];
    foreach (json_decode($t['domande'], true) ?: [] as $k => [$id, $p]) if (!(isset($R[$k]) && $R[$k] >= 0 && ($p[$R[$k]] ?? -1) === 0)) $E[fi_argomento($id)] = ($E[fi_argomento($id)] ?? 0) + 1;
    return $E;
}
function fi_durata(array $t): ?int { return $t['iniziato'] && $t['consegnato'] ? max(0, (int)round((strtotime($t['consegnato']) - strtotime($t['iniziato'])) / 60)) : null; }

/* ---------------- dati per il gestionale ---------------- */
function fi_dati(int $az, string $mese, array $u): array
{
    $mesi = db()->query("SELECT DISTINCT mese FROM fi_test WHERE azienda_id = $az ORDER BY mese DESC")->fetchAll(PDO::FETCH_COLUMN);
    $aperte = []; foreach (db()->query("SELECT dipendente_id, COUNT(*) n FROM azioni_correttive WHERE azienda_id = $az AND origine = 'formazione' AND stato = 'aperta' GROUP BY dipendente_id") as $r) $aperte[(int)$r['dipendente_id']] = (int)$r['n'];
    $st = db()->prepare("SELECT t.*, d.cognome, d.nome FROM fi_test t JOIN dipendenti d ON d.id = t.dipendente_id WHERE t.azienda_id = ? AND t.mese = ? ORDER BY d.cognome, d.nome"); $st->execute([$az, $mese]);
    $test = array_map(fn($t) => ['id' => (int)$t['id'], 'dipendenteId' => (int)$t['dipendente_id'], 'dipendente' => trim($t['cognome'] . ' ' . $t['nome']), 'lingua' => $t['lingua'],
        'stato' => fi_stato($t), 'punteggio' => $t['punteggio'] === null ? null : (int)$t['punteggio'], 'corrette' => $t['corrette'] === null ? null : (int)$t['corrette'], 'totale' => (int)$t['totale'],
        'esito' => fi_esito($t['punteggio'] === null ? null : (int)$t['punteggio']), 'consegnato' => $t['consegnato'] ? pr_locale($t['consegnato'], 'Y-m-d H:i') : null, 'durata' => fi_durata($t),
        'errori' => fi_errori_arg($t), 'azioniAperte' => $aperte[(int)$t['dipendente_id']] ?? 0], $st->fetchAll());
    $azioni = array_map(fn($a) => ['id' => (int)$a['id'], 'dipendenteId' => (int)$a['dipendente_id'], 'dipendente' => trim($a['cognome'] . ' ' . $a['nome']), 'testId' => $a['test_id'] ? (int)$a['test_id'] : null, 'mese' => $a['mese'] ?? '',
        'punteggio' => $a['punteggio'] === null ? null : (int)$a['punteggio'], 'tipo' => $a['tipo'], 'argomenti' => array_values(array_filter(explode(',', $a['argomenti']))), 'descrizione' => $a['descrizione'] ?? '', 'scadenza' => $a['scadenza'],
        'stato' => $a['stato'], 'eventoId' => $a['evento_id'] ? (int)$a['evento_id'] : null, 'evento' => $a['ev_data'] ? ['data' => $a['ev_data'], 'stato' => $a['ev_stato'], 'titolo' => $a['ev_titolo']] : null, 'esito' => $a['esito'] ?? '',
        'creato' => pr_locale($a['creato'], 'Y-m-d'), 'creatoDa' => $a['creato_da'], 'chiuso' => $a['chiuso'] ? pr_locale($a['chiuso'], 'Y-m-d') : null, 'chiusoDa' => $a['chiuso_da']],
        db()->query("SELECT a.*, d.cognome, d.nome, t.mese, t.punteggio, e.data ev_data, e.stato ev_stato, e.titolo ev_titolo FROM azioni_correttive a JOIN dipendenti d ON d.id = a.dipendente_id LEFT JOIN fi_test t ON t.id = a.test_id LEFT JOIN str_eventi e ON e.id = a.evento_id
            WHERE a.azienda_id = $az AND a.origine = 'formazione' AND (a.stato = 'aperta' OR a.chiuso > UTC_TIMESTAMP() - INTERVAL 180 DAY) ORDER BY a.stato = 'aperta' DESC, a.creato DESC LIMIT 500")->fetchAll());
    $refresh = array_map(fn($r) => fi_refresh_json($r, false), db()->query("SELECT e.*, r.docente_id, r.argomenti, r.verbale, r.compilato, r.compilato_da, CONCAT(d.cognome, ' ', d.nome) docente FROM fi_refresh r JOIN str_eventi e ON e.id = r.evento_id
        LEFT JOIN dipendenti d ON d.id = r.docente_id WHERE e.azienda_id = $az ORDER BY e.data DESC, e.id DESC LIMIT 200")->fetchAll());
    $cli = db()->query("SELECT c.id, c.ragione_sociale FROM clienti c WHERE c.azienda_id = $az AND " . cli_div_sql('c', 'strade') . ' ORDER BY c.ragione_sociale')->fetchAll();
    $doc = []; foreach (fi_partecipanti_docenti($az) as $d) $doc[] = ['id' => (int)$d['id'], 'nome' => trim($d['cognome'] . ' ' . $d['nome']), 'app' => app_puo($d, 'formazione_docente') ? 1 : 0];
    return ['mese' => $mese, 'mesi' => array_values(array_unique(array_merge([substr(pr_oggi(), 0, 7)], $mesi))), 'test' => $test, 'azioni' => $azioni, 'refresh' => $refresh,
        'materiali' => fi_materiali($az), 'committenti' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['ragione_sociale']], $cli), 'docenti' => $doc,
        'argomenti' => fi_testi('it')['argomenti'], 'schede' => array_map(fn($a) => $a[0], FI_ARGOMENTI), 'colori' => array_map(fn($a) => $a[1], FI_ARGOMENTI), 'lingue' => fi_lingue_elenco(),
        'tipiAzione' => FI_AZIONI, 'soglie' => ['ok' => FI_SOGLIA_OK, 'suff' => FI_SOGLIA_SUFF], 'nDomande' => count(fi_testi('it')['domande']), 'partecipanti' => count(fi_partecipanti($az)),
        'categoriaId' => fi_categoria(fi_div_strade($az)), 'modifica' => puo($u, 'str_formazione', 'M') ? 1 : 0];
}
/** Possibili docenti del refresh: dipendenti in forza della divisione con utente (con la funzione «docente» dell'app compilano il report dal telefono). */
function fi_partecipanti_docenti(int $az): array
{
    return db()->query("SELECT * FROM v_dipendenti_strade WHERE azienda_id = $az AND stato = 'in_forza' ORDER BY cognome, nome")->fetchAll();
}
function fi_refresh_json(array $r, bool $dettaglio): array
{
    $id = (int)$r['id'];
    $P = db()->query("SELECT p.dipendente_id, p.esito presenza, d.cognome, d.nome, d.cittadinanza_id, x.esito, x.note FROM str_evento_part p JOIN dipendenti d ON d.id = p.dipendente_id LEFT JOIN fi_refresh_part x ON x.evento_id = p.evento_id AND x.dipendente_id = p.dipendente_id
        WHERE p.evento_id = $id ORDER BY d.cognome, d.nome")->fetchAll();
    $o = ['id' => $id, 'titolo' => $r['titolo'], 'data' => $r['data'], 'oraInizio' => $r['ora_inizio'] ? substr($r['ora_inizio'], 0, 5) : '', 'oraFine' => $r['ora_fine'] ? substr($r['ora_fine'], 0, 5) : '', 'luogo' => $r['luogo'],
        'stato' => $r['stato'], 'docenteId' => $r['docente_id'] ? (int)$r['docente_id'] : null, 'docente' => $r['docente'] ?? '', 'argomenti' => array_values(array_filter(explode(',', (string)$r['argomenti']))),
        'compilato' => $r['compilato'] ? pr_locale($r['compilato'], 'Y-m-d H:i') : null, 'compilatoDa' => $r['compilato_da'] ?? '', 'nFoto' => (int)db()->query("SELECT COUNT(*) FROM allegati WHERE tipo = 'fi_refresh' AND ref_id = $id")->fetchColumn(),
        'partecipanti' => array_map(fn($p) => ['id' => (int)$p['dipendente_id'], 'nome' => trim($p['cognome'] . ' ' . $p['nome']), 'presenza' => $p['presenza'], 'esito' => $p['esito'] ?? '', 'note' => $p['note'] ?? '', 'lingua' => fi_lingua_dip($p)], $P)];
    if ($dettaglio) {
        $o['verbale'] = $r['verbale'] ?? ''; $o['note'] = $r['note'] ?? '';
        $o['foto'] = array_map(fn($f) => ['id' => (int)$f['id'], 'nome' => $f['nome'], 'mime' => $f['mime'], 'caricato' => pr_locale($f['caricato'], 'Y-m-d H:i'), 'caricatoDa' => $f['caricato_da']],
            db()->query("SELECT * FROM allegati WHERE tipo = 'fi_refresh' AND ref_id = $id ORDER BY id")->fetchAll());
    }
    return $o;
}
function fi_refresh_carica(int $az, int $id): array
{
    $st = db()->prepare("SELECT e.*, r.docente_id, r.argomenti, r.verbale, r.compilato, r.compilato_da, CONCAT(d.cognome, ' ', d.nome) docente FROM fi_refresh r JOIN str_eventi e ON e.id = r.evento_id LEFT JOIN dipendenti d ON d.id = r.docente_id WHERE e.id = ? AND e.azienda_id = ?");
    $st->execute([$id, $az]); $r = $st->fetch(); if (!$r) errore('Refresh non trovato.', 404); return $r;
}
/** Tipo di documento «verbale di formazione» dell'azienda (il documento va nel fascicolo dei presenti). */
function fi_tipo_verbale(int $az): ?int
{
    $st = db()->prepare("SELECT id FROM str_doc_tipi WHERE azienda_id = ? AND codice = 'verbale_formazione' LIMIT 1"); $st->execute([$az]); return ((int)$st->fetchColumn()) ?: null;
}

/** Programma il refresh: evento del calendario del personale con i dipendenti delle azioni correttive scelte. */
function fi_refresh_programma(int $az, array $u, array $in): int
{
    $ids = array_values(array_filter(array_map('intval', (array)($in['azioni'] ?? []))));
    $dip = array_values(array_unique(array_filter(array_map('intval', (array)($in['partecipanti'] ?? [])))));
    $A = $ids ? db()->query("SELECT * FROM azioni_correttive WHERE azienda_id = $az AND origine = 'formazione' AND stato = 'aperta' AND id IN (" . implode(',', $ids) . ')')->fetchAll() : [];
    foreach ($A as $a) $dip[] = (int)$a['dipendente_id']; $dip = array_values(array_unique($dip));
    if (!$dip) errore('Scegli le azioni correttive o i partecipanti.');
    foreach ($dip as $d) str_dip_visibile($u, $d);
    $arg = array_values(array_intersect(array_keys(FI_ARGOMENTI), (array)($in['argomenti'] ?? [])));
    if (!$arg) foreach ($A as $a) $arg = array_merge($arg, array_filter(explode(',', $a['argomenti']))); $arg = array_values(array_intersect(array_keys(FI_ARGOMENTI), array_unique($arg)));
    $ora = function ($v, $c) { $v = trim((string)$v); if ($v === '') return null; if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) errore("Ora non valida in $c."); return $v . ':00'; };
    $data = data_iso($in['data'] ?? '', 'data') ?? errore('Manca la data.'); $oi = $ora($in['oraInizio'] ?? '', 'ora inizio'); $of = $ora($in['oraFine'] ?? '', 'ora fine');
    if ($oi && $of && $of <= $oi) errore("L'ora di fine è prima dell'inizio.");
    $docente = (int)($in['docenteId'] ?? 0) ?: null;
    if ($docente && !db()->query("SELECT 1 FROM v_dipendenti_strade WHERE id = $docente AND azienda_id = $az")->fetchColumn()) errore('Docente non valido.');
    $nomi = fi_testi('it')['argomenti'];
    $titolo = mb_substr(testo($in['titolo'] ?? '', 200) ?: 'Refresh formativo sicurezza' . ($arg ? ': ' . implode(', ', array_map(fn($x) => mb_strtolower($nomi[$x]), $arg)) : ''), 0, 200);
    $pdo = db(); $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO str_eventi (azienda_id, ambito, tipo_id, titolo, data, ora_inizio, ora_fine, luogo, occorrente, note, creato, aggiornato, aggiornato_da, creato_da) VALUES (?, 'personale', ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?, ?)")
        ->execute([$az, fi_tipo_verbale($az), $titolo, $data, $oi, $of, testo($in['luogo'] ?? '', 255, false, 'Luogo'), testo($in['occorrente'] ?? '', 4000, false, 'Occorrente') ?: 'DPI completi, gilet alta visibilità', testo($in['note'] ?? '', 4000, false, 'Note'), $u['username'], $u['username']]);
    $ev = (int)$pdo->lastInsertId();
    foreach ($dip as $d) $pdo->prepare('INSERT INTO str_evento_part (evento_id, dipendente_id, aggiunto) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$ev, $d]);
    $pdo->prepare('INSERT INTO fi_refresh (evento_id, docente_id, argomenti) VALUES (?, ?, ?)')->execute([$ev, $docente, implode(',', $arg)]);
    if ($A) $pdo->exec("UPDATE azioni_correttive SET evento_id = $ev WHERE id IN (" . implode(',', array_map(fn($a) => (int)$a['id'], $A)) . ')');
    ev_collega_documenti($ev, $u['username']);
    $pdo->commit();
    if ($data >= ev_oggi()) { try { ev_avvisa($ev, 'conferma', $dip); } catch (Throwable $x) { } }
    if ($docente) { $ud = (int)db()->query("SELECT utente_id FROM dipendenti WHERE id = $docente")->fetchColumn(); if ($ud) { try { db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)')
        ->execute([$ud, $az, fi_div_strade($az) ?: null, 'strformazione', mb_substr('Sei docente del refresh formativo del ' . date('d/m/Y', strtotime($data)) . ': ' . $titolo, 0, 255)]); } catch (Throwable $x) { } } }
    return $ev;
}

/** Salva il report del refresh (verbale, esiti); con «chiudi» registra le presenze nel calendario (verbale nel fascicolo) e chiude le azioni correttive superate. */
function fi_refresh_salva(int $az, int $id, array $in, string $chi): array
{
    $r = fi_refresh_carica($az, $id);
    if ($r['stato'] === 'annullato') errore('Refresh annullato.');
    $chiudi = !empty($in['chiudi']); if ($chiudi && $r['stato'] === 'svolto') errore('Il refresh è già chiuso.');
    if ($chiudi && $r['data'] > ev_oggi()) errore('Il refresh non si è ancora svolto: si chiude dal giorno dell\'evento.');
    $part = array_map('intval', db()->query("SELECT dipendente_id FROM str_evento_part WHERE evento_id = $id")->fetchAll(PDO::FETCH_COLUMN));
    $E = (array)($in['esiti'] ?? []); $pdo = db(); $pdo->beginTransaction();
    if (array_key_exists('verbale', $in)) $pdo->prepare('UPDATE fi_refresh SET verbale = ?, compilato = UTC_TIMESTAMP(), compilato_da = ? WHERE evento_id = ?')->execute([testo($in['verbale'], 20000, false, 'Verbale'), $chi, $id]);
    foreach ($part as $d) { $x = (array)($E[$d] ?? $E[(string)$d] ?? []); if (!$x) continue;
        $es = in_array($x['esito'] ?? '', ['superato', 'da_ripetere', 'assente'], true) ? $x['esito'] : '';
        $pdo->prepare('INSERT INTO fi_refresh_part (evento_id, dipendente_id, esito, note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE esito = VALUES(esito), note = VALUES(note)')->execute([$id, $d, $es, testo($x['note'] ?? '', 255, false, 'Note')]); }
    $pdo->commit();
    $n = null;
    if ($chiudi) {
        $es = []; foreach (db()->query("SELECT dipendente_id, esito FROM fi_refresh_part WHERE evento_id = $id") as $x) $es[(int)$x['dipendente_id']] = $x['esito'];
        $manca = array_filter($part, fn($d) => ($es[$d] ?? '') === ''); if ($manca) errore('Indica l\'esito di tutti i partecipanti (superato, da ripetere o assente).');
        $pres = array_values(array_filter($part, fn($d) => $es[$d] !== 'assente'));
        $n = ev_registra_esito($id, $pres, $chi);
        foreach (db()->query("SELECT * FROM azioni_correttive WHERE evento_id = $id AND stato = 'aperta'")->fetchAll() as $a) {
            $e = $es[(int)$a['dipendente_id']] ?? '';
            if ($e === 'superato') db()->prepare("UPDATE azioni_correttive SET stato = 'chiusa', esito = ?, chiuso = UTC_TIMESTAMP(), chiuso_da = ? WHERE id = ?")->execute(['Refresh del ' . date('d/m/Y', strtotime($r['data'])) . ': superato', $chi, $a['id']]);
            else db()->prepare('UPDATE azioni_correttive SET evento_id = NULL, esito = ? WHERE id = ?')->execute(['Refresh del ' . date('d/m/Y', strtotime($r['data'])) . ': ' . ($e === 'assente' ? 'assente' : 'da ripetere') . ' (da riprogrammare)', $a['id']]);
        }
    }
    return ['ok' => true, 'esito' => $n];
}
/** Foto del refresh (dal gestionale o dall'app). */
function fi_refresh_foto(int $az, int $id, array $files, string $chi): int
{
    fi_refresh_carica($az, $id); if (!$files || !is_array($files['name'] ?? null)) return 0;
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir) && !@mkdir($dir, 0750, true)) errore('Impossibile salvare il file sul server.', 500);
    $fi = new finfo(FILEINFO_MIME_TYPE); $ok = ['image/jpeg' => 1, 'image/png' => 1, 'image/heic' => 1, 'image/webp' => 1, 'application/pdf' => 1]; $n = 0;
    foreach ($files['name'] as $i => $nome) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) errore("Caricamento di \"$nome\" non riuscito."); if ($files['size'][$i] > 20 * 1024 * 1024) errore("\"$nome\" supera 20 MB.");
        $mime = $fi->file($files['tmp_name'][$i]) ?: ''; if (!isset($ok[$mime])) errore("\"$nome\": solo foto (JPG, PNG) o PDF.");
        $f = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat'; if (!move_uploaded_file($files['tmp_name'][$i], cartella_allegati() . '/' . $f)) errore('Impossibile salvare il file sul server.', 500);
        db()->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, azienda_id, divisione_id, creato_da) VALUES ('fi_refresh', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$id, mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename((string)$nome)), 0, 200), $f, $mime, (int)$files['size'][$i], $chi, $az, fi_div_strade($az) ?: null, $chi]);
        $n++;
    }
    return $n;
}
/** Report del refresh da stampare (verbale, partecipanti ed esiti, foto). */
function fi_refresh_stampa(int $az, int $id, string $urlFoto): string
{
    $r = fi_refresh_json(fi_refresh_carica($az, $id), true); $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); $nomi = fi_testi('it')['argomenti'];
    $ES = ['superato' => 'Superato', 'da_ripetere' => 'Da ripetere', 'assente' => 'Assente', '' => '—'];
    $righe = implode('', array_map(fn($p) => '<tr><td>' . $h($p['nome']) . '</td><td>' . $h($ES[$p['esito']] ?? $p['esito']) . '</td><td>' . $h($p['note']) . '</td><td style="width:35%"></td></tr>', $r['partecipanti']));
    $foto = implode('', array_map(fn($f) => str_starts_with($f['mime'], 'image/') ? '<img src="' . $h($urlFoto . $f['id']) . '" alt="">' : '', $r['foto']));
    return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Verbale refresh formativo ' . $h(date('d/m/Y', strtotime($r['data']))) . '</title><style>body{font-family:Arial,sans-serif;max-width:900px;margin:20px auto;color:#222}h1{font-size:22px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:6px;text-align:left;font-size:14px}.v{white-space:pre-wrap;border:1px solid #ccc;padding:10px;min-height:80px}.f img{width:31%;margin:1%;border:1px solid #ccc}@media print{button{display:none}}</style></head><body>
<button onclick="print()">Stampa</button><h1>Verbale di formazione, informazione e addestramento – refresh sicurezza</h1>
<p><b>Azienda:</b> ' . $h(nome_azienda($az)) . '<br><b>Data:</b> ' . $h(date('d/m/Y', strtotime($r['data']))) . ($r['oraInizio'] ? ' ' . $h($r['oraInizio'] . ($r['oraFine'] ? '–' . $r['oraFine'] : '')) : '') . ' · <b>Luogo:</b> ' . $h($r['luogo']) . '<br><b>Docente:</b> ' . $h($r['docente']) .
    '<br><b>Argomenti:</b> ' . $h(implode(', ', array_map(fn($a) => $nomi[$a] ?? $a, $r['argomenti']))) . '</p><h2>Verbale</h2><div class="v">' . $h($r['verbale']) . '</div>
<h2>Partecipanti</h2><table><tr><th>Dipendente</th><th>Esito</th><th>Note</th><th>Firma</th></tr>' . $righe . '</table>' . ($foto ? '<h2>Foto</h2><div class="f">' . $foto . '</div>' : '') .
    '<p style="margin-top:30px">Firma del docente ______________________</p><p class="note" style="font-size:12px;color:#666">Compilato ' . $h($r['compilato'] ?? '') . ' da ' . $h($r['compilatoDa']) . '</p></body></html>';
}

/* ---------------- app ---------------- */
/** Dati per l'app: test del mese (assegnato al primo accesso del mese), materiale per committente nella lingua del dipendente, refresh di cui è docente. */
function fi_app_stato(array $d): array
{
    $az = (int)$d['azienda_id']; $dip = (int)$d['id']; $mese = substr(pr_oggi(), 0, 7); $F = app_funzioni($d); $o = [];
    if (in_array('formazione', $F, true)) {
        fi_assegna($az, $mese, [$d]);
        $t = db()->query("SELECT * FROM fi_test WHERE dipendente_id = $dip AND mese = '$mese'")->fetch();
        $o['test'] = $t ? ['id' => (int)$t['id'], 'mese' => $t['mese'], 'stato' => fi_stato($t), 'punteggio' => $t['punteggio'] === null ? null : (int)$t['punteggio'], 'esito' => fi_esito($t['punteggio'] === null ? null : (int)$t['punteggio']),
            'domande' => (int)$t['totale'], 'minuti' => FI_MINUTI, 'lingua' => $t['lingua']] : null;
        $l = fi_lingua_dip($d); $cli = []; $M = [];
        // v207: solo i documenti in italiano, senza lingua o nella lingua dell'anagrafica
        foreach (fi_materiali($az) as $m) { if ($m['lingua'] !== '' && $m['lingua'] !== 'it' && $m['lingua'] !== $l) continue; $M[] = ['id' => $m['id'], 'nome' => $m['nome'], 'titolo' => $m['titolo'], 'lingua' => $m['lingua'], 'mime' => $m['mime'], 'committenti' => $m['committenti']]; foreach ($m['committenti'] as $c) $cli[$c] = 1; }
        $nomi = $cli ? array_column(db()->query('SELECT id, ragione_sociale FROM clienti WHERE id IN (' . implode(',', array_keys($cli)) . ') ORDER BY ragione_sociale')->fetchAll(), 'ragione_sociale', 'id') : [];
        $o['materiali'] = $M; $o['committenti'] = array_map(fn($k, $v) => ['id' => (int)$k, 'nome' => $v], array_keys($nomi), $nomi); $o['lingua'] = $l; $o['lingue'] = fi_lingue_elenco();
    }
    if (in_array('formazione_docente', $F, true))
        $o['refresh'] = array_map(fn($r) => fi_refresh_json($r, false), db()->query("SELECT e.*, r.docente_id, r.argomenti, r.verbale, r.compilato, r.compilato_da, '' docente FROM fi_refresh r JOIN str_eventi e ON e.id = r.evento_id
            WHERE e.azienda_id = $az AND r.docente_id = $dip AND e.stato <> 'annullato' AND e.data >= CURDATE() - INTERVAL 30 DAY ORDER BY e.data, e.ora_inizio LIMIT 30")->fetchAll());
    return $o;
}
/** Il materiale è visibile dall'app del dipendente. */
function fi_app_materiale(array $d, int $id): ?array
{
    $div = fi_div_strade((int)$d['azienda_id']); if (!$div) return null;
    $st = db()->prepare("SELECT * FROM allegati WHERE id = ? AND tipo = 'documento' AND azienda_id = ? AND categoria_id IN (" . implode(',', fi_categorie($div)) . ')'); $st->execute([$id, (int)$d['azienda_id']]);
    return $st->fetch() ?: null;
}
function fi_app_api(string $a, array $d): void
{
    $az = (int)$d['azienda_id']; $dip = (int)$d['id'];
    switch ($a) {
        case 'app_fi_test':
            // avvia il test del mese (ora di inizio al primo accesso) e restituisce le domande nella lingua scelta
            app_richiedi($d, 'formazione'); $t = db()->query('SELECT * FROM fi_test WHERE id = ' . (int)($_GET['id'] ?? 0) . " AND dipendente_id = $dip")->fetch();
            if (!$t) errore('Test non trovato.', 404); if ($t['consegnato'] !== null) json_out(['fatto' => 1] + fi_app_risultato($t));
            if ($t['mese'] < substr(pr_oggi(), 0, 7)) errore('Il test di questo mese è scaduto.');
            $l = in_array($_GET['lingua'] ?? '', FI_LINGUE, true) ? $_GET['lingua'] : $t['lingua'];
            if ($t['iniziato'] === null || $l !== $t['lingua']) { db()->prepare('UPDATE fi_test SET iniziato = COALESCE(iniziato, UTC_TIMESTAMP()), lingua = ? WHERE id = ?')->execute([$l, $t['id']]); $t = db()->query('SELECT * FROM fi_test WHERE id = ' . (int)$t['id'])->fetch(); }
            $T = fi_testi($l); $fine = strtotime($t['iniziato'] . ' UTC') + FI_MINUTI * 60;
            json_out(['id' => (int)$t['id'], 'lingua' => $l, 'rtl' => in_array($l, FI_RTL, true) ? 1 : 0, 'ui' => $T['ui'], 'domande' => array_map(fn($q) => ['img' => fi_img_uri($q['img'])] + $q, fi_domande_test($t, $l)), 'fine' => gmdate('c', $fine), 'restano' => max(0, $fine - time()), 'minuti' => FI_MINUTI]);
        case 'app_fi_consegna':
            app_richiedi($d, 'formazione'); $in = input(); $t = db()->query('SELECT * FROM fi_test WHERE id = ' . (int)($in['id'] ?? 0) . " AND dipendente_id = $dip")->fetch();
            if (!$t) errore('Test non trovato.', 404);
            if ($t['consegnato'] === null) { $t = fi_consegna($t, (array)($in['risposte'] ?? [])); registra('fi_test_consegna', "test {$t['id']} dipendente $dip: {$t['punteggio']}% (app)"); }
            json_out(['ok' => true] + fi_app_risultato($t));
        case 'app_fi_refresh':
            app_richiedi($d, 'formazione_docente'); $r = fi_refresh_carica($az, (int)($_GET['id'] ?? 0)); if ((int)$r['docente_id'] !== $dip) errore('Non sei il docente di questo refresh.', 403);
            $o = fi_refresh_json($r, true); $o['nomiArgomenti'] = fi_testi('it')['argomenti']; $o['materiali'] = array_map(fn($m) => ['id' => $m['id'], 'titolo' => $m['titolo'], 'lingua' => $m['lingua'], 'mime' => $m['mime'], 'nome' => $m['nome']], fi_materiali($az));
            json_out($o);
        case 'app_fi_refresh_salva':
            app_richiedi($d, 'formazione_docente'); $id = (int)($_POST['id'] ?? 0); $r = fi_refresh_carica($az, $id); if ((int)$r['docente_id'] !== $dip) errore('Non sei il docente di questo refresh.', 403);
            $chi = 'app:' . trim($d['cognome'] . ' ' . $d['nome']); $in = ['esiti' => json_decode((string)($_POST['esiti'] ?? '{}'), true) ?: [], 'chiudi' => !empty($_POST['chiudi'])];
            if (isset($_POST['verbale'])) $in['verbale'] = (string)$_POST['verbale'];
            $nf = fi_refresh_foto($az, $id, $_FILES['file'] ?? [], $chi); $x = fi_refresh_salva($az, $id, $in, $chi);
            registra('fi_refresh_salva', "refresh $id" . ($nf ? ", $nf foto" : '') . ($in['chiudi'] ? ', chiuso' : '') . ' (app)');
            json_out($x + ['foto' => $nf]);
    }
}
function fi_app_risultato(array $t): array
{
    $p = (int)$t['punteggio']; $e = fi_esito($p); $T = fi_testi($t['lingua']);
    return ['punteggio' => $p, 'corrette' => (int)$t['corrette'], 'totale' => (int)$t['totale'], 'esito' => $e, 'messaggio' => $T['ui'][$e] ?? '', 'ui' => $T['ui'], 'rtl' => in_array($t['lingua'], FI_RTL, true) ? 1 : 0,
        'errori' => array_map(fn($c) => ['img' => fi_img_uri($c['img'])] + $c, array_values(array_filter(fi_correzione($t, $t['lingua']), fn($c) => !$c['ok'])))];
}
