<?php
/**
 * v252: informazioni dal portale Autostrade (AGE) sul tratto della squadra programmata, scelte in base al tipo di lavorazione.
 * Tabella di conversione str_tipi_lav_age (tipo di lavorazione → livelli del portale); copia dei dati letti in str_prog_age (una per squadra),
 * così il caposquadra li vede anche se il portale è lento. Si legge soltanto, si mostrano solo i campi del portale (con le loro etichette):
 * niente di calcolato o inventato, salvo la distanza dal tratto. Solo per i committenti che usano il portale (comm_age).
 */
if (!defined('PREVISTO')) exit;

/** Livelli del portale: chiave => [nome, descrizione]. */
const AGEI_LIVELLI = [
    'barriere' => ['Barriere di sicurezza', 'tipologico, funzione (spartitraffico, bordo laterale, opere d\'arte), materiale, norma o catalogo, produttore, km, lunghezza, ultima ispezione'],
    'opere' => ['Opere d\'arte', 'ponti, viadotti, sottovia, cavalcavia, gallerie e opere minori'],
    'idrauliche' => ['Opere idrauliche', 'tombini e attraversamenti idraulici'],
    'geotecnica' => ['Opere geotecniche e presidi', 'presidi geotecnici, opere strutturali, paramassi, reti in aderenza, monitoraggi'],
    'verde' => ['Aree verdi', 'aree a verde di carreggiate, svincoli e aree'],
    'fitostatico' => ['Rilievo fitostatico', 'piante con la propensione al cedimento'],
    'recinzioni' => ['Recinzioni', 'reti e altri tipi di recinzione'],
    'interferenze' => ['Interferenze', 'linee elettriche aeree, attraversamenti e parallelismi di servizi'],
    'intersezioni' => ['Intersezioni', 'strade, ferrovie e fiumi che incrociano l\'autostrada'],
    'rischio_idraulico' => ['Rischio idraulico', 'sottovia allagabili e rischi puntuali'],
    'antirumore' => ['Barriere antirumore', 'interventi e barriere antirumore'],
    'impianti' => ['Impianti e segnaletica', 'colonnine SOS, PMV, telecamere, tutor, pali, segnaletica verticale'],
    'piazzole' => ['Piazzole e aree', 'piazzole di sosta e di servizio, aree di servizio e di parcheggio'],
    'planimetria' => ['Curve, dossi e pendenze', 'andamento planimetrico e altimetrico'],
    'siv' => ['Cantieri SIV', 'lavori programmati di Autostrade nel tratto'],
    'piani' => ['Piani nazionali', 'interventi dei piani nazionali di Autostrade'],
];
/** Tipi di oggetto della ricerca generale del portale → livello (uguale o, con «*», inizio del codice). */
const AGEI_TIPI = ['OPE_MAG' => 'opere', 'OPE_MIN*' => 'opere', 'OPE_SD*' => 'opere', 'SVR*' => 'opere', 'GA' => 'opere', 'GAL*' => 'opere', 'OPE_IDR*' => 'idrauliche',
    'PG' => 'geotecnica', 'SS' => 'geotecnica', 'PAR*' => 'geotecnica', 'IN_*' => 'geotecnica', 'PI_*' => 'geotecnica', 'VER_*' => 'verde', 'RIL_FIT*' => 'fitostatico',
    'RECINZIONI' => 'recinzioni', 'REC_*' => 'recinzioni', 'ITF' => 'interferenze', 'INT_AER' => 'interferenze', 'interferenze*' => 'interferenze', 'VIA_INT*' => 'intersezioni',
    'RIS_*' => 'rischio_idraulico', 'ANTIRUMORE' => 'antirumore', 'AS_SOS' => 'impianti', 'IMP_*' => 'impianti', 'PMV*' => 'impianti', 'SEG' => 'impianti', 'TUT' => 'impianti', 'PAL_*' => 'impianti',
    'PSO' => 'piazzole', 'PSE' => 'piazzole', 'ADS' => 'piazzole', 'ADP' => 'piazzole', 'PLA' => 'planimetria', 'ALT' => 'planimetria', 'CNT_SIV' => 'siv', 'PIANI_NAZ' => 'piani'];
