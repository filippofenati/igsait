<?php
/**
 * Funzioni delle divisioni (v193): catalogo di tutte le funzioni del programma, con dove nascono (Facility, Strade o entrambe),
 * e quali sono accese in ogni divisione (Amministrazione → Funzioni delle divisioni).
 * - Una funzione nata in un tipo di divisione si può spegnere e riaccendere nelle divisioni di quel tipo.
 * - Una funzione dell'altro tipo di divisione è «da adattare»: lavora sui dati e sul modo di lavorare della sua divisione
 *   (per esempio la rilevazione ore di Facility sui contratti con budget ore). Si rende disponibile adattandola, una per volta.
 * Tabella divisioni_funzioni: solo le scelte fatte dall'amministratore; senza riga la funzione nativa è accesa.
 * Una funzione spenta vale «nessun accesso» per tutti, anche per l'amministratore generale (menu, pagine e API).
 */
declare(strict_types=1);

/** Azioni (permessi di dettaglio) e funzioni dell'app che seguono una sezione: spenta la sezione, sono spente anche loro. */
const FUNZ_SEZIONE = [
    'rilevazione_controllo' => 'rilevazione', 'rap_fatturabile' => 'rapportini', 'rap_fatturato' => 'rapportini', 'canoni_importi' => 'anagrafiche',
    'rda_prezzi' => 'rda', 'str_dip_sensibili' => 'str_personale', 'str_pagamenti' => 'str_eventi', 'str_hr_autorizza' => 'str_hr', 'documenti_pagamenti' => 'documenti_cicli',
    'str_doc_config' => 'str_documenti', 'str_importi' => 'str_contratti', 'app_condividi' => 'documenti',
];
/** Area di ogni sezione nella pagina (ordine delle aree = ordine qui). */
const FUNZ_AREE = [
    'Anagrafiche' => ['anagrafiche', 'str_anagrafiche', 'str_cantieri'],
    'Contratti e commerciale' => ['contratti', 'str_contratti', 'str_riserve', 'preventivi'],
    'Operativo' => ['str_programma', 'str_prestazioni', 'str_anomalie', 'str_sicurezza', 'str_segnaletica', 'segnalazioni', 'richieste', 'rapportini'],
    'Rilevazione ore e presenze' => ['rilevazione', 'paghe', 'str_controlroom', 'str_presenze'],
    'Personale' => ['str_personale', 'organigramma', 'note_spese', 'alloggi', 'str_ferie', 'str_eventi', 'str_selezione', 'str_hr'],
    'Mezzi e attrezzature' => ['str_officina', 'str_mezzi_doc', 'str_eventi_mezzi', 'str_gasolio'],
    'Acquisti e magazzino' => ['acq_anagrafiche', 'rda', 'listini_fornitori', 'documenti_cicli', 'contratti_passivi', 'str_magazzino', 'mag_chiusura', 'acq_ricevimento', 'sgi_nc', 'amm_nc', 'acq_tracciabilita', 'str_documenti'],
    'Contabilità e costi' => ['listini', 'rate', 'analitica', 'prj_analitica', 'str_costi', 'str_tariffe', 'str_analitica'],
    'Documenti e impostazioni' => ['documenti', 'pec', 'impostazioni'],
    'App IGSA lavoro (telefono)' => ['app_timbratura', 'app_programmazione', 'app_prestazione', 'app_officina', 'app_off_consegne', 'app_sicurezza', 'app_anomalie', 'app_documenti', 'app_mezzi', 'app_ferie', 'app_note_spese', 'app_pernotti', 'app_organigramma'],
];
/** Funzione che fa la stessa cosa nell'altro tipo di divisione, in un altro modo (solo come indicazione). */
const FUNZ_SIMILI = [
    'contratti' => 'str_contratti', 'str_contratti' => 'contratti', 'rilevazione' => 'str_presenze', 'str_presenze' => 'rilevazione', 'paghe' => 'str_presenze',
    'anagrafiche' => 'str_anagrafiche', 'str_anagrafiche' => 'anagrafiche', 'acq_anagrafiche' => 'str_anagrafiche', 'str_cantieri' => 'anagrafiche',
    'str_costi' => 'analitica', 'analitica' => 'str_analitica', 'str_analitica' => 'analitica',
];

