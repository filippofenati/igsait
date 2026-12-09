<?php
/**
 * v264: dati del contratto d'appalto su accordo quadro e attuativo (fase 2 di gare, contratti, SAL e riserve).
 * - Tabelle di riferimento: categorie SOA (Tabella A dell'allegato II.12 del D.Lgs. 36/2023), classifiche (art. 2 c. 4 dell'allegato II.12), vocabolario CPV
 *   (regolamento CE 213/2008, caricato dal file ufficiale con il pulsante della scheda).
 * - contratto_qualifiche: più categorie SOA e più CPV per accordo quadro e per attuativo; l'attuativo senza righe proprie usa quelle dell'accordo quadro.
 * - str_appalto: un record per accordo quadro o attuativo con i dati che servono a controlli, termini e requisiti. Sull'attuativo un campo vuoto vale
 *   come quello dell'accordo quadro (si legge, non si ricopia). Importo contrattuale, CIG, CUP, stipula e scadenza restano dove sono già.
 * - Figure della stazione appaltante (RUP, direttore dei lavori…) nei contatti del contratto (tabella contatti, tipo str_aq / str_att).
 * I valori calcolabili (importi contabilizzati, residui, scadenze, riserve) non si salvano.
 */
if (!defined('PREVISTO')) exit;

/** Categorie SOA: codice => denominazione (Tabella A, allegato II.12; denominazioni come nell'allegato A del D.P.R. 207/2010 pubblicato da ANAC). */
const APL_SOA = ['OG 1' => 'Edifici civili e industriali', 'OG 2' => 'Restauro e manutenzione dei beni immobili sottoposti a tutela', 'OG 3' => 'Strade, autostrade, ponti, viadotti, ferrovie, metropolitane',
    'OG 4' => "Opere d'arte nel sottosuolo", 'OG 5' => 'Dighe', 'OG 6' => 'Acquedotti, gasdotti, oleodotti, opere di irrigazione e di evacuazione', 'OG 7' => 'Opere marittime e lavori di dragaggio',
    'OG 8' => 'Opere fluviali, di difesa, di sistemazione idraulica e di bonifica', 'OG 9' => 'Impianti per la produzione di energia elettrica',
    'OG 10' => 'Impianti per la trasformazione alta/media tensione e per la distribuzione di energia elettrica in corrente alternata e continua ed impianti di pubblica illuminazione',
    'OG 11' => 'Impianti tecnologici', 'OG 12' => 'Opere ed impianti di bonifica e protezione ambientale', 'OG 13' => 'Opere di ingegneria naturalistica',
    'OS 1' => 'Lavori in terra', 'OS 2-A' => 'Superfici decorate di beni immobili del patrimonio culturale e beni culturali mobili di interesse storico, artistico, archeologico ed etnoantropologico',
    'OS 2-B' => 'Beni culturali mobili di interesse archivistico e librario', 'OS 3' => 'Impianti idrico-sanitario, cucine, lavanderie', 'OS 4' => 'Impianti elettromeccanici trasportatori',
    'OS 5' => 'Impianti pneumatici e antintrusione', 'OS 6' => 'Finiture di opere generali in materiali lignei, plastici, metallici e vetrosi', 'OS 7' => 'Finiture di opere generali di natura edile e tecnica',
    'OS 8' => 'Opere di impermeabilizzazione', 'OS 9' => 'Impianti per la segnaletica luminosa e la sicurezza del traffico', 'OS 10' => 'Segnaletica stradale non luminosa',
    'OS 11' => 'Apparecchiature strutturali speciali', 'OS 12-A' => 'Barriere stradali di sicurezza', 'OS 12-B' => 'Barriere paramassi, fermaneve e simili', 'OS 13' => 'Strutture prefabbricate in cemento armato',
    'OS 14' => 'Impianti di smaltimento e recupero rifiuti', 'OS 15' => 'Pulizia di acque marine, lacustri, fluviali', 'OS 16' => 'Impianti per centrali produzione energia elettrica',
    'OS 17' => 'Linee telefoniche ed impianti di telefonia', 'OS 18-A' => 'Componenti strutturali in acciaio', 'OS 18-B' => 'Componenti per facciate continue',
    'OS 19' => 'Impianti di reti di telecomunicazione e di trasmissioni e trattamento', 'OS 20-A' => 'Rilevamenti topografici', 'OS 20-B' => 'Indagini geognostiche', 'OS 21' => 'Opere strutturali speciali',
    'OS 22' => 'Impianti di potabilizzazione e depurazione', 'OS 23' => 'Demolizione di opere', 'OS 24' => 'Verde e arredo urbano', 'OS 25' => 'Scavi archeologici', 'OS 26' => 'Pavimentazioni e sovrastrutture speciali',
    'OS 27' => 'Impianti per la trazione elettrica', 'OS 28' => 'Impianti termici e di condizionamento', 'OS 29' => 'Armamento ferroviario', 'OS 30' => 'Impianti interni elettrici, telefonici, radiotelefonici e televisivi',
    'OS 31' => 'Impianti per la mobilità sospesa', 'OS 32' => 'Strutture in legno', 'OS 33' => 'Coperture speciali', 'OS 34' => 'Sistemi antirumore per infrastrutture di mobilità', 'OS 35' => 'Interventi a basso impatto ambientale'];