/** Nome dei tipi di oggetto del portale (uguale o, con «*», inizio del codice). */
const AGEI_NOMI = ['OPE_MAG' => 'Ponte, viadotto o sottovia', 'OPE_MIN*' => 'Opera minore', 'OPE_SD*' => 'Opera stradale', 'SVR*' => 'Cavalcavia', 'GA' => 'Galleria', 'GAL*' => 'Galleria',
    'OPE_IDR*' => 'Opera idraulica', 'PG' => 'Presidio geotecnico', 'SS' => 'Opera strutturale', 'PAR*' => 'Presidio roccioso', 'IN_*' => 'Inclinometro', 'PI_*' => 'Piezometro', 'VER_*' => 'Area verde',
    'RIL_FIT*' => 'Pianta (rilievo fitostatico)', 'RECINZIONI' => 'Recinzione', 'REC_*' => 'Recinzione', 'ITF' => 'Interferenza', 'INT_AER' => 'Linea aerea', 'interferenze*' => 'Interferenza',
    'VIA_INT*' => 'Intersezione', 'RIS_NP' => 'Rischio di allagamento', 'RIS_*' => 'Rischio idraulico', 'ANTIRUMORE' => 'Antirumore', 'AS_SOS' => 'Colonnina SOS', 'IMP_TEL' => 'Telecamera',
    'IMP_*' => 'Impianto', 'PMV*' => 'Pannello a messaggio variabile', 'SEG' => 'Segnaletica verticale', 'TUT' => 'Tutor', 'PAL_*' => 'Palo', 'PSO' => 'Piazzola di sosta', 'PSE' => 'Piazzola di servizio',
    'ADS' => 'Area di servizio', 'ADP' => 'Area di parcheggio', 'PLA' => 'Planimetria', 'ALT' => 'Altimetria', 'CNT_SIV' => 'Cantiere SIV', 'PIANI_NAZ' => 'Piano nazionale'];
/** Etichette dei campi del portale che si mostrano (gli altri sono codici tecnici). */
const AGEI_CAMPI = ['T_DEN_UFF' => 'Denominazione', 'T_DEN_CNV' => 'Nome', 'T_DEN' => 'Denominazione', 'T_DES' => 'Descrizione', 'C_OPE_UTE' => 'Codice opera', 'C_TIP' => 'Tipo',
    'C_CAT_1' => 'Tipologico', 'C_CAT_SMP' => 'Tipo', 'T_DES_LAV' => 'Lavori', 'D_ORA_NST_PRE' => 'Inizio previsto', 'D_ORA_RMZ_PRE' => 'Fine prevista', 'N_PRG_CAN' => 'Numero SIV',
    'N_KMA_CHAR' => 'km', 'T_DIR' => 'Andamento', 'N_PND_CAL' => 'Pendenza trasversale %', 'N_PND_LON' => 'Pendenza longitudinale %', 'T_NOM_PRG' => 'Progetto', 'T_NOM_INT' => 'Intervento',
    'C_SOT_INT' => 'Tipo di intervento', 'T_TIP_MAT' => 'Materiale', 'T_DES_ARE' => 'Piano', 'TIP_OBJ_ITF' => 'Tipo di interferenza', 'T_NOT' => 'Note'];
/** Campi delle barriere di sicurezza (scheda del portale). */
const AGEI_BARRIERE = ['C_BAR' => 'Codice barriera', 'T_DES_MIT' => 'Funzione', 'T_LAT' => 'Lato', 'C_CAT_1' => 'Tipologico', 'C_CAT_SMP' => 'Tipo', 'T_DES' => 'Continuità',
    'T_MAT' => 'Materiale', 'T_TIP' => 'Tipologia', 'T_DOV' => 'Posata su', 'T_SUP' => 'Supporto', 'C_CLS' => 'Classe', 'T_NMA' => 'Norma o catalogo', 'T_PRD' => 'Produttore',
    'T_MAR_CE' => 'Marcatura CE', 'T_NUM_OMO' => 'Omologazione', 'T_NOT_CAT' => 'Note del catalogo', 'N_KMA_INI_FIN_CHAR' => 'km (da / a)', 'N_LUN' => 'Lunghezza (m)', 'T_DEN_OPE' => 'Opera d\'arte',
    'N_LIM_VEL' => 'Limite di velocità', 'D_ULT_ISP' => 'Ultima ispezione', 'T_RIL_ARA' => 'Rilievo', 'D_AGG' => 'Aggiornata il', 'T_NOT' => 'Note'];
