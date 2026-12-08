<?php
/**
 * v248: collegamento con Titano «Prelievo carburanti» (Tosini) senza toccarne il database.
 * Titano scrive da sé ogni giorno il file di testo Scarico_gg-mm-aaaa.txt nella sua cartella (\\gsarasrvapp\Titano). L'agente del collegamento Project,
 * che vede già quel server, lo apre in sola lettura e manda le righe recenti al programma in uscita (HTTPS, codice dell'agente): nessuna porta aperta,
 * nessuna credenziale di Titano, nessuna scrittura nella sua cartella. Le righe arrivano in gas_titano (tabella provvisoria) e passano nel registro
 * (gas_movimenti, origine «software») solo quando l'utente le importa; quelle già presenti nel registro (importato dall'Excel) si riconoscono e si collegano.
 * Abbinamenti: pompa Titano → cisterna e codice mezzo Titano → mezzo, attrezzatura o cisterna mobile (gas_alias, testi «TITANO P04», «TITANO 197», «TITANO M197»).
 */
if (!defined('PREVISTO')) exit;

const GAS_TIT_DAL = '2026-01-01';   // righe più vecchie non si ricevono (lo storico del registro parte da qui)
const GAS_TIT_STATI = ['nuova' => 'Da importare', 'gia' => 'Già nel registro', 'importata' => 'Importata', 'scartata' => 'Scartata'];

function gas_tit_tabella(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS gas_titano (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, chiave CHAR(40) NOT NULL, punto VARCHAR(4) NOT NULL, data DATE NOT NULL, ora TIME NULL,
        tipo CHAR(1) NOT NULL, operatore VARCHAR(12) NOT NULL DEFAULT '', mezzo VARCHAR(12) NOT NULL DEFAULT '', km INT UNSIGNED NULL, litri DECIMAL(10,2) NOT NULL, erogatore VARCHAR(40) NOT NULL DEFAULT '',
        file VARCHAR(60) NOT NULL DEFAULT '', ricevuto DATETIME NOT NULL, stato ENUM('nuova','gia','importata','scartata') NOT NULL DEFAULT 'nuova', movimento_id INT NULL, rettificata TINYINT(1) NOT NULL DEFAULT 0, deciso DATETIME NULL, deciso_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY u_gti (azienda_id, chiave), KEY k_gti (azienda_id, stato, data), KEY k_gti_mv (movimento_id),
        CONSTRAINT fk_gti_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_gti_mv FOREIGN KEY (movimento_id) REFERENCES gas_movimenti(id) ON DELETE SET NULL) $T");
}