/** Classifiche (allegato II.12, art. 2 c. 4): importo fino al quale qualificano; VIII oltre 15.494.000 €. */
const APL_CLASSIFICHE = ['I' => 258000, 'II' => 516000, 'III' => 1033000, 'III-bis' => 1500000, 'IV' => 2582000, 'IV-bis' => 3500000, 'V' => 5165000, 'VI' => 10329000, 'VII' => 15494000, 'VIII' => null];
const APL_RUOLI = ['soa' => ['prevalente' => 'Prevalente', 'scorporabile' => 'Scorporabile', 'subappaltabile' => 'Subappaltabile'], 'cpv' => ['principale' => 'Principale', 'secondario' => 'Secondario']];
/** Figure della stazione appaltante, salvate come contatti del contratto. */
const APL_FIGURE = ['RUP', 'Direttore dei lavori', 'Coordinatore della sicurezza in esecuzione', 'Collaudatore'];
/** Campi: colonna => [etichetta, tipo, gruppo, solo sull'accordo quadro, riferimento]. Tipi: testo:N, email, euro, pct, dec, int, data, si_no, scelta:a|b, cuu, dip. */
const APL_CAMPI = [
    'repertorio' => ['Repertorio', 'testo:60', 'Identificazione', 0, ''],
    'pec_sa' => ['PEC della stazione appaltante', 'email', 'Identificazione', 0, ''],
    'codice_ufficio' => ['Codice univoco ufficio (fattura elettronica)', 'cuu', 'Identificazione', 0, ''],
    'importo_base' => ['Importo a base di gara (€)', 'euro', 'Economici', 0, ''],
    'ribasso' => ["Ribasso d'asta (%)", 'pct', 'Economici', 0, ''],
    'oneri_sicurezza' => ['Oneri della sicurezza (€)', 'euro', 'Economici', 0, ''],
    'importo_max' => ["Importo massimo dell'accordo quadro (€)", 'euro', 'Economici', 1, ''],
    'anticipazione' => ['Anticipazione (%)', 'pct', 'Economici', 0, 'art. 125 c. 1'],
    'pagamento_giorni' => ['Pagamento degli acconti entro (giorni dal SAL)', 'int', 'Pagamenti', 0, 'art. 125 c. 2'],
    'sal_importo' => ['SAL al raggiungimento di (€)', 'euro', 'Pagamenti', 0, ''],
    'sal_mesi' => ['SAL ogni (mesi)', 'int', 'Pagamenti', 0, ''],
    'split_payment' => ['Split payment', 'si_no', 'Pagamenti', 0, ''],
    'autorizzazione_fatturare' => ['Serve l\'autorizzazione a fatturare del committente (per esempio Autostrade per l\'Italia)', 'si_no', 'Pagamenti', 0, ''],
    'consegna_giorni' => ['Consegna dei lavori entro (giorni dalla stipula)', 'int', 'Tempi', 0, 'allegato II.14, art. 3'],
    'durata_giorni' => ['Durata dei lavori (giorni)', 'int', 'Tempi', 0, ''],
    'penale_permille' => ['Penale giornaliera (‰ dell\'importo)', 'dec', 'Tempi', 0, 'art. 126'],
    'penale_tetto' => ['Tetto delle penali (%)', 'pct', 'Tempi', 0, 'art. 126'],
    'garanzia_importo' => ['Garanzia definitiva (€)', 'euro', 'Garanzie', 0, 'art. 117'],
    'garanzia_scadenza' => ['Scadenza della garanzia definitiva', 'data', 'Garanzie', 0, ''],
    'garanzia_riduzioni' => ['Riduzioni della garanzia (certificazioni)', 'testo:255', 'Garanzie', 0, ''],
    'polizze' => ['Polizze (CAR, RCT/RCO…)', 'testo:500', 'Garanzie', 0, ''],
    'garanzia_saldo' => ['Garanzia sulla rata di saldo (€)', 'euro', 'Garanzie', 0, ''],
    'garanzia_saldo_scadenza' => ['Scadenza della garanzia sulla rata di saldo', 'data', 'Garanzie', 0, ''],
    'revisione' => ['Clausola di revisione prezzi', 'si_no', 'Revisione prezzi', 0, 'art. 60'],
    'revisione_indice' => ['Indice di riferimento', 'testo:160', 'Revisione prezzi', 0, ''],
    'revisione_soglia' => ['Soglia (%)', 'pct', 'Revisione prezzi', 0, ''],
    'chiusura' => ['Chiusura', 'scelta:collaudo|cre', 'Chiusura', 0, 'art. 116'],
    'capo_cantiere_id' => ['Nostro capo cantiere', 'dip', 'Figure', 0, ''],
];
const APL_SCELTE = ['collaudo' => 'Collaudo', 'cre' => 'Certificato di regolare esecuzione'];