/** Sezione a cui appartiene una funzione (la funzione stessa se è una sezione). */
function funz_sezione(string $f): string { return FUNZ_SEZIONE[$f] ?? $f; }
/** Tipi di divisione in cui la funzione nasce. */
function funz_native(string $f): array
{
    $n = [];
    if (isset(FUNZIONI[$f])) $n[] = 'facility';
    if (isset(FUNZIONI_STRADE[$f])) $n[] = 'strade';
    return $n;
}
/** Scelte dell'amministratore per una divisione: funzione => 0/1. */
function funz_scelte(int $div): array
{
    static $c = [];
    if (isset($c[$div])) return $c[$div];
    if (!tabella_esiste('divisioni_funzioni')) return $c[$div] = [];
    $st = db()->prepare('SELECT funzione, attiva FROM divisioni_funzioni WHERE divisione_id = ?'); $st->execute([$div]);
    return $c[$div] = array_map('intval', array_column($st->fetchAll(), 'attiva', 'funzione'));
}
/** Area della funzione (quella della sua sezione) per raggruppare le pagine. */
function funz_area(string $f): string
{
    $s = funz_sezione($f);
    foreach (FUNZ_AREE as $a => $L) if (in_array($s, $L, true)) return $a;
    return 'Altre';
}
/** true se la funzione (o la sua sezione) è accesa nella divisione. */
function funzione_attiva(int $div, string $codice, string $f): bool
{
    $s = funz_sezione($f);
    if (!in_array($codice, funz_native($f), true) || !in_array($codice, funz_native($s), true)) return false;   // dell'altro tipo di divisione: da adattare
    return (funz_scelte($div)[$s] ?? 1) === 1;
}
/** true se la funzione nasce in questo tipo di divisione ma l'amministratore l'ha spenta (lei o la sua sezione). */
function funzione_spenta(int $div, string $codice, string $f): bool
{
    if (!in_array($codice, funz_native($f), true)) return false;
    $S = funz_scelte($div); $s = funz_sezione($f);
    return ($S[$f] ?? 1) === 0 || ($s !== $f && in_array($codice, funz_native($s), true) && ($S[$s] ?? 1) === 0);
}
/** Funzioni della divisione (come funzioni_div) senza quelle spente. */
function funzioni_div_attive(int $div, string $codice): array
{
    return array_filter(funzioni_div($codice), fn($k) => funzione_attiva($div, $codice, $k), ARRAY_FILTER_USE_KEY);
}
/** Catalogo per la pagina: aree con le sezioni, dove nascono, azioni collegate e stato in ogni divisione indicata. */
function funz_catalogo(array $divisioni): array
{
    $TUTTE = FUNZIONI + FUNZIONI_STRADE;
    $azioni = [];
    foreach (FUNZ_SEZIONE as $a => $s) if (isset($TUTTE[$a])) $azioni[$s][] = $TUTTE[$a][0];
    $out = [];
    foreach (FUNZ_AREE as $area => $L) {
        $voci = [];
        foreach ($L as $k) {
            if (!isset($TUTTE[$k])) continue;
            $stato = [];
            foreach ($divisioni as $d) {
                $nat = in_array($d['codice'], funz_native($k), true);
                $stato[(string)$d['id']] = $nat ? ((funz_scelte((int)$d['id'])[$k] ?? 1) ? 'accesa' : 'spenta') : 'da_adattare';
            }
            $sim = FUNZ_SIMILI[$k] ?? '';
            $voci[] = ['chiave' => $k, 'nome' => $TUTTE[$k][0], 'nasce' => funz_native($k), 'azioni' => $azioni[$k] ?? [], 'simile' => $sim && isset($TUTTE[$sim]) ? $TUTTE[$sim][0] : '', 'stato' => $stato];
        }
        if ($voci) $out[] = ['area' => $area, 'voci' => $voci];
    }
    return $out;
}

/** v122: tabella delle scelte. */
function funz_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS divisioni_funzioni (
      divisione_id INT NOT NULL, funzione VARCHAR(40) NOT NULL, attiva TINYINT(1) NOT NULL DEFAULT 1,
      aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      PRIMARY KEY (divisione_id, funzione),
      CONSTRAINT fk_divf_div FOREIGN KEY (divisione_id) REFERENCES divisioni(id) ON DELETE CASCADE,
      CONSTRAINT ck_b_divisioni_funzioni_attiva CHECK (attiva IN (0, 1))) $T");
}
