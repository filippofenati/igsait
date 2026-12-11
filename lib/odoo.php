<?php
/* v244: collegamento con Odoo (contabilità esterna, in alternativa o accanto a Project).
   Il gestionale parla con Odoo direttamente via internet (API esterna JSON-RPC, piano Odoo «Custom»): nessun agente sui PC.
   Impostazioni: odoo_url, odoo_db, odoo_utente, odoo_chiave (cifrata, mai nei file), odoo_aziende (azienda del gestionale → azienda di Odoo).
   Parte 1: configurazione e prova del collegamento (solo lettura su Odoo). */

function odoo_cfg(): array
{
    $az = json_decode(impostazione('odoo_aziende', '{}'), true);
    if (!empty($GLOBALS['ODOO_ALT'])) { $A = $GLOBALS['ODOO_ALT'];   // v341: un database alternativo può avere utente e chiave propri (migrazione su un altro server)
        return ['url' => $A['url'], 'db' => $A['db'], 'utente' => array_key_exists('utente', $A) ? (string)$A['utente'] : impostazione('odoo_utente', ''),
            'chiave' => array_key_exists('chiave', $A) ? (string)$A['chiave'] !== '' : impostazione('odoo_chiave', '') !== '', 'aziende' => is_array($az) ? $az : []]; }   // v258: database di prova (solo dalle esplorazioni)
    return ['url' => rtrim(impostazione('odoo_url', ''), '/'), 'db' => impostazione('odoo_db', ''), 'utente' => impostazione('odoo_utente', ''),
        'chiave' => impostazione('odoo_chiave', '') !== '', 'aziende' => is_array($az) ? $az : []];
}

/** Chiamata JSON-RPC a Odoo: servizio common/object/db. Errori di Odoo come RuntimeException con il messaggio leggibile. */
function odoo_rpc(string $servizio, string $metodo, array $args, int $timeout = 30)
{
    $C = odoo_cfg(); if ($C['url'] === '') throw new RuntimeException('Indirizzo di Odoo non impostato.');
    if (empty($GLOBALS['ODOO_PROVA_OK'])) uscita_esterna('Odoo');   // v308 (v318: in prova solo verso il database dimostrativo, scelto da ol_target)
    elseif (come_sola_visione()) throw new RuntimeException('In sola visione il collegamento con Odoo non si usa.');
    if (!function_exists('curl_init')) throw new RuntimeException('estensione curl non disponibile sul server');
    $ch = curl_init($C['url'] . '/jsonrpc');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['jsonrpc' => '2.0', 'method' => 'call', 'id' => random_int(1, 1 << 30), 'params' => ['service' => $servizio, 'method' => $metodo, 'args' => $args]])]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    static $attese = 0;   // v260: Odoo Online limita le richieste (HTTP 429): si aspetta e si riprova, fino a 6 volte
    if ($code === 429 && $attese < 6) { $attese++; sleep(min(30, 2 ** $attese)); try { return odoo_rpc($servizio, $metodo, $args, $timeout); } finally { $attese--; } }
    if ($r === false) throw new RuntimeException('Odoo non raggiungibile: ' . $err);
    $j = json_decode((string)$r, true);
    if (!is_array($j)) throw new RuntimeException("Risposta non valida da Odoo (HTTP $code): " . mb_substr(strip_tags((string)$r), 0, 200));
    if (isset($j['error'])) { $e = $j['error']; $m = (string)($e['data']['message'] ?? $e['message'] ?? 'errore');
        throw new RuntimeException('Odoo: ' . mb_substr($m, 0, 400)); }
    return $j['result'] ?? null;
}
function odoo_chiave(): string
{
    if (!empty($GLOBALS['ODOO_ALT']) && array_key_exists('chiave', $GLOBALS['ODOO_ALT'])) { $k = (string)$GLOBALS['ODOO_ALT']['chiave']; if ($k === '') throw new RuntimeException('Chiave API del database Odoo non impostata.'); return $k; }   // v341
    if (!empty($GLOBALS['ODOO_PROVA_OK'])) { $k = (string)(config()['odoo_demo']['chiave'] ?? ''); if ($k === '') throw new RuntimeException('Manca la chiave API del database Odoo dimostrativo: creala in quel database e scrivila in produzione (Amministrazione › Collegamento Odoo), poi ricopia il programma nella prova.'); return $k; }   // v318: chiave propria della demo, mai quella vera
    $k = posta_decifra(impostazione('odoo_chiave', ''));
    if ($k === '') throw new RuntimeException('Chiave di Odoo non impostata.');
    return $k;
}
/** Id dell'utente di Odoo (autenticazione con la chiave API). */
function odoo_uid(): int
{
    static $U = []; $C = odoo_cfg(); $k = $C['url'] . '|' . $C['db'] . '|' . $C['utente']; if (!empty($U[$k])) return $U[$k];   // v341: uno per database e utente
    if ($C['db'] === '' || $C['utente'] === '') throw new RuntimeException('Database o utente di Odoo non impostati.');
    $uid = (int)odoo_rpc('common', 'authenticate', [$C['db'], $C['utente'], odoo_chiave(), []]);
    if (!$uid) throw new RuntimeException('Odoo ha rifiutato utente o chiave: controlla l\'email dell\'utente e la chiave API.');
    return $U[$k] = $uid;
}
/** Metodo di un modello di Odoo (search_read, create, write…). */
function odoo_exec(string $modello, string $metodo, array $args = [], array $kw = [])
{
    $C = odoo_cfg();
    if (!empty($GLOBALS['ODOO_ALT']['quiet']))   // v341: migrazione: nessuna notifica, nessun messaggio nel registro di Odoo, nessuna email
        $kw['context'] = (array)($kw['context'] ?? []) + ['tracking_disable' => true, 'mail_create_nolog' => true, 'mail_create_nosubscribe' => true, 'mail_notrack' => true, 'mail_auto_subscribe_no_notify' => true, 'no_reset_password' => true];
    return odoo_rpc('object', 'execute_kw', [$C['db'], odoo_uid(), odoo_chiave(), $modello, $metodo, $args, (object)$kw]);
}

