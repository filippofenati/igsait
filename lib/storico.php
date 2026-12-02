<?php
/**
 * Storico delle modifiche alle anagrafiche: per ogni salvataggio o cancellazione registra chi, quando
 * e, campo per campo, il valore prima e dopo. Funziona senza toccare le singole azioni: prima dell'azione
 * si legge il record (storico_apri), quando l'azione risponde con successo si confronta (storico_chiudi, da json_out).
 */
if (!defined('PREVISTO')) { http_response_code(403); exit; }

/** azione => [tabella, come trovare l'id nella richiesta, è una cancellazione] */
const STORICO_AZIONI = [
    'cliente_salva' => ['clienti', 'id'], 'cliente_elimina' => ['clienti', 'id', true],
    'str_committente_salva' => ['clienti', 'id'],
    'str_fornitore_salva' => ['fornitori', 'id'], 'str_fornitore_elimina' => ['fornitori', 'id', true],
    'dipendente_salva' => ['dipendenti', 'id'], 'dipendente_elimina' => ['dipendenti', 'id', true],
    'destinazione_salva' => ['destinazioni', 'id'], 'destinazione_elimina' => ['destinazioni', 'id', true],
    'cantiere_salva' => ['cantieri', 'cantiere.id'], 'cantiere_elimina' => ['cantieri', 'id', true],
    'contratto_salva' => ['contratti', 'id'], 'contratto_elimina' => ['contratti', 'id', true], 'contratto_stato' => ['contratti', 'id'],
    'acc_utente_salva' => ['utenti', 'id'], 'acc_utente_elimina' => ['utenti', 'id', true],
    'art_salva' => ['articoli', 'id'], 'art_elimina' => ['articoli', 'id', true],
    'str_cantiere_salva' => ['cantieri', 'id'], 'str_cantiere_elimina' => ['cantieri', 'id', true],
];
/** tabelle gestite da tabella_salva / tabella_elimina */
const STORICO_TABELLE = ['piano_conti' => 'piano_conti', 'servizi' => 'servizi', 'frequenze' => 'frequenze_fatturazione', 'giustificativi' => 'giustificativi', 'articoli' => 'articoli'];
/** nome leggibile del record */
const STORICO_ETICHETTA = ['clienti' => 'ragione_sociale', 'fornitori' => 'ragione_sociale', 'dipendenti' => 'nominativo', 'destinazioni' => 'nome', 'cantieri' => 'descrizione',
    'contratti' => "CONCAT(numero, '/', anno, ' ', oggetto)", 'utenti' => 'username', 'articoli' => "CONCAT(codice, ' ', descrizione)",
    'piano_conti' => "CONCAT(codice, ' ', descrizione)", 'servizi' => 'nome', 'frequenze_fatturazione' => 'nome', 'giustificativi' => "CONCAT(codice, ' ', descrizione)"];
/** campi che non si registrano (tecnici) o di cui si annota solo che sono cambiati (testi lunghi, password) */
const STORICO_IGNORA = ['aggiornato', 'aggiornato_da', 'versione', 'creato', 'creato_da', 'nominativo_norm', 'ultimo_accesso', 'ore'];
const STORICO_SOLO_CAMBIO = ['password_hash' => 'password', 'sezioni' => 'testo del contratto (articoli)', 'allegati_doc' => 'allegati scritti', 'intestazione' => 'intestazione', 'clausole' => 'clausole'];

