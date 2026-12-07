<?php
/**
 * Flussi autorizzativi dei documenti (v213): un flusso per tipo di documento e per divisione (Amministrazione → Flussi autorizzativi),
 * con i passi della tabella `flussi` (come acquisti e ferie): il primo passo di tipo «richiesta» dice chi propone, i passi di tipo
 * «autorizzazione» chi autorizza (ruoli, uno o tutti, soglie di importo). Stati del documento (md_teste.stato):
 * in_autorizzazione (passo md_teste.passo_aut) → autorizzato | rifiutato; lo storico è in md_approvazioni.
 * Tipi con il flusso: listini dei fornitori (v213); contratti passivi (v215, soglie sul valore del contratto).
 */
declare(strict_types=1);

/** Tipi di flusso dei documenti: codice del flusso => [nome, tipo di documento, pagina (link delle notifiche)]. */
const FLUSSI_DOC = [
    'listini' => ['Listini dei fornitori', 'LIF', '#lisforn/'],
    'contratti_passivi' => ['Contratti passivi', 'CP', '#strcontrpass/'],   // v215
    'pernotti' => ['Richieste di pernotto', 'RPN', '#stralloggi/'],   // v223
];
const FLUSSO_DOC_AZIONI = ['proponi' => 'Proposto', 'approva' => 'Approvato', 'rifiuta' => 'Rifiutato'];

/** v213: stato di autorizzazione del documento e storico (chi, quando, passo, nota). */
function flussi_doc_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('md_teste', 'passo_aut')) $pdo->exec('ALTER TABLE md_teste ADD passo_aut TINYINT NULL AFTER stato, ADD data_fine DATE NULL AFTER data');
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_approvazioni (id INT AUTO_INCREMENT PRIMARY KEY, testa_id INT NOT NULL, quando DATETIME NOT NULL, utente_id INT NULL, utente VARCHAR(60) NOT NULL,
        azione ENUM('proponi','approva','rifiuta') NOT NULL, passo TINYINT NULL, nota VARCHAR(1000) NOT NULL DEFAULT '', KEY k_mda (testa_id, id),
        CONSTRAINT fk_mda_t FOREIGN KEY (testa_id) REFERENCES md_teste(id) ON DELETE CASCADE, CONSTRAINT fk_mda_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL) $T");
}