/** Prova del collegamento: versione, accesso, aziende, permessi di lettura su clienti/fornitori, fatture e pagamenti. Solo lettura. */
function odoo_prova(): array
{
    $P = []; $ok = true;
    $passo = function (string $nome, callable $f) use (&$P, &$ok) {
        try { $v = $f(); $P[] = ['passo' => $nome, 'ok' => 1, 'esito' => $v]; return $v; }
        catch (Throwable $e) { $ok = false; $P[] = ['passo' => $nome, 'ok' => 0, 'esito' => $e->getMessage()]; return null; }
    };
    $ver = $passo('Odoo raggiungibile', function () { $v = odoo_rpc('common', 'version', [], 15); return 'versione ' . ($v['server_version'] ?? '?'); });
    if ($ver === null) return ['ok' => 0, 'passi' => $P];
    $uid = $passo('Accesso con utente e chiave', fn() => 'utente n. ' . odoo_uid());
    if ($uid === null) return ['ok' => 0, 'passi' => $P];
    $aziende = [];
    $passo('Aziende in Odoo', function () use (&$aziende) {
        $aziende = array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['name'], 'piva' => $c['vat'] ?: ''], odoo_exec('res.company', 'search_read', [[]], ['fields' => ['name', 'vat'], 'limit' => 50]));
        return count($aziende) . ' (' . implode(', ', array_column($aziende, 'nome')) . ')';
    });
    $passo('Lettura di clienti e fornitori', fn() => odoo_exec('res.partner', 'search_count', [[]]) . ' contatti');
    $passo('Lettura delle fatture', fn() => odoo_exec('account.move', 'search_count', [[['move_type', 'in', ['out_invoice', 'in_invoice', 'out_refund', 'in_refund']]]]) . ' fatture e note di credito');
    $passo('Lettura dei pagamenti', fn() => odoo_exec('account.payment', 'search_count', [[]]) . ' pagamenti');
    $passo('Conti analitici (per i cantieri)', fn() => odoo_exec('account.analytic.account', 'search_count', [[]]) . ' conti analitici');
    return ['ok' => $ok ? 1 : 0, 'passi' => $P, 'aziende' => $aziende];
}

