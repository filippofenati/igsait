<?php
/* v242: modifiche del richiedente alla RdA già inserita, finché l'ufficio acquisti non ha chiesto l'autorizzazione.
   Ogni modifica resta registrata riga per riga (rda_modifiche), chi deve lavorare la RdA viene avvisato e ne prende visione;
   senza la presa visione l'ufficio acquisti non chiede l'autorizzazione. */

const RDM_STATI = ['inserita', 'da_acquistare', 'presa_in_carico'];

function rdm_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS rda_modifiche (id INT AUTO_INCREMENT PRIMARY KEY, rda_id INT NOT NULL, evento_id INT NULL, ts DATETIME NOT NULL, utente_id INT NULL,
        tipo VARCHAR(12) NOT NULL, riga_id INT NULL, oggetto VARCHAR(255) NOT NULL, dettaglio VARCHAR(1000) NOT NULL DEFAULT '', vista_il DATETIME NULL, vista_da INT NULL,
        KEY k_rdm (rda_id, vista_il), KEY k_rdm_riga (riga_id),
        CONSTRAINT fk_rdm_rda FOREIGN KEY (rda_id) REFERENCES rda(id) ON DELETE CASCADE, CONSTRAINT fk_rdm_ev FOREIGN KEY (evento_id) REFERENCES rda_eventi(id) ON DELETE SET NULL,
        CONSTRAINT fk_rdm_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL, CONSTRAINT fk_rdm_vd FOREIGN KEY (vista_da) REFERENCES utenti(id) ON DELETE SET NULL,
        CONSTRAINT ck_rdm_tipo CHECK (tipo IN ('aggiunta', 'modificata', 'tolta', 'testata'))) $T");
}

/** Stato delle modifiche: [richiesta di autorizzazione già fatta, modifiche non ancora viste]. Usa i conteggi della riga se già calcolati (elenco). */
function rdm_info(array $r): array
{
    if (array_key_exists('n_inv', $r)) return [(int)$r['n_inv'] > 0, (int)$r['n_mod']];
    $st = db()->prepare("SELECT (SELECT COUNT(*) FROM rda_eventi WHERE rda_id = ? AND azione = 'invia_autorizzazione'), (SELECT COUNT(*) FROM rda_modifiche WHERE rda_id = ? AND vista_il IS NULL)");
    $st->execute([$r['id'], $r['id']]); [$i, $m] = $st->fetch(PDO::FETCH_NUM);
    return [(int)$i > 0, (int)$m];
}
/** Il richiedente può ancora modificare: inserita e non ancora mandata in autorizzazione (nemmeno una volta). */
function rdm_modificabile(array $r): bool { return in_array($r['stato'], RDM_STATI, true) && !rdm_info($r)[0]; }

function rdm_q($v): string { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }

