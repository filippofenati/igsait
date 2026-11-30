<?php
/* Divisione Strade e autostrade: importazioni (elenco cantieri del gestionale, elenco prezzi) e funzioni comuni. */

/** "063 - Descrizione" → ['063', 'Descrizione'] ('000' = livello non usato). */
function str_livello_split($v): array
{
    $v = trim((string)$v);
    if (!preg_match('/^(\d{1,4})\s*-\s*(.*)$/s', $v, $m)) return [$v === '' ? '000' : $v, ''];
    return [str_pad($m[1], 3, '0', STR_PAD_LEFT), trim($m[2])];
}
function str_piva_norm(string $v): string { return preg_replace('/\D/', '', $v); }

/**
 * Importa l'elenco cantieri del gestionale: colonne cliente, descrizione anagrafe, partita iva, codice fiscale, località, provincia, indirizzo,
 * livello 1 (accordo quadro), livello 2 (attuativo), livello 3 (ODL), livello 4 (rapportino), Cod.Cantiere, Descr.Cantiere, n. rapportino del cliente, ODL del cliente.
 * Crea o aggiorna committenti (solo se mancano), accordi quadro, attuativi, ODL e cantieri (livello 4). Non cancella nulla. Ripetibile.
 */
function str_importa_righe(int $az, array $righe, string $chi): array
{
    $pdo = db();
    $n = ['righe' => 0, 'saltate' => 0, 'committenti_nuovi' => 0, 'committenti_abilitati' => 0, 'aq' => 0, 'att' => 0, 'odl' => 0, 'cantieri_nuovi' => 0, 'cantieri_aggiornati' => 0];
    static $cli = [], $ent = [];
    $ora = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        foreach ($righe as $r) {
            $r = array_values(array_map(fn($x) => trim((string)$x), (array)$r));
            if (count($r) < 13 || $r[0] === '' || $r[1] === '' || strcasecmp($r[0], 'cliente') === 0) { $n['saltate']++; continue; }
            $n['righe']++;
            // committente: per codice del gestionale (annotato quando lo si crea) o ragione sociale identica; altrimenti si crea.
            // Non si unisce per partita IVA: nel gestionale clienti diversi possono averla uguale (es. strutture territoriali ANAS)
            $kc = $az . '|' . $r[0];
            if (!isset($cli[$kc])) {
                $pi = str_piva_norm($r[2]); $cf = strtoupper(preg_replace('/\s/', '', $r[3]));
                $st = $pdo->prepare("SELECT id, divisioni FROM clienti WHERE azienda_id = ? AND (note LIKE ? OR LOWER(TRIM(ragione_sociale)) = LOWER(?)) ORDER BY (note LIKE ?) DESC, id LIMIT 1");
                $st->execute([$az, '%Codice nel gestionale: ' . $r[0] . '%', $r[1], '%Codice nel gestionale: ' . $r[0] . '%']); $c = $st->fetch();
                if ($c) {
                    if (!in_array('strade', explode(',', (string)$c['divisioni']), true)) { $pdo->prepare("UPDATE clienti SET divisioni = CONCAT(divisioni, ',strade'), versione = versione + 1 WHERE id = ?")->execute([$c['id']]); $n['committenti_abilitati']++; }
                    $cli[$kc] = (int)$c['id'];
                } else {
                    $pdo->prepare("INSERT INTO clienti (ragione_sociale, partita_iva, codice_fiscale, indirizzo, citta, provincia, note, divisioni, livelli_str, aggiornato, aggiornato_da, azienda_id) VALUES (?, ?, ?, ?, ?, ?, ?, 'strade', 'aq,att,odl', ?, ?, ?)")
                        ->execute([mb_substr($r[1], 0, 200), $pi, $cf, mb_substr($r[6] ?? '', 0, 200), mb_substr($r[4] ?? '', 0, 100), mb_substr($r[5] ?? '', 0, 4), 'Codice nel gestionale: ' . $r[0], $ora, $chi, $az]);
                    $cli[$kc] = (int)$pdo->lastInsertId(); $n['committenti_nuovi']++;
                }
            }
            $com = $cli[$kc];
            [$c1, $d1] = str_livello_split($r[7]); [$c2, $d2] = str_livello_split($r[8]); [$c3, $d3] = str_livello_split($r[9]); $c4 = str_pad(preg_replace('/\D/', '', $r[10]) ?: '0', 3, '0', STR_PAD_LEFT);
            if ($c1 === '000' || $c1 === '') { $n['saltate']++; continue; }
            $odlCli = preg_replace('/\s+/', ' ', $r[14] ?? ''); $numRap = $r[13] ?? '';
            // accordo quadro, attuativo, ODL: codici di 12 cifre come nel gestionale
            $upsert = function (string $tp, string $cod, string $desc, array $extra) use ($pdo, $az, $com, $chi, $ora, &$ent, &$n) {
                $k = "$az|$com|$tp|$cod";
                if (isset($ent[$k])) {
                    if ($extra) { $sets = implode(', ', array_map(fn($c) => "$c = COALESCE($c, ?)", array_keys($extra))); $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . " SET $sets WHERE id = ?")->execute(array_merge(array_values($extra), [$ent[$k]])); }
                    return $ent[$k];
                }
                $tab = STR_TABELLE[$tp];
                $st = $pdo->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND committente_id = ? AND codice = ?"); $st->execute([$az, $com, $cod]); $id = (int)$st->fetchColumn();
                if ($id) {
                    $sets = ['descrizione = IF(descrizione = \'\', ?, descrizione)']; $p = [mb_substr($desc ?: $cod, 0, 255)];
                    foreach ($extra as $c => $v) { $sets[] = "$c = COALESCE($c, ?)"; $p[] = $v; }
                    $pdo->prepare("UPDATE $tab SET " . implode(', ', $sets) . " WHERE id = ?")->execute(array_merge($p, [$id]));
                } else {
                    $cols = array_merge(['azienda_id', 'committente_id', 'codice', 'descrizione', 'aggiornato', 'aggiornato_da'], array_keys($extra));
                    $pdo->prepare("INSERT INTO $tab (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_merge([$az, $com, $cod, mb_substr($desc ?: $cod, 0, 255), $ora, $chi], array_values($extra)));
                    $id = (int)$pdo->lastInsertId(); $n[$tp]++;
                }
                return $ent[$k] = $id;
            };
            $aq = $upsert('aq', $c1 . '000000000', $d1, []);
            $att = $c2 !== '000' ? $upsert('att', $c1 . $c2 . '000000', $d2, ['aq_id' => $aq]) : null;
            $odl = $c3 !== '000' ? $upsert('odl', $c1 . $c2 . $c3 . '000', $d3, array_filter(['att_id' => $att, 'codice_committente' => $odlCli !== '' ? mb_substr($odlCli, 0, 80) : null], fn($v) => $v !== null)) : null;
            if ($c4 === '000') continue;
            // cantiere (livello 4 = rapportino)
            $cod = preg_replace('/\D/', '', $r[11]) ?: ($c1 . $c2 . $c3 . $c4);
            $st = $pdo->prepare('SELECT id FROM str_cantieri WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $kid = (int)$st->fetchColumn();
            $desc = mb_substr($r[12] !== '' ? $r[12] : $cod, 0, 255);
            if ($kid) {
                $pdo->prepare("UPDATE str_cantieri SET descrizione = ?, committente_id = ?, aq_id = ?, att_id = ?, odl_id = ?, codice_committente = IF(? <> '', ?, codice_committente), aggiornato = ?, aggiornato_da = ? WHERE id = ?")
                    ->execute([$desc, $com, $aq, $att, $odl, $numRap, mb_substr($numRap, 0, 80), $ora, $chi, $kid]);
                $n['cantieri_aggiornati']++;
            } else {
                $pdo->prepare("INSERT INTO str_cantieri (azienda_id, codice, codice_committente, descrizione, committente_id, aq_id, att_id, odl_id, attivo, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)")
                    ->execute([$az, $cod, mb_substr($numRap, 0, 80), $desc, $com, $aq, $att, $odl, $ora, $chi]);
                $n['cantieri_nuovi']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $cli = []; $ent = []; throw $e; }
    return $n;
}

/**
 * Importa (o aggiorna) un listino dell'elenco prezzi: crea le voci mancanti (codice, descrizione, unità di misura) e i prezzi del listino.
 * $d = ['codice', 'nome', 'ribasso', 'committenteId', 'righe' => [[codice, descrizione, um, prezzo], …], 'collega' => [['tipo' => 'aq', 'codice' => '063000000000'], …]]
 */
function str_importa_listino(int $az, array $d, string $chi): array
{
    $pdo = db(); $ora = gmdate('Y-m-d H:i:s');
    $cod = mb_substr(trim((string)($d['codice'] ?? '')), 0, 40); if ($cod === '') errore('Indica il codice del listino.');
    $n = ['voci_nuove' => 0, 'voci_aggiornate' => 0, 'prezzi' => 0, 'collegati' => 0];
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id FROM str_listini WHERE azienda_id = ? AND codice = ?'); $st->execute([$az, $cod]); $lid = (int)$st->fetchColumn();
    $comm = (int)($d['committenteId'] ?? 0) ?: null;
    if ($lid) $pdo->prepare('UPDATE str_listini SET nome = ?, aggiornato = ?, aggiornato_da = ? WHERE id = ?')->execute([mb_substr((string)($d['nome'] ?? $cod), 0, 200), $ora, $chi, $lid]);
    else { $pdo->prepare('INSERT INTO str_listini (azienda_id, codice, nome, committente_id, ribasso, note, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$az, $cod, mb_substr((string)($d['nome'] ?? $cod), 0, 200), $comm, (float)($d['ribasso'] ?? 0), (string)($d['note'] ?? ''), $ora, $chi]); $lid = (int)$pdo->lastInsertId(); }
    $sv = $pdo->prepare('SELECT id FROM str_voci WHERE azienda_id = ? AND codice = ?');
    $iv = $pdo->prepare('INSERT INTO str_voci (azienda_id, codice, descrizione, um, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?)');
    $uv = $pdo->prepare("UPDATE str_voci SET descrizione = IF(? <> '', ?, descrizione), um = IF(? <> '', ?, um), aggiornato = ?, aggiornato_da = ? WHERE id = ?");
    $ir = $pdo->prepare('INSERT INTO str_listino_righe (listino_id, voce_id, prezzo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE prezzo = VALUES(prezzo)');
    foreach ((array)($d['righe'] ?? []) as $r) {
        $r = array_values((array)$r); $vc = mb_substr(trim((string)($r[0] ?? '')), 0, 40); if ($vc === '') continue;
        $ds = trim((string)($r[1] ?? '')); $um = mb_substr(strtoupper(trim((string)($r[2] ?? ''))), 0, 12);
        $pz = $r[3] ?? null; $pz = is_numeric($pz) ? (float)$pz : (is_string($pz) && $pz !== '' ? (float)str_replace(['.', ',', "'"], ['', '.', ''], $pz) : null);
        $sv->execute([$az, $vc]); $vid = (int)$sv->fetchColumn();
        if ($vid) { $uv->execute([$ds, $ds, $um, $um, $ora, $chi, $vid]); $n['voci_aggiornate']++; }
        else { $iv->execute([$az, $vc, $ds !== '' ? $ds : $vc, $um, $ora, $chi]); $vid = (int)$pdo->lastInsertId(); $n['voci_nuove']++; }
        if ($pz !== null) { $ir->execute([$lid, $vid, round($pz, 4)]); $n['prezzi']++; }
    }
    foreach ((array)($d['collega'] ?? []) as $c) {
        $tp = (string)($c['tipo'] ?? ''); if (!isset(STR_TABELLE[$tp])) continue;
        $st = $pdo->prepare('UPDATE ' . STR_TABELLE[$tp] . ' SET listino_id = ? WHERE azienda_id = ? AND codice = ?'); $st->execute([$lid, $az, (string)$c['codice']]);
        $n['collegati'] += $st->rowCount();
    }
    $pdo->commit();
    return $n + ['listinoId' => $lid];
}

/** Listino che vale per il cantiere: quello dell'ODL, altrimenti dell'attuativo, altrimenti dell'accordo quadro. */
function str_listino_cantiere(array $k): ?array
{
    foreach (['odl', 'att', 'aq'] as $tp) if (!empty($k[$tp . '_id'])) {
        $st = db()->prepare('SELECT l.*, ? AS da_tipo, x.codice AS da_codice FROM ' . STR_TABELLE[$tp] . ' x JOIN str_listini l ON l.id = x.listino_id WHERE x.id = ?'); $st->execute([$tp, $k[$tp . '_id']]);
        if ($l = $st->fetch()) return $l;
    }
    return null;
}