/** Azienda del registro gasolio (quella con le cisterne; impostazione titano_azienda se servisse cambiarla). */
function gas_tit_azienda(): int
{
    $a = (int)impostazione('titano_azienda', '0'); if ($a) return $a;
    return (int)(db()->query("SELECT azienda_id FROM gas_cisterne GROUP BY azienda_id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn() ?: 1);
}

/**
 * Una riga del file Scarico. Due tracciati:
 *  «04 20/11/2026 05.59 R 0000001087 0000000155 0000199263 0000020,93 0000000701 EROGATORE SX» (pompa, data, ora, R prelievo / C carico, operatore, mezzo, km, litri, impulsi, erogatore)
 *  «01 02/12/2026 10.50 0000001222 0200 122509,0 000090,13  R» (pompa 01: operatore, mezzo, km, litri, tipo in fondo)
 * Ritorna null se la riga non è di nessuno dei due.
 */
function gas_tit_riga(string $l): ?array
{
    $l = rtrim($l, "\r\n "); $num = fn($s) => (float)str_replace(',', '.', ltrim($s, '0') ?: '0');
    if (preg_match('/^(\d{2}) (\d{2})\/(\d{2})\/(\d{4}) (\d{2})\.(\d{2}) ([RC]) (\S{1,12}) (\S{1,12}) (\d{1,10}) ([\d,]+) (\d+)\s*(.*)$/', $l, $m)) {
        $r = ['punto' => $m[1], 'data' => "$m[4]-$m[3]-$m[2]", 'ora' => "$m[5]:$m[6]", 'tipo' => $m[7], 'operatore' => ltrim($m[8], '0') ?: '0', 'mezzo' => ltrim($m[9], '0'), 'km' => (int)$m[10], 'litri' => round($num($m[11]), 2), 'erogatore' => mb_substr(trim($m[13]), 0, 40)];
    } elseif (preg_match('/^(\d{2}) (\d{2})\/(\d{2})\/(\d{4}) (\d{2})\.(\d{2}) (\S{1,12}) (\d{1,6}) ([\d,]+) ([\d,]+)\s+([RC])\s*$/', $l, $m)) {
        $r = ['punto' => $m[1], 'data' => "$m[4]-$m[3]-$m[2]", 'ora' => "$m[5]:$m[6]", 'tipo' => $m[11], 'operatore' => ltrim($m[7], '0') ?: '0', 'mezzo' => ltrim($m[8], '0'), 'km' => (int)$num($m[9]), 'litri' => round($num($m[10]), 2), 'erogatore' => ''];
    } else return null;
    if (!checkdate((int)substr($r['data'], 5, 2), (int)substr($r['data'], 8, 2), (int)substr($r['data'], 0, 4))) return null;
    if ($r['litri'] <= 0) return ['zero' => 1];   // erogazione annullata (0 litri): si salta, non è un tracciato diverso
    if ($r['tipo'] === 'C') $r['mezzo'] = '';   // nei carichi il campo mezzo è vuoto (zeri)
    $r['chiave'] = gas_tit_chiave($r['punto'], $r['data'], $r['ora'], $r['tipo'], $r['operatore'], $r['litri']);
    return $r;
}

/**
 * Chiave dell'operazione: pompa, giorno, ora, tipo, operatore, litri. Mezzo e km NON ne fanno parte: Titano li corregge nei file dei giorni dopo
 * (es. il 05/01 «mezzo 164, km 0», nel file del 15/01 «mezzo 272, km 71.707»), e la stessa operazione deve restare una riga sola, aggiornata.
 */
function gas_tit_chiave(string $punto, string $data, string $ora, string $tipo, string $op, float $litri): string
{
    return sha1(implode('|', ['titano', $punto, $data, substr($ora, 0, 5), $tipo, $op, number_format($litri, 2, '.', '')]));
}
/** Giorno del file Scarico_gg-mm-aaaa.txt in SQL (per tenere la versione più recente di una riga). */
const GAS_TIT_GIORNO_FILE = "STR_TO_DATE(SUBSTRING(%s, 9, 10), '%%d-%%m-%%Y')";

/** v249 (schema 160): colonna «rettificata» e chiavi senza mezzo e km; le versioni della stessa operazione si uniscono tenendo quella del file più recente. */
function gas_tit_160(PDO $pdo): void
{
    if (!colonna_esiste('gas_titano', 'rettificata')) $pdo->exec("ALTER TABLE gas_titano ADD rettificata TINYINT(1) NOT NULL DEFAULT 0 AFTER movimento_id");
    $R = $pdo->query("SELECT id, azienda_id, punto, data, ora, tipo, operatore, litri, stato, movimento_id, STR_TO_DATE(SUBSTRING(file, 9, 10), '%d-%m-%Y') gf FROM gas_titano ORDER BY id")->fetchAll();
    $G = []; foreach ($R as $r) $G[$r['azienda_id'] . '|' . gas_tit_chiave($r['punto'], $r['data'], (string)$r['ora'], $r['tipo'], $r['operatore'], (float)$r['litri'])][] = $r;
    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE gas_titano SET chiave = CONCAT('x', LPAD(id, 39, '0'))");   // libera le chiavi prima di riscriverle
        $up = $pdo->prepare('UPDATE gas_titano SET chiave = ?, stato = ?, movimento_id = ?, deciso = IF(? = stato, deciso, UTC_TIMESTAMP()), deciso_da = IF(? = stato, deciso_da, ?) WHERE id = ?');
        $del = $pdo->prepare('DELETE FROM gas_titano WHERE id = ?');
        foreach ($G as $k => $L) {
            usort($L, fn($a, $b) => strcmp((string)$b['gf'], (string)$a['gf']) ?: $b['id'] <=> $a['id']);   // file più recente per primo
            $tieni = $L[0]; $st = $tieni['stato']; $mv = $tieni['movimento_id'];
            foreach ($L as $x) if (in_array($x['stato'], ['importata', 'gia'], true) && $x['movimento_id']) { $st = $x['stato']; $mv = $x['movimento_id']; if ($x['stato'] === 'importata') break; }
            $up->execute([explode('|', $k)[1], $st, $mv, $st, $st, $st === 'gia' ? 'già nel registro' : 'unione delle versioni', (int)$tieni['id']]);
            foreach (array_slice($L, 1) as $x) $del->execute([(int)$x['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Da che giorno l'agente manda le righe (v248.1: sempre dal primo giorno ricevibile; i file di Titano sono per giorno di scarico e le righe già ricevute si scartano qui). */
function gas_tit_dal(): string { return impostazione('titano_dal', GAS_TIT_DAL); }

/** Righe mandate dall'agente (fase «titano» del collegamento): si salvano le nuove, poi si cercano quelle già nel registro. */
function gas_tit_ricevi(array $in): array
{
    $pdo = db(); $az = gas_tit_azienda(); $file = mb_substr(basename((string)($in['file'] ?? '')), 0, 60);
    $stato = ['ora' => gmdate('c'), 'file' => $file, 'agente' => mb_substr((string)($in['agente'] ?? ''), 0, 80), 'errore' => mb_substr((string)($in['errore'] ?? ''), 0, 500)];
    $stato['versione'] = mb_substr((string)($in['versione'] ?? ''), 0, 20);
    if ($stato['errore'] !== '') { gas_tit_stato_salva($stato + ['righe' => 0, 'nuove' => 0]);
        coll_avviso('titano', 'L\'agente non riesce a leggere i file', $stato['errore'] . ' (agente ' . $stato['agente'] . ').', 'err' . md5($stato['errore']) . gmdate('Ymd'), $az); return ['ok' => true]; }
    if (!empty($in['fine'])) {   // fine del riallineamento chiesto dal gestionale
        if ((string)($in['richiesta'] ?? '') !== '' && (string)$in['richiesta'] === impostazione('titano_richiesta', ''))
            db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('titano_richiesta_fatta', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode(['il' => gmdate('c'), 'file' => (int)($in['mandati'] ?? 0)])]);
        return ['ok' => true];
    }
    $min = impostazione('titano_dal', GAS_TIT_DAL); $n = ['righe' => 0, 'nuove' => 0, 'aggiornate' => 0, 'scartate' => 0];
    // la stessa operazione in un file più recente aggiorna mezzo, km ed erogatore (Titano li corregge); se era già importata nel registro si segna «rettificata»
    $piu = sprintf(GAS_TIT_GIORNO_FILE, 'VALUES(file)') . ' >= ' . sprintf(GAS_TIT_GIORNO_FILE, 'file');
    $ins = $pdo->prepare("INSERT INTO gas_titano (azienda_id, chiave, punto, data, ora, tipo, operatore, mezzo, km, litri, erogatore, file, ricevuto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE rettificata = IF($piu AND stato = 'importata' AND (mezzo <> VALUES(mezzo) OR NOT (km <=> VALUES(km))), 1, rettificata),
        mezzo = IF($piu, VALUES(mezzo), mezzo), km = IF($piu, VALUES(km), km), erogatore = IF($piu, VALUES(erogatore), erogatore), file = IF($piu, VALUES(file), file)");
    $punti = array_flip($pdo->query("SELECT DISTINCT punto FROM gas_titano WHERE azienda_id = $az")->fetchAll(PDO::FETCH_COLUMN)); $primo = !$punti; $nuoviPunti = []; $ill = [];
    $pdo->beginTransaction();
    foreach ((array)($in['righe'] ?? []) as $l) {
        $n['righe']++; $r = gas_tit_riga((string)$l);
        if (!$r) { $n['scartate']++; $ill[] = rtrim((string)$l); continue; }   // tracciato non riconosciuto
        if (!empty($r['zero']) || $r['data'] < $min) { $n['scartate']++; continue; }
        if (!isset($punti[$r['punto']])) { $punti[$r['punto']] = 1; if (!$primo) $nuoviPunti[$r['punto']] = $r['data']; }
        $ins->execute([$az, $r['chiave'], $r['punto'], $r['data'], $r['ora'], $r['tipo'], mb_substr($r['operatore'], 0, 12), mb_substr($r['mezzo'], 0, 12), $r['km'] ?: null, $r['litri'], $r['erogatore'], $file]);
        $c = $ins->rowCount(); if ($c === 1) $n['nuove']++; elseif ($c === 2) $n['aggiornate']++;
    }
    $pdo->commit();
    $n['giaNelRegistro'] = gas_tit_allinea($az);
    // v251: cambiamenti di Titano → notifica ed email agli amministratori
    if ($ill) coll_avviso('titano', 'Righe con un tracciato diverso', count($ill) . " righe del file $file non hanno il tracciato atteso e non sono state caricate (per esempio «" . mb_substr($ill[0], 0, 120) . "»). Titano potrebbe aver cambiato il formato dei file Scarico: il programma va adeguato.", 'fmt' . $file . md5($ill[0]), $az);
    foreach ($nuoviPunti as $p => $d) coll_avviso('titano', 'Nuova pompa in Titano', "Dal file $file arrivano righe della pompa $p (dal " . date('d/m/Y', strtotime($d)) . '), mai vista prima: va abbinata alla sua cisterna in Gasolio → Da Titano.', 'punto' . $p, $az);
    $n['illeggibili'] = count($ill);
    gas_tit_stato_salva($stato + $n, (int)($in['blocco'] ?? 0) > 0);
    return ['ok' => true] + $n;
}
/** Registro degli invii (ultimi 60, uno per file); i blocchi successivi dello stesso invio si sommano al primo. */
function gas_tit_stato_salva(array $s, bool $somma = false): void
{
    $L = json_decode(impostazione('titano_stato', '[]'), true) ?: [];
    if ($somma && $L && ($L[0]['file'] ?? '') === $s['file']) { foreach (['righe', 'nuove', 'aggiornate', 'scartate', 'giaNelRegistro', 'illeggibili'] as $k) $L[0][$k] = ($L[0][$k] ?? 0) + ($s[$k] ?? 0); $L[0]['ora'] = $s['ora']; }
    else array_unshift($L, $s);
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('titano_stato', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode(array_slice($L, 0, 60), JSON_UNESCAPED_UNICODE)]);
}

/** Abbinamenti salvati: pompa → cisterna, codice mezzo → mezzo / attrezzatura / cisterna mobile. */
function gas_tit_abbinamenti(int $az): array
{
    $A = ['punto' => [], 'mezzo' => [], 'dest' => []];
    foreach (db()->query("SELECT tipo, testo, cisterna_id, mezzo_id, attrezzatura_id FROM gas_alias WHERE azienda_id = $az AND testo LIKE 'TITANO %'") as $r) {
        $t = substr($r['testo'], 7);
        if ($r['tipo'] === 'cisterna' && str_starts_with($t, 'P')) $A['punto'][substr($t, 1)] = (int)$r['cisterna_id'];
        elseif ($r['tipo'] === 'cisterna' && str_starts_with($t, 'M')) $A['dest'][substr($t, 1)] = (int)$r['cisterna_id'];
        elseif ($r['tipo'] === 'mezzo') $A['mezzo'][$t] = ['mezzo' => $r['mezzo_id'] ? (int)$r['mezzo_id'] : null, 'attr' => $r['attrezzatura_id'] ? (int)$r['attrezzatura_id'] : null];
    }
    return $A;
}

/**
 * Righe «nuove» già presenti nel registro (stesso giorno, stessi litri, stesso tipo e, se la pompa è abbinata, stessa cisterna; movimento non già collegato a un'altra riga):
 * passano a «già nel registro» con il collegamento al movimento. Ritorna quante.
 */
function gas_tit_allinea(int $az): int
{
    $pdo = db(); $A = gas_tit_abbinamenti($az); $n = 0;
    // collegamenti da rifare: movimento eliminato, o pompa abbinata a una cisterna diversa da quella del movimento collegato
    $pdo->exec("UPDATE gas_titano SET stato = 'nuova', deciso = NULL, deciso_da = '' WHERE azienda_id = $az AND stato = 'gia' AND movimento_id IS NULL");
    $sv = $pdo->prepare("UPDATE gas_titano t JOIN gas_movimenti m ON m.id = t.movimento_id SET t.stato = 'nuova', t.movimento_id = NULL, t.deciso = NULL, t.deciso_da = '' WHERE t.azienda_id = ? AND t.stato = 'gia' AND t.punto = ? AND m.cisterna_id <> ?");
    foreach ($A['punto'] as $p => $ci) $sv->execute([$az, (string)$p, $ci]);
    $R = $pdo->query("SELECT id, punto, data, tipo, litri FROM gas_titano WHERE azienda_id = $az AND stato = 'nuova' ORDER BY data, ora")->fetchAll(); if (!$R) return 0;
    $date = array_unique(array_column($R, 'data')); $M = [];
    $q = $pdo->query("SELECT m.id, m.data, m.tipo, m.litri, m.cisterna_id FROM gas_movimenti m WHERE m.azienda_id = $az AND m.data IN (" . implode(',', array_map([$pdo, 'quote'], $date)) . ")
        AND NOT EXISTS (SELECT 1 FROM gas_titano t WHERE t.movimento_id = m.id)");
    foreach ($q as $m) $M[$m['data'] . '|' . number_format((float)$m['litri'], 2, '.', '') . '|' . ($m['tipo'] === 'carico' ? 'C' : 'R')][] = $m;
    $up = $pdo->prepare("UPDATE gas_titano SET stato = 'gia', movimento_id = ?, deciso = UTC_TIMESTAMP(), deciso_da = 'già nel registro' WHERE id = ? AND stato = 'nuova'");
    foreach ($R as $r) {
        $k = $r['data'] . '|' . number_format((float)$r['litri'], 2, '.', '') . '|' . $r['tipo']; if (empty($M[$k])) continue;
        $ci = $A['punto'][$r['punto']] ?? null; $i = null;
        foreach ($M[$k] as $j => $m) if (!$ci || (int)$m['cisterna_id'] === $ci) { $i = $j; break; }
        if ($i === null) continue;
        $up->execute([(int)$M[$k][$i]['id'], (int)$r['id']]); $n += $up->rowCount(); array_splice($M[$k], $i, 1);
    }
    return $n;
}

/**
 * Proposte di abbinamento (da confermare): imparate dalle righe già nel registro (cosa c'era nel registro per quel codice) e, per le pompe nuove,
 * dalle cisterne dove gli stessi operatori hanno fatto rifornimento negli ultimi 4 mesi. Sono statistiche: si mostrano i conteggi e decide l'utente.
 */
function gas_tit_proposte(int $az): array
{
    $pdo = db(); $A = gas_tit_abbinamenti($az); $P = ['punti' => [], 'mezzi' => []];
    $CI = []; foreach ($pdo->query("SELECT id, codice, nome FROM gas_cisterne WHERE azienda_id = $az") as $c) $CI[(int)$c['id']] = $c['codice'] . ' · ' . $c['nome'];
    // pompe
    $pp = $pdo->query("SELECT punto, COUNT(*) n, SUM(stato = 'nuova') nuove, MIN(data) dal, MAX(data) al, MAX(erogatore) erog FROM gas_titano WHERE azienda_id = $az GROUP BY punto ORDER BY punto")->fetchAll();
    $st = $pdo->prepare("SELECT m.cisterna_id, COUNT(*) n FROM gas_titano t JOIN gas_movimenti m ON m.id = t.movimento_id WHERE t.azienda_id = ? AND t.punto = ? GROUP BY m.cisterna_id ORDER BY n DESC");
    $sb = $pdo->prepare("SELECT m.cisterna_id, COUNT(*) n FROM gas_movimenti m JOIN gas_badge b ON b.id = m.badge_id WHERE m.azienda_id = ? AND m.data >= CURDATE() - INTERVAL 4 MONTH AND m.tipo = 'erogazione'
        AND b.badge IN (SELECT DISTINCT operatore FROM gas_titano WHERE azienda_id = ? AND punto = ?) GROUP BY m.cisterna_id ORDER BY n DESC LIMIT 3");
    foreach ($pp as $p) {
        $st->execute([$az, $p['punto']]); $G = $st->fetchAll(); $da = 'registro';
        if (!$G) { $sb->execute([$az, $az, $p['punto']]); $G = $sb->fetchAll(); $da = 'operatori'; }
        $tot = array_sum(array_column($G, 'n'));
        $P['punti'][] = ['punto' => $p['punto'], 'righe' => (int)$p['n'], 'nuove' => (int)$p['nuove'], 'dal' => $p['dal'], 'al' => $p['al'], 'erogatore' => $p['erog'],
            'cisternaId' => $A['punto'][$p['punto']] ?? null, 'cisterna' => isset($A['punto'][$p['punto']]) ? ($CI[$A['punto'][$p['punto']]] ?? '') : '',
            'proposte' => array_map(fn($g) => ['cisternaId' => (int)$g['cisterna_id'], 'cisterna' => $CI[(int)$g['cisterna_id']] ?? '', 'n' => (int)$g['n'], 'quota' => $tot ? round($g['n'] / $tot, 2) : 0], $G), 'fonte' => $da];
    }
    // mezzi: solo i codici con righe da importare non ancora abbinati
    $mm = $pdo->query("SELECT mezzo, COUNT(*) n, SUM(litri) l, MAX(data) u, MAX(km) km FROM gas_titano WHERE azienda_id = $az AND stato = 'nuova' AND tipo = 'R' AND mezzo <> '' GROUP BY mezzo ORDER BY n DESC")->fetchAll();
    $sm = $pdo->prepare("SELECT m.mezzo_id, m.attrezzatura_id, IF(m.tipo = 'trasferimento', m.cisterna_dest_id, NULL) dest, MAX(m.destinatario) testo, COUNT(*) n FROM gas_titano t JOIN gas_movimenti m ON m.id = t.movimento_id
        WHERE t.azienda_id = ? AND t.mezzo = ? GROUP BY 1, 2, 3 ORDER BY n DESC LIMIT 3");
    $MZ = []; foreach ($pdo->query("SELECT id, codice, targa, descrizione FROM mezzi WHERE azienda_id = $az") as $x) $MZ[(int)$x['id']] = trim(($x['targa'] ?: $x['codice']) . ' · ' . $x['descrizione']);
    $AT = []; foreach ($pdo->query("SELECT id, codice, descrizione FROM attrezzature WHERE azienda_id = $az") as $x) $AT[(int)$x['id']] = $x['codice'] . ' · ' . $x['descrizione'];
    foreach ($mm as $m) {
        if (isset($A['mezzo'][$m['mezzo']]) || isset($A['dest'][$m['mezzo']])) continue;
        $sm->execute([$az, $m['mezzo']]); $G = $sm->fetchAll(); $tot = array_sum(array_column($G, 'n'));
        $P['mezzi'][] = ['codice' => $m['mezzo'], 'righe' => (int)$m['n'], 'litri' => round((float)$m['l'], 1), 'ultima' => $m['u'], 'km' => $m['km'] !== null ? (int)$m['km'] : null,
            'proposte' => array_values(array_filter(array_map(fn($g) => ['mezzoId' => $g['mezzo_id'] ? (int)$g['mezzo_id'] : null, 'attrezzaturaId' => $g['attrezzatura_id'] ? (int)$g['attrezzatura_id'] : null, 'destId' => $g['dest'] ? (int)$g['dest'] : null,
                'nome' => $g['mezzo_id'] ? ($MZ[(int)$g['mezzo_id']] ?? '') : ($g['attrezzatura_id'] ? ($AT[(int)$g['attrezzatura_id']] ?? '') : ($g['dest'] ? 'travaso in ' . ($CI[(int)$g['dest']] ?? '') : '')),
                'testo' => $g['testo'], 'n' => (int)$g['n'], 'quota' => $tot ? round($g['n'] / $tot, 2) : 0], $G), fn($g) => $g['nome'] !== '' || $g['testo'] !== ''))];
    }
    return $P;
}
/** Proposta «sicura»: un solo abbinamento che copre almeno il 90% dei casi, con almeno 3 casi. */
function gas_tit_sicura(array $p): ?array { $g = $p['proposte'][0] ?? null; return $g && $g['quota'] >= 0.9 && $g['n'] >= 3 && (($g['cisternaId'] ?? 0) || ($g['mezzoId'] ?? 0) || ($g['attrezzaturaId'] ?? 0) || ($g['destId'] ?? 0)) ? $g : null; }

/** Salva un abbinamento (o lo toglie, se vuoto). $tipo: punto (→ cisterna) o mezzo (→ mezzo, attrezzatura o cisterna mobile di destinazione). */
function gas_tit_abbina(int $az, string $tipo, string $codice, ?int $cis, ?int $mz, ?int $at, ?int $dest): void
{
    $pdo = db(); $codice = preg_replace('/[^0-9A-Za-z]/', '', $codice); if ($codice === '') errore('Codice mancante.');
    if ($tipo === 'punto') {
        $pdo->prepare("DELETE FROM gas_alias WHERE azienda_id = ? AND tipo = 'cisterna' AND testo = ?")->execute([$az, "TITANO P$codice"]);
        if ($cis) $pdo->prepare("INSERT INTO gas_alias (azienda_id, tipo, testo, cisterna_id) VALUES (?, 'cisterna', ?, ?)")->execute([$az, "TITANO P$codice", $cis]);
        return;
    }
    $pdo->prepare("DELETE FROM gas_alias WHERE azienda_id = ? AND ((tipo = 'mezzo' AND testo = ?) OR (tipo = 'cisterna' AND testo = ?))")->execute([$az, "TITANO $codice", "TITANO M$codice"]);
    if ($dest) $pdo->prepare("INSERT INTO gas_alias (azienda_id, tipo, testo, cisterna_id) VALUES (?, 'cisterna', ?, ?)")->execute([$az, "TITANO M$codice", $dest]);
    elseif ($mz || $at) $pdo->prepare("INSERT INTO gas_alias (azienda_id, tipo, testo, mezzo_id, attrezzatura_id) VALUES (?, 'mezzo', ?, ?, ?)")->execute([$az, "TITANO $codice", $mz, $at]);
}

/** Righe della tabella provvisoria con quello che diventerebbero nel registro (cisterna, tipo, mezzo, operatore) e cosa manca per importarle. */
function gas_tit_righe(int $az, string $stato, string $dal, string $al, string $punto = ''): array
{
    $pdo = db(); $A = gas_tit_abbinamenti($az);
    $w = ["t.azienda_id = $az", 't.data BETWEEN ' . $pdo->quote($dal) . ' AND ' . $pdo->quote($al)];
    if (isset(GAS_TIT_STATI[$stato])) $w[] = 't.stato = ' . $pdo->quote($stato);
    if ($punto !== '') $w[] = 't.punto = ' . $pdo->quote($punto);
    $CI = []; foreach ($pdo->query("SELECT id, codice FROM gas_cisterne WHERE azienda_id = $az") as $c) $CI[(int)$c['id']] = $c['codice'];
    $MZ = []; foreach ($pdo->query("SELECT id, codice, targa, descrizione FROM mezzi WHERE azienda_id = $az") as $x) $MZ[(int)$x['id']] = trim(($x['targa'] ?: $x['codice']) . ' ' . $x['descrizione']);
    $AT = []; foreach ($pdo->query("SELECT id, codice, descrizione FROM attrezzature WHERE azienda_id = $az") as $x) $AT[(int)$x['id']] = $x['codice'] . ' ' . $x['descrizione'];
    $BD = []; foreach ($pdo->query("SELECT b.badge, b.nome, CONCAT(d.cognome, ' ', d.nome) dn FROM gas_badge b LEFT JOIN dipendenti d ON d.id = b.dipendente_id WHERE b.azienda_id = $az") as $b) $BD[$b['badge']] = $b['dn'] ?: $b['nome'];
    // ultimo giorno coperto dal registro già esistente (Excel o a mano) per cisterna: una riga nuova di quei giorni è un possibile doppione da verificare
    $XL = []; foreach ($pdo->query("SELECT cisterna_id, MAX(data) d FROM gas_movimenti WHERE azienda_id = $az AND origine <> 'software' GROUP BY cisterna_id") as $x) $XL[(int)$x['cisterna_id']] = $x['d'];
    $R = $pdo->query('SELECT t.* FROM gas_titano t WHERE ' . implode(' AND ', $w) . ' ORDER BY t.data DESC, t.ora DESC, t.id DESC LIMIT 3001')->fetchAll();
    $out = [];
    foreach (array_slice($R, 0, 3000) as $r) {
        $v = gas_tit_cosa($r, $A); $manca = [];
        if (!$v['cisterna']) $manca[] = 'pompa ' . $r['punto'] . ' non abbinata a una cisterna';
        if ($r['tipo'] === 'R' && !$v['mezzo'] && !$v['attr'] && !$v['dest']) $manca[] = 'mezzo Titano ' . ($r['mezzo'] ?: '—') . ' non abbinato';
        $verifica = $r['stato'] === 'nuova' && $v['cisterna'] && isset($XL[$v['cisterna']]) && $r['data'] <= $XL[$v['cisterna']];
        $out[] = ['id' => (int)$r['id'], 'punto' => $r['punto'], 'data' => $r['data'], 'ora' => substr((string)$r['ora'], 0, 5), 'tipoTitano' => $r['tipo'], 'operatore' => $r['operatore'], 'operatoreNome' => $BD[$r['operatore']] ?? '',
            'mezzoTitano' => $r['mezzo'], 'km' => $r['km'] !== null ? (int)$r['km'] : null, 'litri' => (float)$r['litri'], 'erogatore' => $r['erogatore'], 'stato' => $r['stato'], 'movimentoId' => $r['movimento_id'] ? (int)$r['movimento_id'] : null, 'rettificata' => (int)$r['rettificata'],
            'deciso' => $r['deciso'], 'decisoDa' => $r['deciso_da'], 'cisterna' => $v['cisterna'] ? ($CI[$v['cisterna']] ?? '') : '', 'tipo' => $v['tipo'],
            'verso' => $v['mezzo'] ? ($MZ[$v['mezzo']] ?? '') : ($v['attr'] ? ($AT[$v['attr']] ?? '') : ($v['dest'] ? 'cisterna ' . ($CI[$v['dest']] ?? '') : '')),
            'manca' => $manca, 'verifica' => $verifica, 'pronta' => $r['stato'] === 'nuova' && !$manca && !$verifica, 'prova' => (float)$r['litri'] < 1 || ($r['mezzo'] !== '' && $r['mezzo'] === $r['operatore'])];
    }
    $C = []; foreach ($pdo->query("SELECT stato, COUNT(*) n, MIN(data) dal, MAX(data) al FROM gas_titano WHERE azienda_id = $az GROUP BY stato") as $c) $C[$c['stato']] = ['n' => (int)$c['n'], 'dal' => $c['dal'], 'al' => $c['al']];
    return ['righe' => $out, 'troppe' => count($R) > 3000 ? 1 : 0, 'conteggi' => $C];
}
/** Cosa diventa una riga nel registro, con gli abbinamenti salvati. */
function gas_tit_cosa(array $r, array $A): array
{
    $v = ['cisterna' => $A['punto'][$r['punto']] ?? null, 'tipo' => 'erogazione', 'mezzo' => null, 'attr' => null, 'dest' => null];
    if ($r['tipo'] === 'C') { $v['tipo'] = 'carico'; return $v; }
    if (isset($A['dest'][$r['mezzo']])) { $v['tipo'] = 'trasferimento'; $v['dest'] = $A['dest'][$r['mezzo']]; }
    elseif (isset($A['mezzo'][$r['mezzo']])) { $v['mezzo'] = $A['mezzo'][$r['mezzo']]['mezzo']; $v['attr'] = $A['mezzo'][$r['mezzo']]['attr']; }
    return $v;
}

/**
 * Importa nel registro le righe scelte (ids) che sono «da importare»: senza la cisterna non si può; senza il mezzo solo se $senzaMezzo (erogazione al solo testo, si abbina dopo).
 * Il badge che manca si crea (senza nome, da abbinare al dipendente). Poi i controlli del registro sui giorni toccati.
 */
function gas_tit_importa(int $az, array $ids, bool $senzaMezzo, string $chi): array
{
    $pdo = db(); $A = gas_tit_abbinamenti($az); $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $n = ['importate' => 0, 'saltate' => 0, 'badgeNuovi' => 0];
    if (!$ids) return $n;
    if (count($ids) > 5000) errore('Massimo 5.000 righe per volta.');
    $BD = []; foreach ($pdo->query("SELECT id, badge, dipendente_id FROM gas_badge WHERE azienda_id = $az") as $b) $BD[$b['badge']] = $b;
    $ins = $pdo->prepare("INSERT INTO gas_movimenti (azienda_id, cisterna_id, data, ora, tipo, litri, mezzo_id, attrezzatura_id, cisterna_dest_id, destinatario, badge_id, dipendente_id, km, origine, chiave, creato, creato_da)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'software', ?, UTC_TIMESTAMP(), ?)");
    $up = $pdo->prepare("UPDATE gas_titano SET stato = 'importata', movimento_id = ?, deciso = UTC_TIMESTAMP(), deciso_da = ? WHERE id = ?");
    $date = [];
    $pdo->beginTransaction();
    try {
        foreach (array_chunk($ids, 1000) as $blocco) {
            foreach ($pdo->query("SELECT * FROM gas_titano WHERE azienda_id = $az AND stato = 'nuova' AND id IN (" . implode(',', $blocco) . ')') as $r) {
                $v = gas_tit_cosa($r, $A);
                if (!$v['cisterna'] || ($v['tipo'] === 'erogazione' && !$v['mezzo'] && !$v['attr'] && !$senzaMezzo)) { $n['saltate']++; continue; }
                $b = $r['operatore']; $bid = $dip = null;
                if ($b !== '' && $b !== '0') {
                    if (!isset($BD[$b])) { $pdo->prepare("INSERT INTO gas_badge (azienda_id, badge, nome) VALUES (?, ?, '')")->execute([$az, mb_substr($b, 0, 20)]); $BD[$b] = ['id' => (int)$pdo->lastInsertId(), 'dipendente_id' => null]; $n['badgeNuovi']++; }
                    $bid = (int)$BD[$b]['id']; $dip = $BD[$b]['dipendente_id'] ? (int)$BD[$b]['dipendente_id'] : null;
                }
                $dest = $v['tipo'] === 'carico' ? 'Carico (Titano, pompa ' . $r['punto'] . ')' : 'Titano mezzo ' . ($r['mezzo'] ?: '—');
                $ins->execute([$az, $v['cisterna'], $r['data'], $r['ora'], $v['tipo'], $r['litri'], $v['mezzo'], $v['attr'], $v['dest'], $dest, $bid, $dip, $v['tipo'] === 'erogazione' && (int)$r['km'] > 0 ? (int)$r['km'] : null, $r['chiave'], $chi]);
                $up->execute([(int)$pdo->lastInsertId(), $chi, (int)$r['id']]); $n['importate']++; $date[] = $r['data'];
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if ($date) $n['controlli'] = gas_controlla($az, min($date), max($date));
    return $n;
}
/** Scarta le righe scelte (prove, doppioni) o le rimette «da importare». */
function gas_tit_scarta(int $az, array $ids, bool $ripristina, string $chi): int
{
    $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return 0;
    $q = db()->prepare($ripristina ? "UPDATE gas_titano SET stato = 'nuova', deciso = NULL, deciso_da = '' WHERE azienda_id = ? AND stato = 'scartata' AND id IN (" . implode(',', $ids) . ')'
        : "UPDATE gas_titano SET stato = 'scartata', deciso = UTC_TIMESTAMP(), deciso_da = ? WHERE azienda_id = ? AND stato = 'nuova' AND id IN (" . implode(',', $ids) . ')');
    $q->execute($ripristina ? [$az] : [$chi, $az]); return $q->rowCount();
}
/** Stato del collegamento per la pagina: ultimi invii dell'agente, richiesta di riallineamento e versione dell'agente. */
function gas_tit_stato(int $az): array
{
    $r = impostazione('titano_richiesta', '');
    return ['invii' => json_decode(impostazione('titano_stato', '[]'), true) ?: [], 'dal' => impostazione('titano_dal', GAS_TIT_DAL), 'prossimoDal' => gas_tit_dal(),
        'richiesta' => $r !== '' ? ['il' => impostazione('titano_richiesta_il', ''), 'da' => impostazione('titano_richiesta_da', ''), 'fatta' => json_decode(impostazione('titano_richiesta_fatta', 'null'), true)] : null,
        'versioneMinima' => PRJ_AGENTE_VERSIONE];
}
/** «Riallinea adesso»: un codice nuovo che l'agente vede al controllo successivo (entro 15 minuti); rimanda tutti i file dal primo giorno ricevibile. */
function gas_tit_richiedi(string $chi): void
{
    $s = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
    foreach (['titano_richiesta' => gmdate('YmdHis') . bin2hex(random_bytes(3)), 'titano_richiesta_il' => gmdate('c'), 'titano_richiesta_da' => $chi, 'titano_richiesta_fatta' => 'null'] as $k => $v) $s->execute([$k, $v]);
}