function apl_sql_tipo(string $t): string
{
    return match (true) { str_starts_with($t, 'testo:') => 'VARCHAR(' . (int)substr($t, 6) . ')', $t === 'email' => 'VARCHAR(190)', $t === 'cuu' => 'CHAR(6)', $t === 'euro' => 'DECIMAL(14,2)',
        $t === 'pct' => 'DECIMAL(7,4)', $t === 'dec' => 'DECIMAL(7,3)', $t === 'int' => 'SMALLINT', $t === 'data' => 'DATE', $t === 'si_no' => 'TINYINT(1)', str_starts_with($t, 'scelta:') => 'VARCHAR(12)', $t === 'dip' => 'INT', default => 'VARCHAR(255)' };
}
function apl_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS soa_categorie (codice VARCHAR(8) NOT NULL PRIMARY KEY, nome VARCHAR(255) NOT NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS soa_classifiche (classifica VARCHAR(8) NOT NULL PRIMARY KEY, ordine TINYINT NOT NULL, importo_max DECIMAL(14,2) NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cpv (codice CHAR(10) NOT NULL PRIMARY KEY, descrizione VARCHAR(400) NOT NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS contratto_qualifiche (id INT AUTO_INCREMENT PRIMARY KEY, aq_id INT NULL, att_id INT NULL, soa VARCHAR(8) NULL, cpv CHAR(10) NULL, ruolo VARCHAR(16) NOT NULL,
        importo DECIMAL(14,2) NULL, classifica VARCHAR(8) NULL, ordine SMALLINT NOT NULL DEFAULT 0, KEY k_cq_aq (aq_id), KEY k_cq_att (att_id), KEY k_cq_soa (soa), KEY k_cq_cpv (cpv),
        CONSTRAINT fk_cq_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE, CONSTRAINT fk_cq_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE,
        CONSTRAINT fk_cq_soa FOREIGN KEY (soa) REFERENCES soa_categorie(codice), CONSTRAINT fk_cq_cpv FOREIGN KEY (cpv) REFERENCES cpv(codice), CONSTRAINT fk_cq_cl FOREIGN KEY (classifica) REFERENCES soa_classifiche(classifica),
        CONSTRAINT ck_cq_contr CHECK ((aq_id IS NULL) <> (att_id IS NULL)), CONSTRAINT ck_cq_cod CHECK ((soa IS NULL) <> (cpv IS NULL)), CONSTRAINT ck_cq_cl CHECK (classifica IS NULL OR soa IS NOT NULL)) $T");
    $col = []; foreach (APL_CAMPI as $c => [, $t]) $col[] = "$c " . apl_sql_tipo($t) . ' NULL';
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_appalto (id INT AUTO_INCREMENT PRIMARY KEY, aq_id INT NULL, att_id INT NULL, " . implode(', ', $col) . ", aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_app_aq (aq_id), UNIQUE KEY u_app_att (att_id), KEY k_app_capo (capo_cantiere_id),
        CONSTRAINT fk_app_aq FOREIGN KEY (aq_id) REFERENCES str_accordi_quadro(id) ON DELETE CASCADE, CONSTRAINT fk_app_att FOREIGN KEY (att_id) REFERENCES str_attuativi(id) ON DELETE CASCADE,
        CONSTRAINT fk_app_capo FOREIGN KEY (capo_cantiere_id) REFERENCES dipendenti(id) ON DELETE SET NULL, CONSTRAINT ck_app_contr CHECK ((aq_id IS NULL) <> (att_id IS NULL))) $T");
    $st = $pdo->prepare('INSERT INTO soa_categorie (codice, nome) VALUES (?, ?) ON DUPLICATE KEY UPDATE nome = VALUES(nome)'); foreach (APL_SOA as $c => $n) $st->execute([$c, $n]);
    $st = $pdo->prepare('INSERT INTO soa_classifiche (classifica, ordine, importo_max) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ordine = VALUES(ordine), importo_max = VALUES(importo_max)');
    $i = 0; foreach (APL_CLASSIFICHE as $c => $v) $st->execute([$c, ++$i, $v]);
}
function apl_attivo(): bool { return tabella_esiste('str_appalto'); }

/** Righe SOA/CPV di un contratto. */
function apl_qualifiche(string $t, int $id): array
{
    $st = db()->prepare('SELECT q.*, s.nome soa_nome, c.descrizione cpv_nome FROM contratto_qualifiche q LEFT JOIN soa_categorie s ON s.codice = q.soa LEFT JOIN cpv c ON c.codice = q.cpv WHERE q.' . ($t === 'aq' ? 'aq_id' : 'att_id') . ' = ? ORDER BY q.cpv IS NOT NULL, q.ordine, q.id');
    $st->execute([$id]);
    return array_map(fn($r) => ['tipo' => $r['soa'] !== null ? 'soa' : 'cpv', 'codice' => $r['soa'] ?? $r['cpv'], 'nome' => $r['soa_nome'] ?? $r['cpv_nome'] ?? '', 'ruolo' => $r['ruolo'],
        'importo' => $r['importo'] === null ? null : (float)$r['importo'], 'classifica' => $r['classifica'] ?? ''], $st->fetchAll());
}
function apl_valori(string $t, int $id): array
{
    $st = db()->prepare('SELECT * FROM str_appalto WHERE ' . ($t === 'aq' ? 'aq_id' : 'att_id') . ' = ?'); $st->execute([$id]); $r = $st->fetch() ?: [];
    $v = []; foreach (APL_CAMPI as $c => [, $tipo]) { $x = $r[$c] ?? null; $v[$c] = $x === null ? null : (in_array($tipo, ['euro', 'pct', 'dec'], true) ? (float)$x : (in_array($tipo, ['int', 'si_no', 'dip'], true) ? (int)$x : $x)); }
    return ['valori' => $v, 'aggiornato' => $r['aggiornato'] ?? '', 'aggiornatoDa' => $r['aggiornato_da'] ?? ''];
}
function apl_contatti(string $t, int $id): array
{
    $st = db()->prepare('SELECT nome, ruolo, email, telefono, note FROM contatti WHERE tipo = ? AND ref_id = ? ORDER BY ordine, id'); $st->execute(['str_' . $t, $id]);
    return $st->fetchAll();
}
/** Scheda: valori, qualifiche e figure; per l'attuativo anche quelli dell'accordo quadro (valgono dove l'attuativo non ne ha di propri). */
function apl_dati(string $t, int $id, int $az): array
{
    $out = ['campi' => array_map(fn($c, $x) => ['campo' => $c, 'etichetta' => $x[0], 'tipo' => $x[1], 'gruppo' => $x[2], 'soloAq' => $x[3], 'rif' => $x[4]], array_keys(APL_CAMPI), APL_CAMPI),
        'scelte' => APL_SCELTE, 'soa' => APL_SOA, 'classifiche' => array_keys(APL_CLASSIFICHE), 'ruoli' => APL_RUOLI, 'figure' => APL_FIGURE,
        'cpvCaricati' => (int)db()->query('SELECT COUNT(*) FROM cpv')->fetchColumn(), 'qualifiche' => apl_qualifiche($t, $id), 'contatti' => apl_contatti($t, $id)] + apl_valori($t, $id);
    $D = db()->prepare("SELECT d.id, CONCAT(d.cognome, ' ', d.nome) n FROM dipendenti d WHERE d.azienda_id = ? AND (d.stato = 'in_forza' OR d.id = ?) ORDER BY d.cognome, d.nome");
    $D->execute([$az, (int)($out['valori']['capo_cantiere_id'] ?? 0)]); $out['dipendenti'] = array_map(fn($r) => [(int)$r['id'], $r['n']], $D->fetchAll());
    if ($t === 'att') { $aq = (int)db()->query("SELECT COALESCE(aq_id, 0) FROM str_attuativi WHERE id = $id")->fetchColumn();
        if ($aq) { $A = apl_valori('aq', $aq); $out['aq'] = ['id' => $aq, 'codice' => (string)db()->query("SELECT codice FROM str_accordi_quadro WHERE id = $aq")->fetchColumn(), 'valori' => $A['valori'],
            'qualifiche' => apl_qualifiche('aq', $aq), 'contatti' => apl_contatti('aq', $aq)]; } }
    return $out;
}
function apl_num($v, string $cosa, float $min, float $max): ?float
{
    if ($v === null || $v === '') return null;
    $s = is_string($v) ? preg_replace('/\s|€|%/u', '', $v) : $v;
    if (is_string($s) && str_contains($s, ',')) $s = str_replace(',', '.', str_replace('.', '', $s));   // «1.234,56» all'italiana
    if (!is_numeric($s)) errore("$cosa: numero non valido."); $n = (float)$s; if ($n < $min || $n > $max) errore("$cosa: fuori dai limiti."); return $n;
}
function apl_salva(string $t, int $id, array $in, string $chi, int $az): void
{
    $pdo = db(); $V = []; $v0 = (array)($in['valori'] ?? []);
    foreach (APL_CAMPI as $c => [$lab, $tipo, , $soloAq]) {
        $x = $v0[$c] ?? null; if (is_string($x)) $x = trim($x); if ($x === null || $x === '' || ($soloAq && $t !== 'aq')) { $V[$c] = null; continue; }
        $V[$c] = match (true) {
            str_starts_with($tipo, 'testo:') => mb_substr((string)$x, 0, (int)substr($tipo, 6)),
            $tipo === 'email' => filter_var((string)$x, FILTER_VALIDATE_EMAIL) ? mb_substr((string)$x, 0, 190) : errore("$lab: indirizzo non valido."),
            $tipo === 'cuu' => preg_match('/^[A-Z0-9]{6}$/', strtoupper((string)$x)) ? strtoupper((string)$x) : errore("$lab: 6 caratteri (lettere e numeri)."),
            $tipo === 'euro' => apl_num($x, $lab, 0, 999999999999),
            $tipo === 'pct' => apl_num($x, $lab, 0, 100),
            $tipo === 'dec' => apl_num($x, $lab, 0, 1000),
            $tipo === 'int' => ($n = apl_num($x, $lab, 0, 32000)) === null ? null : (int)round($n),
            $tipo === 'data' => preg_match('/^\d{4}-\d\d-\d\d$/', (string)$x) ? $x : errore("$lab: data non valida."),
            $tipo === 'si_no' => (int)(bool)$x,
            str_starts_with($tipo, 'scelta:') => in_array($x, explode('|', substr($tipo, 7)), true) ? $x : errore("$lab: scelta non valida."),
            $tipo === 'dip' => (function () use ($x, $az, $lab) { $d = (int)$x; if (!db()->query("SELECT 1 FROM dipendenti WHERE id = $d AND azienda_id = $az")->fetchColumn()) errore("$lab: dipendente non trovato."); return $d; })(),
            default => null };
    }
    if (($V['sal_importo'] ?? null) !== null && ($V['sal_mesi'] ?? null) !== null) errore('Il SAL è a importo o a periodo: indica uno dei due.');
    $Q = []; $prev = ['soa' => 0, 'cpv' => 0]; $visti = [];
    foreach ((array)($in['qualifiche'] ?? []) as $i => $q) {
        $tq = ($q['tipo'] ?? '') === 'cpv' ? 'cpv' : 'soa'; $cod = trim((string)($q['codice'] ?? '')); if ($cod === '') continue;
        if ($tq === 'soa' && !isset(APL_SOA[$cod])) errore("Categoria SOA non valida: $cod.");
        if ($tq === 'cpv' && !$pdo->query('SELECT 1 FROM cpv WHERE codice = ' . $pdo->quote($cod))->fetchColumn()) errore("Codice CPV non presente nel vocabolario: $cod.");
        $ru = (string)($q['ruolo'] ?? ''); if (!isset(APL_RUOLI[$tq][$ru])) errore("Ruolo non valido per $cod.");
        if (in_array($ru, ['prevalente', 'principale'], true) && ++$prev[$tq] > 1) errore($tq === 'soa' ? 'Una sola categoria prevalente.' : 'Un solo CPV principale.');
        if (isset($visti["$tq$cod"])) errore("$cod è indicato due volte."); $visti["$tq$cod"] = 1;
        $cl = $tq === 'soa' ? trim((string)($q['classifica'] ?? '')) : ''; if ($cl !== '' && !array_key_exists($cl, APL_CLASSIFICHE)) errore("Classifica non valida per $cod.");
        $Q[] = [$tq === 'soa' ? $cod : null, $tq === 'cpv' ? $cod : null, $ru, apl_num($q['importo'] ?? null, "Importo di $cod", 0, 999999999999), $cl ?: null, $i];
    }
    $pdo->beginTransaction();
    $k = $t === 'aq' ? 'aq_id' : 'att_id';
    $cols = array_keys(APL_CAMPI);
    $pdo->prepare("INSERT INTO str_appalto ($k, " . implode(', ', $cols) . ', aggiornato, aggiornato_da) VALUES (?' . str_repeat(', ?', count($cols)) . ', UTC_TIMESTAMP(), ?) ON DUPLICATE KEY UPDATE '
        . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)) . ', aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')->execute(array_merge([$id], array_values($V), [$chi]));
    $pdo->prepare("DELETE FROM contratto_qualifiche WHERE $k = ?")->execute([$id]);
    $ins = $pdo->prepare("INSERT INTO contratto_qualifiche ($k, soa, cpv, ruolo, importo, classifica, ordine) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($Q as $q) $ins->execute(array_merge([$id], $q));
    contatti_salva('str_' . $t, $id, (array)($in['contatti'] ?? []));
    $pdo->commit();
}
/** Ricerca nel vocabolario CPV: per codice (inizio) o per parole della descrizione. */
function apl_cpv_cerca(string $q): array
{
    $q = trim($q); if ($q === '') return [];
    if (preg_match('/^\d{2,8}/', $q, $m)) { $st = db()->prepare('SELECT codice, descrizione FROM cpv WHERE codice LIKE ? ORDER BY codice LIMIT 40'); $st->execute([$m[0] . '%']); }
    else { $W = []; $P = []; foreach (array_slice(preg_split('/\s+/u', $q), 0, 5) as $w) { $W[] = 'descrizione LIKE ?'; $P[] = '%' . addcslashes($w, '%_\\') . '%'; }
        $st = db()->prepare('SELECT codice, descrizione FROM cpv WHERE ' . implode(' AND ', $W) . ' ORDER BY codice LIMIT 40'); $st->execute($P); }
    return array_map(fn($r) => [$r['codice'], $r['descrizione']], $st->fetchAll());
}
/** Caricamento del vocabolario CPV dal file ufficiale (letto nel browser): righe [codice «45233290-8», descrizione in italiano]. Aggiunge o aggiorna, non cancella. */
function apl_cpv_importa(array $righe): array
{
    $st = db()->prepare('INSERT INTO cpv (codice, descrizione) VALUES (?, ?) ON DUPLICATE KEY UPDATE descrizione = VALUES(descrizione)'); $n = 0; $scarti = 0;
    db()->beginTransaction();
    foreach (array_slice($righe, 0, 5000) as $r) { $c = trim((string)($r[0] ?? '')); $d = trim((string)($r[1] ?? ''));
        if (!preg_match('/^\d{8}-\d$/', $c) || $d === '') { $scarti++; continue; } $st->execute([$c, mb_substr($d, 0, 400)]); $n++; }
    db()->commit();
    return ['caricati' => $n, 'scarti' => $scarti, 'totale' => (int)db()->query('SELECT COUNT(*) FROM cpv')->fetchColumn()];
}