function odoo_api(string $a): void
{
    $u = richiedi_amministratore();
    switch ($a) {
        case 'odoo_dati':
            $C = odoo_cfg();
            $az = array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'] ?? $x['ragione_sociale'] ?? ''], db()->query('SELECT * FROM aziende ORDER BY id')->fetchAll());
            json_out(['cfg' => $C, 'aziende' => $az, 'ol' => ['prova' => amb_prova(), 'disponibile' => ol_disponibile(), 'provaUrl' => impostazione('odoo_prova_url', ''), 'provaChiave' => impostazione('odoo_prova_chiave', '') !== '',
                'demo' => amb_prova() ? (config()['odoo_demo'] ?? null) : null, 'attivo' => impostazione('ol_attivo', '0') === '1']]);   // v318
        case 'odoo_salva':
            $in = input();
            $url = trim((string)($in['url'] ?? ''));
            if ($url !== '' && !preg_match('#^https://[a-z0-9.\-]+(:\d+)?/?$#i', $url)) errore('Indirizzo non valido: scrivi solo l\'indirizzo, per esempio https://nome.odoo.com');
            $db = trim((string)($in['db'] ?? '')); if ($db === '' && preg_match('#^https://([a-z0-9\-]+)\.odoo\.com#i', $url, $m)) $db = strtolower($m[1]);   // su Odoo Online il database ha il nome dell'indirizzo
            $ute = trim((string)($in['utente'] ?? ''));
            if (mb_strlen($db) > 100 || mb_strlen($ute) > 150) errore('Database o utente troppo lunghi.');
            $map = [];
            foreach ((array)($in['aziende'] ?? []) as $k => $v) if ((int)$k > 0 && (int)$v > 0) $map[(string)(int)$k] = (int)$v;
            $set = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
            foreach (['odoo_url' => rtrim($url, '/'), 'odoo_db' => $db, 'odoo_utente' => $ute, 'odoo_aziende' => json_encode((object)$map)] as $k => $v) $set->execute([$k, $v]);
            $k = trim((string)($in['chiave'] ?? ''));
            if ($k !== '') { if (!preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $k)) errore('La chiave non sembra una chiave API di Odoo.'); $set->execute(['odoo_chiave', posta_cifra($k)]); registra('odoo_chiave', 'impostata'); }
            if (!empty($in['togliChiave'])) { $set->execute(['odoo_chiave', '']); registra('odoo_chiave', 'tolta'); }
            if (array_key_exists('provaUrl', $in) && !amb_prova()) {   // v318: database Odoo dimostrativo per l'ambiente di prova (mai quello vero)
                $pu = rtrim(trim((string)$in['provaUrl']), '/');
                if ($pu !== '' && !preg_match('#^https://[a-z0-9\-]+\.odoo\.com$#i', $pu)) errore('Database dimostrativo: scrivi solo l\'indirizzo, per esempio https://nome-demo.odoo.com');
                if ($pu !== '' && $pu === rtrim($url, '/')) errore('Il database dimostrativo non può essere quello vero del collegamento.');
                $set->execute(['odoo_prova_url', $pu]);
                $pk = trim((string)($in['provaChiave'] ?? ''));
                if ($pk !== '') { if (!preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $pk)) errore('La chiave non sembra una chiave API di Odoo.'); $set->execute(['odoo_prova_chiave', posta_cifra($pk)]); registra('odoo_prova_chiave', 'impostata'); }
            }
            registra('odoo_salva', 'impostazioni del collegamento');
            json_out(['ok' => true, 'cfg' => odoo_cfg()]);
        case 'odoo_prova':
            $r = odoo_prova(); registra('odoo_prova', $r['ok'] ? 'riuscita' : 'non riuscita');
            json_out($r);
        case 'odoo_guida':   // v339: guida per i programmatori (come i dati vanno da Project a Odoo)
            $f = __DIR__ . '/modelli/odoo_programmatori.md'; if (!is_file($f)) errore('Guida non trovata sul server.', 404);
            json_out(['testo' => (string)file_get_contents($f), 'file' => array_keys(ODOO_GUIDA_FILE)]);
        case 'odoo_guida_scarica':   // v339: guida e sorgenti citati in un pacchetto (solo codice: niente configurazione, chiavi o dati)
            if (!class_exists('ZipArchive')) errore('Sul server manca l\'estensione PHP zip.', 500);
            $zf = tempnam(sys_get_temp_dir(), 'ogu'); $z = new ZipArchive(); if ($z->open($zf, ZipArchive::OVERWRITE) !== true) errore('Impossibile creare il pacchetto.', 500);
            $z->addFile(__DIR__ . '/modelli/odoo_programmatori.md', 'LEGGIMI_come_funziona.md');
            foreach (ODOO_GUIDA_FILE as $nome => $rel) if (is_file(__DIR__ . '/' . $rel)) $z->addFile(__DIR__ . '/' . $rel, 'sorgenti/' . $nome);
            $z->addFromString('VERSIONE.txt', 'Gestionale ' . VERSIONE_WEB . ' - pacchetto creato il ' . gmdate('d/m/Y H:i') . " UTC\n");
            $z->close(); registra('odoo_guida_scarica', 'guida e sorgenti del collegamento con Odoo');
            header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="IGSA_Odoo_guida_programmatori.zip"'); header('Content-Length: ' . filesize($zf));
            readfile($zf); @unlink($zf); exit;
    }
}
/** v339: sorgenti allegati alla guida per i programmatori (nome nel pacchetto => percorso sotto lib/). Solo codice: la configurazione non c'è mai. */
const ODOO_GUIDA_FILE = ['lib/odoo.php' => 'odoo.php', 'lib/odoomig.php' => 'odoomig.php', 'lib/odoolink.php' => 'odoolink.php', 'lib/conversioni.php' => 'conversioni.php',
    'lib/olmovimenti.php' => 'olmovimenti.php', 'lib/olprimanota.php' => 'olprimanota.php', 'lib/prjsync.php' => 'prjsync.php', 'lib/modelli/prj_agente.py' => 'modelli/prj_agente.py'];