function storico_tabella_crea(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS storico_modifiche (id INT AUTO_INCREMENT PRIMARY KEY, quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', azienda_id INT NULL,
      tabella VARCHAR(40) NOT NULL, record_id INT NOT NULL, azione ENUM('nuovo','modifica','eliminato') NOT NULL, descrizione VARCHAR(255) NOT NULL DEFAULT '', modifiche MEDIUMTEXT NULL,
      KEY k_sm_rec (tabella, record_id), KEY k_sm_quando (quando), KEY k_sm_az (azienda_id)) $T");
}
/** Da dove leggere il record: la vista con i nomi di sempre se la tabella ha la testata nel motore documenti (es. contratti). */
function storico_sorgente(string $tab): string { return colonna_esiste($tab, 'testa_id') ? "v_$tab" : $tab; }
function storico_riga(string $tab, int $id): ?array
{
    if (!$id) return null;
    try { $st = db()->prepare("SELECT * FROM `" . storico_sorgente($tab) . "` WHERE id = ?"); $st->execute([$id]); return $st->fetch() ?: null; } catch (Throwable $e) { return null; }
}
/** Prima dell'azione: memorizza il record com'era. */
function storico_apri(string $azione): void
{
    $def = STORICO_AZIONI[$azione] ?? null; $in = null;
    if (!$def && in_array($azione, ['tabella_salva', 'tabella_elimina'], true)) {
        $in = input(); $tab = STORICO_TABELLE[$in['tabella'] ?? ''] ?? null;
        if (!$tab) return;
        $def = [$tab, 'id', $azione === 'tabella_elimina'];
    }
    if (!$def) return;
    try { $in = $in ?? input(); } catch (Throwable $e) { return; }
    $id = $in; foreach (explode('.', $def[1]) as $k) $id = is_array($id) ? ($id[$k] ?? 0) : 0;
    $GLOBALS['STORICO'] = ['tab' => $def[0], 'id' => (int)$id, 'elimina' => !empty($def[2]), 'prima' => storico_riga($def[0], (int)$id)];
}
/** Dopo l'azione riuscita: confronta e registra. */
function storico_chiudi($risposta): void
{
    $S = $GLOBALS['STORICO'] ?? null; unset($GLOBALS['STORICO']);
    if (!$S) return;
    try {
        $id = $S['id'] ?: (int)(is_array($risposta) ? ($risposta['id'] ?? 0) : 0);
        if (!$id) return;
        $dopo = $S['elimina'] ? null : storico_riga($S['tab'], $id);
        $prima = $S['prima'];
        if (!$prima && !$dopo) return;
        $azione = !$prima ? 'nuovo' : (!$dopo ? 'eliminato' : 'modifica');
        $mod = [];
        foreach (array_unique(array_merge(array_keys($prima ?? []), array_keys($dopo ?? []))) as $c) {
            if ($c === 'id' || in_array($c, STORICO_IGNORA, true)) continue;
            $a = $prima[$c] ?? null; $b = $dopo[$c] ?? null;
            if ($azione === 'modifica' && (string)$a === (string)$b) continue;
            if ($azione !== 'modifica' && ($azione === 'nuovo' ? $b : $a) === null) continue;
            if (isset(STORICO_SOLO_CAMBIO[$c])) { if ($azione === 'modifica') $mod[$c] = ['cambiato', 'cambiato']; continue; }
            $mod[$c] = [$a === null ? null : mb_substr((string)$a, 0, 500), $b === null ? null : mb_substr((string)$b, 0, 500)];
        }
        if ($azione === 'modifica' && !$mod) return;   // salvato senza cambiare nulla
        $et = STORICO_ETICHETTA[$S['tab']] ?? 'id';
        $r = $dopo ?? $prima; $desc = '';
        try { if ($dopo) { $st = db()->prepare("SELECT $et FROM `" . storico_sorgente($S['tab']) . "` WHERE id = ?"); $st->execute([$id]); $desc = (string)$st->fetchColumn(); } } catch (Throwable $e) {}
        if ($desc === '') { $k = preg_match('/^[a-z_]+$/', $et) ? $et : null; $desc = (string)($k ? ($r[$k] ?? '') : ($r['nome'] ?? $r['ragione_sociale'] ?? $r['descrizione'] ?? $r['codice'] ?? "#$id")); }
        $u = utente_corrente();
        $az = isset($r['azienda_id']) ? (int)$r['azienda_id'] : (int)($_SESSION['azienda'] ?? 0);
        db()->prepare('INSERT INTO storico_modifiche (quando, utente, azienda_id, tabella, record_id, azione, descrizione, modifiche) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$u['username'] ?? '', $az ?: null, $S['tab'], $id, $azione, mb_substr($desc, 0, 255), json_encode($mod, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { error_log('[storico] ' . $e->getMessage()); }   // lo storico non deve mai bloccare il lavoro
}