/** Applica le modifiche (testata già validata in $c, righe [id, articolo, descrizione, um, quantità, note]) e le registra. Dentro la transazione del chiamante. */
function rdm_applica(array $u, array $r, array $c, array $righe): array
{
    $pdo = db(); $tid = (int)$r['testa_id']; $verificata = $r['stato'] !== 'inserita';
    if ((int)($c['cantiere_id'] ?? 0) !== (int)($r['cantiere_id'] ?? 0)) errore('Il cantiere non si cambia dopo l\'inserimento: annulla la richiesta e fanne una nuova.');
    $M = [];   // [tipo, riga_id, oggetto, dettaglio]
    $nomi = ['oggetto' => 'Oggetto', 'descrizione' => 'Descrizione e precisazioni', 'data_esecuzione' => 'Data di esecuzione'];
    foreach ($nomi as $k => $n) if ((string)($c[$k] ?? '') !== (string)($r[$k] ?? ''))
        $M[] = ['testata', null, $n, $k === 'data_esecuzione' ? (it_data($r[$k]) ?: '—') . ' → ' . (it_data($c[$k]) ?: '—') : mb_substr('«' . ($r[$k] ?? '') . '» → «' . ($c[$k] ?? '') . '»', 0, 1000)];
    if ((int)($c['fornitore_prop_id'] ?? 0) !== (int)($r['fornitore_prop_id'] ?? 0) || (string)$c['fornitore_prop'] !== (string)$r['fornitore_prop']) {
        $fn = function ($id, $t) { if (!$id) return $t ?: '—'; $s = db()->prepare('SELECT ragione_sociale FROM fornitori WHERE id = ?'); $s->execute([$id]); return (string)$s->fetchColumn(); };
        $M[] = ['testata', null, 'Fornitore proposto', $fn($r['fornitore_prop_id'], $r['fornitore_prop']) . ' → ' . $fn($c['fornitore_prop_id'], $c['fornitore_prop'])];
    }
    $st = $pdo->prepare('SELECT * FROM md_righe WHERE testa_id = ? ORDER BY ordine, id'); $st->execute([$tid]);
    $V = []; foreach ($st->fetchAll() as $x) $V[(int)$x['id']] = $x;
    $art = function ($id) { if (!$id) return 'descrizione libera'; $s = db()->prepare('SELECT codice FROM articoli WHERE id = ?'); $s->execute([$id]); return 'articolo ' . $s->fetchColumn(); };
    $R = []; $visti = []; $viaOff = [];
    foreach ($righe as [$id, $aid, $desc, $um, $q, $note]) {
        if ($id && isset($V[$id]) && !isset($visti[$id])) {
            $o = $V[$id]; $visti[$id] = 1; $d = []; $disp = $o['qta_disp'] === null ? null : (float)$o['qta_disp'];
            $bloccata = $verificata && $disp > 0;
            if ((int)$o['articolo_id'] !== (int)$aid) { if ($bloccata) errore("«{$o['descrizione']}»: il magazzino ha già messo a disposizione una parte, l'articolo non si cambia (aggiungi una riga nuova).");
                $d[] = $art($o['articolo_id']) . ' → ' . $art($aid); $viaOff[] = $id; }
            if ($o['descrizione'] !== $desc) $d[] = "descrizione «{$o['descrizione']}» → «{$desc}»";
            if ((string)$o['um'] !== $um) $d[] = 'unità di misura ' . ($o['um'] ?: '—') . ' → ' . ($um ?: '—');
            if (abs((float)$o['quantita'] - $q) > 0.0005) {
                if ($bloccata && $q < $disp - 0.0005) errore("«{$desc}»: il magazzino ha già messo a disposizione " . rdm_q($disp) . ' ' . $um . ', la quantità non può scendere sotto.');
                $d[] = 'quantità ' . rdm_q($o['quantita']) . ' → ' . rdm_q($q) . ($um ? " $um" : '');
            }
            if ((string)$o['note'] !== $note) $d[] = 'note «' . $o['note'] . '» → «' . $note . '»';
            if ($disp !== null && $disp > $q) $disp = $q;   // in verifica: la disponibilità non supera la richiesta
            $R[] = array_merge($o, ['articolo_id' => $aid, 'descrizione' => $desc, 'um' => $um, 'quantita' => $q, 'note' => $note, 'qta_disp' => $disp]);
            if ($d) $M[] = ['modificata', $id, $desc, implode(' · ', $d)];
        } else {
            $R[] = ['articolo_id' => $aid, 'descrizione' => $desc, 'um' => $um, 'quantita' => $q, 'note' => $note, 'qta_disp' => $verificata ? 0 : null];   // dopo la verifica la riga nuova va acquistata
            $M[] = ['aggiunta', null, $desc, rdm_q($q) . ($um ? " $um" : '') . ($aid ? ' · ' . $art($aid) : '') . ($note !== '' ? " · note «{$note}»" : '')];
        }
    }
    foreach ($V as $id => $o) if (!isset($visti[$id])) {
        if ($verificata && (float)$o['qta_disp'] > 0) errore("«{$o['descrizione']}»: il magazzino ha già messo a disposizione una parte, la riga non si toglie (puoi ridurre la quantità fino a " . rdm_q($o['qta_disp']) . ').');
        $M[] = ['tolta', $id, $o['descrizione'], rdm_q($o['quantita']) . ($o['um'] ? " {$o['um']}" : '')]; $viaOff[] = $id;
    }
    if (!$righe) errore('La richiesta deve avere almeno una riga.');
    if (!$M) return [];
    gen_scrivi('rda', (int)$r['id'], $c + ['aggiornato' => gmdate('Y-m-d H:i:s')], $u['username']);
    if ($viaOff) $pdo->exec('DELETE FROM rda_offerte WHERE riga_id IN (' . implode(',', array_map('intval', $viaOff)) . ')');   // offerte di righe tolte o con un altro articolo
    md_righe_scrivi($tid, $R);
    // le righe nuove: il loro id per collegare la modifica
    $nuove = array_map('intval', $pdo->query("SELECT id FROM md_righe WHERE testa_id = $tid AND id NOT IN (" . (implode(',', array_keys($V)) ?: '0') . ') ORDER BY ordine')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($M as &$m) if ($m[0] === 'aggiunta') $m[1] = array_shift($nuove); unset($m);
    $pdo->prepare('UPDATE rda SET totale = ? WHERE id = ?')->execute([in_array($r['stato'], ['da_acquistare', 'presa_in_carico'], true) ? rda_totale((int)$r['id']) : $r['totale'], $r['id']]);
    $sint = implode("\n", array_map(fn($m) => '• ' . ['aggiunta' => 'Riga aggiunta', 'modificata' => 'Riga modificata', 'tolta' => 'Riga tolta', 'testata' => 'Cambiato'][$m[0]] . ': ' . $m[2] . ($m[3] !== '' ? ' (' . $m[3] . ')' : ''), $M));
    $ev = rda_evento($r, $u, 'modifica', $r['stato'], '', $sint);
    $ins = $pdo->prepare('INSERT INTO rda_modifiche (rda_id, evento_id, ts, utente_id, tipo, riga_id, oggetto, dettaglio) VALUES (?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)');
    foreach ($M as [$t, $rid, $ogg, $det]) $ins->execute([$r['id'], $ev, $u['id'], $t, $rid, mb_substr((string)$ogg, 0, 255), mb_substr((string)$det, 0, 1000)]);
    return ['n' => count($M), 'testo' => $sint];
}

/** Dopo il commit: avvisa chi deve lavorare la RdA adesso (magazzino o ufficio acquisti) e chi l'ha presa in carico. */
function rdm_notifica(array $u, array $r, array $esito): void
{
    if (!$esito) return;
    $F = rda_flusso((int)$r['divisione_id'], off_rda_flusso_tipo($r));
    $dest = array_column(rda_utenti_correnti($r, $F), 'id');
    $st = db()->prepare("SELECT utente_id FROM rda_eventi WHERE rda_id = ? AND azione IN ('prendi_in_carico', 'verifica') AND utente_id IS NOT NULL"); $st->execute([$r['id']]);
    $dest = array_merge($dest, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    rda_notifica($r, $dest, 'RdA ' . rda_numero($r) . ' modificata da ' . ($u['nome'] ?: $u['username']) . ' (' . $esito['n'] . ($esito['n'] === 1 ? ' modifica' : ' modifiche') . "): prendine visione.\n" . $esito['testo'], (int)$u['id']);
}

/** Modifiche registrate, per il dettaglio. */
function rdm_elenco(int $rid): array
{
    $st = db()->prepare('SELECT m.*, a.nome an, a.username au, b.nome bn, b.username bu FROM rda_modifiche m LEFT JOIN utenti a ON a.id = m.utente_id LEFT JOIN utenti b ON b.id = m.vista_da WHERE m.rda_id = ? ORDER BY m.id');
    $st->execute([$rid]);
    return array_map(fn($m) => ['id' => (int)$m['id'], 'ts' => $m['ts'], 'utente' => $m['an'] ?: (string)$m['au'], 'tipo' => $m['tipo'], 'rigaId' => (int)($m['riga_id'] ?? 0), 'oggetto' => $m['oggetto'], 'dettaglio' => $m['dettaglio'],
        'vistaIl' => $m['vista_il'] ?? '', 'vistaDa' => $m['bn'] ?: (string)$m['bu']], $st->fetchAll());
}

/** Presa visione di tutte le modifiche non ancora viste. */
function rdm_vista(array $u, array $r): int
{
    $st = db()->prepare('UPDATE rda_modifiche SET vista_il = UTC_TIMESTAMP(), vista_da = ? WHERE rda_id = ? AND vista_il IS NULL'); $st->execute([$u['id'], $r['id']]);
    return $st->rowCount();
}