/** Passi del flusso del tipo nella divisione (salvati in Flussi autorizzativi, altrimenti la proposta). */
function flusso_doc(int $div, string $tipo): array
{
    $st = db()->prepare('SELECT passi FROM flussi WHERE divisione_id = ? AND tipo = ?'); $st->execute([$div, $tipo]);
    $p = json_decode((string)$st->fetchColumn(), true);
    return is_array($p) && $p ? array_values($p) : flusso_doc_proposta($div, $tipo);
}
/** Flusso proposto: propone chi gestisce i listini o calendario e costi di formazione, visite e mezzi; autorizza la direzione (o titolare, direttore). */
function flusso_doc_proposta(int $div, string $tipo): array
{
    $R = ruoli_div($div); $P = permessi_div($div);
    $dir = isset($R['direzione']) ? ['direzione'] : (array_values(array_intersect(['titolare', 'direttore'], array_keys($R))) ?: array_slice(array_keys($R), 0, 1));
    $prop = array_keys(array_filter($P, fn($f) => in_array('M', $tipo === 'contratti_passivi' ? [$f['contratti_passivi'] ?? 'N'] : ($tipo === 'pernotti' ? [$f['app_pernotti'] ?? 'N', $f['alloggi'] ?? 'N'] : [$f['listini_fornitori'] ?? 'N', $f['str_pagamenti'] ?? 'N', $f['str_eventi'] ?? 'N', $f['str_eventi_mezzi'] ?? 'N']), true)));
    $base = ['approvatori' => 'uno', 'sogliaMin' => null, 'sogliaMax' => null, 'saltabile' => 0, 'seSalta' => ''];
    return [['nome' => 'Proposta', 'tipo' => 'richiesta', 'ruoli' => $prop ?: $dir, 'azioni' => ['invia'], 'note' => $tipo === 'contratti_passivi' ? 'Chi propone contratti nuovi e modifiche.' : ($tipo === 'pernotti' ? 'Chi chiede i pernotti (capi cantiere, control room).' : 'Chi propone listini nuovi e modifiche.')] + $base,
        ['nome' => 'Autorizzazione della direzione', 'tipo' => 'autorizzazione', 'ruoli' => $dir, 'azioni' => ['approva', 'rifiuta'], 'note' => ''] + $base];
}
/** Ruolo dell'utente nella divisione corrente ('admin' per l'amministratore generale). */
function flusso_doc_ruolo(array $u): string { return $u['ruolo'] === 'admin' ? 'admin' : (string)($u['ruolo'] ?? ''); }
/** L'utente propone (ruoli del primo passo «richiesta»; l'amministratore sempre). */
function flusso_doc_puo_proporre(array $u, array $F): bool
{
    if ($u['ruolo'] === 'admin') return true;
    foreach ($F as $p) if (($p['tipo'] ?? '') === 'richiesta') return in_array($u['ruolo'], (array)$p['ruoli'], true) && empty($u['sola_lettura']);
    return false;
}
/** Passi di autorizzazione che valgono per l'importo (null = documento senza importo: tutti). */
function flusso_doc_passi_aut(array $F, ?float $valore): array
{
    return array_values(array_filter($F, fn($p) => ($p['tipo'] ?? '') === 'autorizzazione' && ($valore === null || (($p['sogliaMin'] === null || $valore >= (float)$p['sogliaMin'] - 0.004) && ($p['sogliaMax'] === null || $valore <= (float)$p['sogliaMax'] + 0.004)))));
}
/** Utenti attivi della divisione con uno dei ruoli. */
function flusso_doc_utenti(int $div, array $ruoli): array
{
    if (!$ruoli) return [];
    $st = db()->prepare('SELECT DISTINCT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ? AND a.ruolo IN (' . implode(',', array_fill(0, count($ruoli), '?')) . ')');
    $st->execute(array_merge([$div], array_values($ruoli))); return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Approvazioni già date nel passo corrente (dopo l'ultima proposta). */
function flusso_doc_approvato_da(int $testa, int $passo): array
{
    $ult = (int)db()->query("SELECT COALESCE(MAX(id), 0) FROM md_approvazioni WHERE testa_id = $testa AND azione = 'proponi'")->fetchColumn();
    return array_map('intval', db()->query("SELECT utente_id FROM md_approvazioni WHERE testa_id = $testa AND azione = 'approva' AND passo = $passo AND id > $ult AND utente_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
}
/** Passo corrente del documento in autorizzazione (o null). */
function flusso_doc_passo(array $h, array $F, ?float $valore): ?array
{
    if ($h['stato'] !== 'in_autorizzazione') return null;
    return flusso_doc_passi_aut($F, $valore)[(int)$h['passo_aut']] ?? null;
}
/** L'utente decide sul passo corrente (ruolo del passo, non ha già approvato). */
function flusso_doc_puo_decidere(array $u, array $h, array $F, ?float $valore): bool
{
    $p = flusso_doc_passo($h, $F, $valore); if (!$p) return false;
    if ($u['ruolo'] !== 'admin' && (!in_array($u['ruolo'], (array)$p['ruoli'], true) || !empty($u['sola_lettura']))) return false;
    return !in_array((int)$u['id'], flusso_doc_approvato_da((int)$h['id'], (int)$h['passo_aut']), true);
}
function flusso_doc_registra(int $testa, array $u, string $az, ?int $passo, string $nota): void
{
    db()->prepare('INSERT INTO md_approvazioni (testa_id, quando, utente_id, utente, azione, passo, nota) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)')->execute([$testa, (int)$u['id'] ?: null, $u['username'], $az, $passo, mb_substr($nota, 0, 1000)]);
}
/**
 * Propone il documento: in autorizzazione al primo passo (notifica ai suoi ruoli) o subito autorizzato se nessun passo vale per l'importo.
 * $cosa: descrizione per le notifiche (es. «listino Prova 2027 di Rossi»). Ritorna lo stato.
 */
function flusso_doc_proponi(int $testa, string $tipo, array $u, ?float $valore, string $cosa): string
{
    $d = divisione_corrente(); $F = flusso_doc((int)$d['id'], $tipo); $P = flusso_doc_passi_aut($F, $valore);
    flusso_doc_registra($testa, $u, 'proponi', null, '');
    if (!$P) { db()->exec("UPDATE md_teste SET stato = 'autorizzato', passo_aut = NULL WHERE id = $testa"); return 'autorizzato'; }
    db()->exec("UPDATE md_teste SET stato = 'in_autorizzazione', passo_aut = 0 WHERE id = $testa");
    flusso_doc_notifica($testa, $tipo, flusso_doc_utenti((int)$d['id'], (array)$P[0]['ruoli']), ucfirst($cosa) . ' da autorizzare' . ($P[0]['nome'] ? " ({$P[0]['nome']})" : '') . ", proposto da {$u['username']}.", (int)$u['id']);
    return 'in_autorizzazione';
}
/** Approva o rifiuta (con motivo) il passo corrente: all'ultima approvazione il documento è autorizzato; chi ha proposto riceve l'esito. */
function flusso_doc_decidi(int $testa, string $tipo, array $u, string $azione, string $nota, ?float $valore, string $cosa): string
{
    $h = db()->query("SELECT * FROM md_teste WHERE id = $testa")->fetch(); $d = divisione_corrente(); $F = flusso_doc((int)$d['id'], $tipo);
    if ($h['stato'] !== 'in_autorizzazione') errore('Il documento non è in attesa di autorizzazione.');
    if (!flusso_doc_puo_decidere($u, $h, $F, $valore)) errore('Questo passo lo autorizza un altro ruolo (Amministrazione → Flussi autorizzativi), oppure hai già approvato.', 403);
    $P = flusso_doc_passi_aut($F, $valore); $k = (int)$h['passo_aut']; $p = $P[$k];
    $prop = array_map('intval', db()->query("SELECT utente_id FROM md_approvazioni WHERE testa_id = $testa AND azione = 'proponi' AND utente_id IS NOT NULL ORDER BY id DESC LIMIT 1")->fetchAll(PDO::FETCH_COLUMN));
    if ($azione === 'rifiuta') {
        if (trim($nota) === '') errore('Scrivi il motivo del rifiuto: lo legge chi ha proposto.');
        flusso_doc_registra($testa, $u, 'rifiuta', $k, $nota); db()->exec("UPDATE md_teste SET stato = 'rifiutato', passo_aut = NULL WHERE id = $testa");
        flusso_doc_notifica($testa, $tipo, $prop, ucfirst($cosa) . " rifiutato da {$u['username']}. Motivo: $nota", (int)$u['id']); return 'rifiutato';
    }
    flusso_doc_registra($testa, $u, 'approva', $k, $nota);
    $fatto = $u['ruolo'] === 'admin' || ($p['approvatori'] ?? 'uno') !== 'tutti' || !array_diff(flusso_doc_utenti((int)$d['id'], (array)$p['ruoli']), flusso_doc_approvato_da($testa, $k));
    if (!$fatto) return 'in_autorizzazione';
    if (isset($P[$k + 1])) { db()->exec("UPDATE md_teste SET passo_aut = " . ($k + 1) . " WHERE id = $testa");
        flusso_doc_notifica($testa, $tipo, flusso_doc_utenti((int)$d['id'], (array)$P[$k + 1]['ruoli']), ucfirst($cosa) . ' da autorizzare' . ($P[$k + 1]['nome'] ? " ({$P[$k + 1]['nome']})" : '') . '.', (int)$u['id']); return 'in_autorizzazione'; }
    db()->exec("UPDATE md_teste SET stato = 'autorizzato', passo_aut = NULL WHERE id = $testa");
    flusso_doc_notifica($testa, $tipo, $prop, ucfirst($cosa) . " autorizzato da {$u['username']}" . (trim($nota) !== '' ? ". Note: $nota" : '.'), (int)$u['id']);
    return 'autorizzato';
}
/** Ultima proposta e ultima decisione (per l'elenco e la scheda). */
function flusso_doc_storico(array $ids): array
{
    $o = []; if (!$ids) return $o;
    foreach (db()->query('SELECT * FROM md_approvazioni WHERE testa_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY id') as $a) {
        $t = (int)$a['testa_id']; $o[$t]['eventi'][] = ['quando' => $a['quando'], 'utente' => $a['utente'], 'azione' => $a['azione'], 'passo' => $a['passo'] === null ? null : (int)$a['passo'] + 1, 'nota' => $a['nota']];
        if ($a['azione'] === 'proponi') $o[$t]['proposta'] = $a; else $o[$t]['decisione'] = $a;
    }
    return $o;
}
/** Notifica (campanella ed email) con il link alla pagina del documento. */
function flusso_doc_notifica(int $testa, string $tipo, array $dest, string $testo, int $escludi = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $dest), fn($i) => $i && $i !== $escludi))); if (!$ids) return;
    $d = divisione_corrente(); $link = FLUSSI_DOC[$tipo][2] . $testa;
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($ids as $i) $ins->execute([$i, AZ(), $d['id'] ?? null, $link, mb_substr($testo, 0, 500)]);
    $em = array_filter(db()->query('SELECT email FROM utenti WHERE attivo = 1 AND email <> \'\' AND id IN (' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_COLUMN), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
    if (!$em) return;
    try { invia_email(implode(',', $em), mb_substr($testo, 0, 120), $testo . "\n\nApri: " . url_app() . $link . "\n\n— " . nome_app() . ' (messaggio automatico)'); }
    catch (Throwable $e) { registra('email_errore', "flusso $tipo $testa: " . mb_substr($e->getMessage(), 0, 200)); }
}