/** Tabella di conversione proposta all'inizio (per nome del tipo di lavorazione, in minuscolo): si modifica in Squadre tipo → «Dati dal portale». */
const AGEI_PROPOSTA = [
    'ripristino barriere' => ['barriere', 'opere', 'siv', 'piani', 'interferenze', 'intersezioni'],
    'sostituzione new jersey' => ['barriere', 'opere', 'siv', 'piani', 'interferenze', 'intersezioni'],
    'disgaggio' => ['opere', 'geotecnica', 'siv', 'interferenze', 'intersezioni', 'rischio_idraulico', 'recinzioni'],
    'frane e scarpate' => ['opere', 'geotecnica', 'siv', 'interferenze', 'intersezioni', 'rischio_idraulico', 'recinzioni'],
    'sfalcio banchina' => ['verde', 'opere', 'barriere', 'impianti', 'recinzioni', 'interferenze', 'piazzole'],
    'sfalcio totale' => ['verde', 'opere', 'barriere', 'impianti', 'recinzioni', 'interferenze', 'piazzole'],
    'diserbo' => ['verde', 'opere', 'barriere', 'impianti', 'recinzioni', 'interferenze', 'piazzole'],
    'tosature aree di servizio' => ['verde', 'piazzole', 'impianti'],
    'potature e abbattimento piante' => ['fitostatico', 'verde', 'interferenze', 'recinzioni', 'opere'],
    'ripristino recinzione' => ['recinzioni', 'verde', 'interferenze', 'opere'],
    'spurgo pozzetti, canalette e fossi' => ['idrauliche', 'rischio_idraulico', 'opere', 'intersezioni'],
    'pulizia margini e spartitraffico' => ['barriere', 'piazzole', 'impianti'],
    'ripristino pavimentazione' => ['siv', 'piani', 'planimetria', 'opere'],
    'segnaletica' => ['impianti', 'planimetria', 'piazzole', 'siv'],
    'servizio invernale' => ['opere', 'planimetria', 'impianti'],
    'pulizia piazzole e aree di servizio' => ['piazzole', 'impianti'],
    'opere civili e fabbricati' => ['opere', 'interferenze'],
    'lavaggio' => ['opere', 'impianti'],
];

function agei_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_tipi_lav_age (tipo_lavorazione_id INT NOT NULL, livello VARCHAR(30) NOT NULL, PRIMARY KEY (tipo_lavorazione_id, livello),
        CONSTRAINT fk_tla_tipo FOREIGN KEY (tipo_lavorazione_id) REFERENCES str_tipi_lavorazione(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_prog_age (squadra_id INT NOT NULL PRIMARY KEY, quando DATETIME NOT NULL, chi VARCHAR(60) NOT NULL DEFAULT '', firma VARCHAR(255) NOT NULL DEFAULT '',
        dati MEDIUMTEXT NOT NULL, CONSTRAINT fk_pag_sq FOREIGN KEY (squadra_id) REFERENCES str_prog_squadre(id) ON DELETE CASCADE) $T");
    if (tabella_esiste('str_tipi_lavorazione') && !(int)$pdo->query('SELECT COUNT(*) FROM str_tipi_lav_age')->fetchColumn()) {   // proposta iniziale per nome
        $ins = $pdo->prepare('INSERT IGNORE INTO str_tipi_lav_age (tipo_lavorazione_id, livello) VALUES (?, ?)');
        foreach ($pdo->query('SELECT id, nome FROM str_tipi_lavorazione')->fetchAll() as $t) foreach (AGEI_PROPOSTA[mb_strtolower(trim($t['nome']))] ?? [] as $l) $ins->execute([(int)$t['id'], $l]);
    }
}

/** Livelli scelti per un tipo di lavorazione. */
function agei_livelli_tipo(int $tipo): array
{
    if (!$tipo || !tabella_esiste('str_tipi_lav_age')) return [];
    $L = db()->query("SELECT livello FROM str_tipi_lav_age WHERE tipo_lavorazione_id = $tipo")->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter(array_keys(AGEI_LIVELLI), fn($k) => in_array($k, $L, true)));   // nell'ordine dei livelli
}
function agei_livello_di(string $tipoObj): ?string { return agei_cerca(AGEI_TIPI, $tipoObj); }
function agei_cerca(array $M, string $tipoObj): ?string
{
    foreach ($M as $k => $l) if (str_ends_with($k, '*') ? str_starts_with($tipoObj, substr($k, 0, -1)) : $tipoObj === $k) return $l;
    return null;
}

/** Squadra con posizione, cantiere, committente e tipo di lavorazione. */
function agei_squadra(int $sid): array
{
    $st = db()->prepare('SELECT s.*, k.committente_id kcom, k.tipo_lavorazione_id ktl, t.nome tipo_nome, a.codice aut FROM v_str_prog_squadre s LEFT JOIN v_cantieri_strade k ON k.id = s.cantiere_id
        LEFT JOIN str_tipi_lavorazione t ON t.id = k.tipo_lavorazione_id LEFT JOIN str_autostrade a ON a.id = s.autostrada_id WHERE s.id = ?');
    $st->execute([$sid]); $s = $st->fetch(); if (!$s) errore('Squadra non trovata.', 404);
    return $s;
}
/** Tratto del cantiere: km minimo e massimo tra testata, punto di lavoro e fine; firma per capire se la copia è ancora valida. */
function agei_tratto(array $s, array $liv): array
{
    $km = array_values(array_filter([$s['pkm_da'], $s['pkm_lavoro'], $s['pkm_a']], fn($v) => $v !== null && $v !== ''));
    $km = array_map('floatval', $km);
    $t = ['aut' => (string)($s['aut'] ?? ''), 'verso' => in_array($s['carreggiata'], ['crescente', 'decrescente'], true) ? $s['carreggiata'] : ($s['autostrada_id'] ? sg_verso((int)$s['autostrada_id'], (string)$s['carreggiata']) : ''), 'da' => $km ? min($km) : null, 'a' => $km ? max($km) : null,
        'coord' => array_values(array_filter([[$s['latitudine'], $s['longitudine']], [$s['lat_lavoro'], $s['lon_lavoro']], [$s['latitudine_fine'], $s['longitudine_fine']]], fn($p) => $p[0] !== null && $p[1] !== null))];
    if ($t['da'] !== null && $t['a'] - $t['da'] < 0.2) { $c = ($t['da'] + $t['a']) / 2; $t['da'] = $c - 0.1; $t['a'] = $c + 0.1; }   // almeno 200 m
    $t['firma'] = implode('|', [$t['aut'], $t['verso'], $t['da'], $t['a'], json_encode($t['coord']), implode(',', $liv)]);
    return $t;
}

/** Copia salvata e stato (per la scheda della squadra). */
function agei_dati(int $sid): array
{
    $s = agei_squadra($sid); $liv = agei_livelli_tipo((int)$s['ktl']); $t = agei_tratto($s, $liv);
    $c = db()->query("SELECT quando, chi, firma, dati FROM str_prog_age WHERE squadra_id = $sid")->fetch();
    return ['portale' => comm_age((int)$s['kcom']), 'tipo' => (string)($s['tipo_nome'] ?? ''), 'tipoId' => (int)$s['ktl'], 'livelli' => array_map(fn($k) => ['codice' => $k, 'nome' => AGEI_LIVELLI[$k][0]], $liv),
        'posizione' => $t['da'] !== null || $t['coord'], 'copia' => $c ? ['quando' => $c['quando'], 'chi' => $c['chi'], 'superata' => $c['firma'] !== $t['firma'], 'dati' => json_decode($c['dati'], true)] : null];
}

/**
 * Legge dal portale i livelli del tipo di lavorazione sul tratto e salva la copia.
 * Punti del tratto ogni 400 m circa (massimo 12): ricerca generale del portale entro 250 m; barriere di sicurezza dal livello delle barriere (rettangolo del tratto),
 * solo quelle della carreggiata del cantiere o spartitraffico e con i km dentro il tratto.
 */
function agei_aggiorna(int $sid, string $chi): array
{
    $s = agei_squadra($sid);
    if (!comm_age((int)$s['kcom'])) errore('Per questo committente il portale Autostrade non si usa (o il collegamento non è impostato).');
    $liv = agei_livelli_tipo((int)$s['ktl']); if (!$liv) errore('Per il tipo di lavorazione del cantiere non è scelto nessun dato del portale (Squadre tipo → Dati dal portale).');
    $t = agei_tratto($s, $liv); $out = agei_leggi($t, $liv);
    db()->prepare('INSERT INTO str_prog_age (squadra_id, quando, chi, firma, dati) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?) ON DUPLICATE KEY UPDATE quando = VALUES(quando), chi = VALUES(chi), firma = VALUES(firma), dati = VALUES(dati)')
        ->execute([$sid, mb_substr($chi, 0, 60), mb_substr($t['firma'], 0, 255), json_encode($out, JSON_UNESCAPED_UNICODE)]);
    return agei_dati($sid);
}
/** Lettura dal portale dei livelli $liv sul tratto $t (vedi agei_tratto). */
function agei_leggi(array $t, array $liv): array
{
    @set_time_limit(300);
    // punti del tratto
    $P = []; $per = '';
    if ($t['da'] !== null && $t['aut'] !== '') {
        $n = max(2, min(12, (int)ceil(($t['a'] - $t['da']) / 0.4) + 1));
        for ($i = 0; $i < $n; $i++) { $km = $t['da'] + ($t['a'] - $t['da']) * $i / ($n - 1);
            $g = age_km_coord($t['aut'], $km, $t['verso']); if ($g) { $P[] = [(float)$g['lat'], (float)$g['lon'], round($km, 3)]; if (!empty($g['per'])) $per = (string)$g['per']; } }
    }
    if (!$P) foreach ($t['coord'] as $c) $P[] = [(float)$c[0], (float)$c[1], null];
    if (!$P) errore('Manca la posizione del cantiere (autostrada e km, o coordinate): inseriscila in «Luogo e segnaletica».');
    $out = ['tratto' => ['autostrada' => $t['aut'], 'verso' => $t['verso'], 'da' => $t['da'] !== null ? round($t['da'], 3) : null, 'a' => $t['a'] !== null ? round($t['a'], 3) : null, 'punti' => count($P)], 'livelli' => []];
    foreach ($liv as $l) $out['livelli'][$l] = [];
    // ricerca generale entro 250 m da ogni punto (oggetti di tutti i livelli tranne le barriere, che hanno il livello dettagliato)
    $altri = array_diff($liv, ['barriere']);
    if ($altri) { $visti = [];
        foreach ($P as $ip => [$la, $lo]) foreach ((array)age_json('lanciaSearchGeneraleByCoords.php', ['LAT' => $la, 'LON' => $lo, 'DIST' => 250], false) as $o) {
            $tipo = (string)($o['TIPO_OBJ'] ?? ''); $l = agei_livello_di($tipo); if (!$l || !in_array($l, $altri, true)) continue;
            $campi = []; foreach (AGEI_CAMPI as $c => $et) { $v = $o[$c] ?? null; if (is_scalar($v) && trim((string)$v) !== '' && trim((string)$v) !== '-') $campi[$et] = trim((string)$v); }
            $campi = array_unique($campi);   // la stessa denominazione in due campi si mostra una volta
            $nome = agei_cerca(AGEI_NOMI, $tipo) ?? $tipo;
            // lo stesso elemento può tornare da più punti o sotto più tipi (es. un'intersezione come strada, ferrovia e fiume): si tiene una volta, alla distanza minore
            $k = $l . '|' . ($campi ? json_encode($campi) : $nome . ($o['C_OBJ_RIC'] ?? $o['C_OPE'] ?? '')); $d = (int)round((float)($o['DIST'] ?? 0));
            if (isset($visti[$k])) { $x = &$out['livelli'][$l][$visti[$k]]; if ($d < $x['distanza']) { $x['distanza'] = $d; $x['punto'] = $ip; } unset($x); continue; }
            $out['livelli'][$l][] = ['tipo' => $tipo, 'nome' => $nome, 'distanza' => $d, 'punto' => $ip, 'campi' => $campi]; $visti[$k] = count($out['livelli'][$l]) - 1;
        }
        foreach ($out['livelli'] as &$L) usort($L, fn($a, $b) => ($a['punto'] ?? 0) <=> ($b['punto'] ?? 0) ?: $a['distanza'] <=> $b['distanza']); unset($L);   // nel verso del tratto
        foreach ($out['livelli'] as &$L) foreach ($L as &$x) { $x['km'] = $P[$x['punto'] ?? 0][2] ?? null; unset($x['punto']); } unset($L, $x);   // km del punto del tratto più vicino
    }
    if (in_array('barriere', $liv, true)) {
        $la = array_column($P, 0); $lo = array_column($P, 1); $m = 0.0015; $visti = [];
        foreach ((array)age_json('lanciaRecuperaListaBarriereGeom.php', ['LATNE' => max($la) + $m, 'LNGNE' => max($lo) + $m, 'LATSW' => min($la) - $m, 'LNGSW' => min($lo) - $m], false) as $b) {
            if (isset($visti[$b['C_BAR'] ?? ''])) continue; $visti[$b['C_BAR'] ?? ''] = 1;
            $sparti = stripos((string)($b['T_DES_MIT'] ?? ''), 'spartitraffico') !== false;
            if ($per !== '' && (string)($b['C_PER'] ?? '') !== $per && !$sparti) continue;   // l'altra carreggiata
            $k1 = (float)($b['N_KMA_INI'] ?? 0); $k2 = (float)($b['N_KMA_FIN'] ?? 0);
            if ($t['da'] !== null && (max($k1, $k2) < $t['da'] - 0.05 || min($k1, $k2) > $t['a'] + 0.05)) continue;   // fuori dal tratto
            $campi = []; foreach (AGEI_BARRIERE as $c => $et) { $v = $b[$c] ?? null; if (is_scalar($v) && trim((string)$v) !== '' && trim((string)$v) !== '-') $campi[$et] = trim((string)$v); }
            if (($b['C_CAT_1'] ?? '') === 'assenza') $campi = ['Tipologico' => 'tratto senza barriera'] + array_intersect_key($campi, ['km (da / a)' => 1, 'Lunghezza (m)' => 1, 'Codice barriera' => 1]);
            $cat = str_replace(' ', '', (string)($b['C_CAT'] ?? $b['C_CAT_1'] ?? ''));
            $out['livelli']['barriere'][] = ['tipo' => 'BARRIERE', 'nome' => 'Barriera di sicurezza', 'km' => min($k1, $k2), 'cat' => $cat, 'campi' => $campi];
        }
        usort($out['livelli']['barriere'], fn($a, $b) => $a['km'] <=> $b['km']);
        // v253: documenti del tipologico sul portale (scheda, manuale di installazione, disegno): si scaricano solo quando si aprono
        $out['documenti'] = [];
        foreach (array_unique(array_column($out['livelli']['barriere'], 'cat')) as $cat) {
            if (!preg_match('/^[A-Za-z0-9._\-]{1,40}$/', $cat) || in_array(strtolower($cat), ['assenza', 'muro', 'varco', 'assorbitore'], true)) continue;
            try { $e = (array)age_json('lanciaRecuperaDocExist.php', ['C_CAT' => $cat], false); } catch (Throwable $x) { continue; }
            $dc = array_filter(['scheda' => !empty($e['PDF']) || !empty($e['TIF']), 'manuale' => !empty($e['MI_']), 'disegno' => !empty($e['DIS_'])]);
            if ($dc) $out['documenti'][$cat] = ['doc' => array_keys($dc), 'pdf' => !empty($e['PDF'])];
        }
    }
    return $out;
}

/** Tabella di conversione per la pagina Squadre tipo. */
function agei_tabella(int $az): array
{
    $M = []; if (tabella_esiste('str_tipi_lav_age')) foreach (db()->query("SELECT a.tipo_lavorazione_id, a.livello FROM str_tipi_lav_age a JOIN str_tipi_lavorazione t ON t.id = a.tipo_lavorazione_id WHERE t.azienda_id = $az") as $r) $M[(int)$r['tipo_lavorazione_id']][] = $r['livello'];
    return ['livelli' => array_map(fn($k, $v) => ['codice' => $k, 'nome' => $v[0], 'descrizione' => $v[1]], array_keys(AGEI_LIVELLI), AGEI_LIVELLI), 'scelte' => (object)$M];
}
function agei_tabella_salva(int $tipo, array $livelli): void
{
    $pdo = db(); $pdo->prepare('DELETE FROM str_tipi_lav_age WHERE tipo_lavorazione_id = ?')->execute([$tipo]);
    $ins = $pdo->prepare('INSERT INTO str_tipi_lav_age (tipo_lavorazione_id, livello) VALUES (?, ?)');
    foreach (array_unique($livelli) as $l) if (isset(AGEI_LIVELLI[$l])) $ins->execute([$tipo, $l]);
}

/** Nomi dei documenti del tipologico. */
const AGEI_DOC = ['scheda' => 'Scheda del tipologico', 'manuale' => 'Manuale di installazione', 'disegno' => 'Disegno'];
/**
 * v253: documento del tipologico di una barriera del tratto, preso dal portale al momento e passato al browser o all'app (non si salva sul server).
 * Solo per i tipologici e i documenti che il portale ha indicato nella lettura salvata della squadra.
 */
function agei_doc(int $sid, string $cat, string $doc): void
{
    $c = db()->query("SELECT dati FROM str_prog_age WHERE squadra_id = $sid")->fetchColumn(); $D = $c ? json_decode($c, true) : null;
    $dc = $D['documenti'][$cat] ?? null; if (!$dc || !isset(AGEI_DOC[$doc]) || !in_array($doc, (array)($dc['doc'] ?? []), true)) errore('Documento non disponibile per questa squadra.', 404);
    [$mime, $corpo] = agei_doc_scarica($cat, $doc, !empty($dc['pdf']));
    $nome = AGEI_DOC[$doc] . ' ' . $cat . ($mime === 'image/png' ? '.png' : '.pdf');
    header('Content-Type: ' . $mime); header('Content-Length: ' . strlen($corpo)); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($nome));
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=3600'); echo $corpo; exit;
}
/** Scarica dal portale il documento di un tipologico: [mime, contenuto]. */
function agei_doc_scarica(string $cat, string $doc, bool $pdf): array
{
    if (!preg_match('/^[A-Za-z0-9._\-]{1,40}$/', $cat) || !isset(AGEI_DOC[$doc])) errore('Documento non valido.');
    $url = $doc === 'scheda' ? '/AGE/barriere_tif/' . $cat . ($pdf ? '.pdf' : '.png') : '/AGE/barriere_tif/MANUALI/' . ($doc === 'manuale' ? 'MI_' : 'DIS_') . $cat . '.pdf';
    @set_time_limit(180);
    for ($i = 0; $i < 2; $i++) {
        $r = age_http($url);
        if ($r['codice'] === 200 && !str_contains($r['tipo'], 'html')) break;
        if ($i === 0) age_accedi();   // sessione scaduta: nuovo accesso e riprova
    }
    if ($r['codice'] !== 200 || str_contains($r['tipo'], 'html')) errore('Il portale Autostrade non ha restituito il documento.', 502);
    return [str_contains($r['tipo'], 'png') ? 'image/png' : (str_contains($r['tipo'], 'pdf') ? 'application/pdf' : 'application/octet-stream'), $r['corpo']];
}
