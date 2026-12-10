<?php
/**
 * Calendario degli eventi dell'ufficio personale (corsi, visite, formazione) della divisione Strade.
 * - ogni evento è legato a un tipo di documento: i partecipanti hanno il documento collegato con la data prevista di acquisizione;
 * - avvisi ai dipendenti per email e per WhatsApp (API Cloud di Meta) o SMS: alla conferma, 7, 3 e 1 giorno prima;
 * - costi dei corsi: totale da pagare, richiesta di pagamento all'amministrazione, pagato, RP (prefatturazione della fattura del fornitore).
 */
declare(strict_types=1);

const EV_PROMEMORIA = [7, 3, 1];   // giorni prima dell'evento
const EV_TZ = 'Europe/Rome';

function ev_tabelle_crea(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_doc_tipi', 'occorrente')) $pdo->exec('ALTER TABLE str_doc_tipi ADD occorrente TEXT NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_rp (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, fornitore_id INT NULL, data DATE NOT NULL,
      totale DECIMAL(12,2) NOT NULL DEFAULT 0, note TEXT NULL, creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_rp (azienda_id, anno, numero),
      CONSTRAINT fk_rp_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_rp_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_eventi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo_id INT NULL, titolo VARCHAR(200) NOT NULL, data DATE NOT NULL,
      ora_inizio TIME NULL, ora_fine TIME NULL, fornitore_id INT NULL, luogo VARCHAR(255) NOT NULL DEFAULT '', occorrente TEXT NULL, note TEXT NULL,
      stato VARCHAR(12) NOT NULL DEFAULT 'programmato', svolto_il DATETIME NULL, svolto_da VARCHAR(60) NOT NULL DEFAULT '',
      importo DECIMAL(12,2) NULL, pagamento VARCHAR(12) NOT NULL DEFAULT 'da_pagare', pag_richiesto DATETIME NULL, pag_richiesto_da VARCHAR(60) NOT NULL DEFAULT '',
      pagato_il DATE NULL, pagato_da VARCHAR(60) NOT NULL DEFAULT '', rp_id INT NULL,
      creato DATETIME NOT NULL, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_ev_data (azienda_id, data),
      CONSTRAINT fk_ev_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_ev_tipo FOREIGN KEY (tipo_id) REFERENCES str_doc_tipi(id) ON DELETE SET NULL,
      CONSTRAINT fk_ev_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE SET NULL, CONSTRAINT fk_ev_rp FOREIGN KEY (rp_id) REFERENCES str_rp(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_evento_part (id INT AUTO_INCREMENT PRIMARY KEY, evento_id INT NOT NULL, dipendente_id INT NOT NULL, doc_id INT NULL, doc_creato TINYINT(1) NOT NULL DEFAULT 0,
      esito VARCHAR(10) NOT NULL DEFAULT '', aggiunto DATETIME NOT NULL, UNIQUE KEY uk_evp (evento_id, dipendente_id), KEY k_evp_dip (dipendente_id),
      CONSTRAINT fk_evp_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE CASCADE, CONSTRAINT fk_evp_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE,
      CONSTRAINT fk_evp_doc FOREIGN KEY (doc_id) REFERENCES str_dip_doc(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_evento_avvisi (id INT AUTO_INCREMENT PRIMARY KEY, evento_id INT NOT NULL, dipendente_id INT NOT NULL, momento VARCHAR(12) NOT NULL, canale VARCHAR(10) NOT NULL,
      destinatario VARCHAR(160) NOT NULL DEFAULT '', esito VARCHAR(10) NOT NULL, dettaglio VARCHAR(255) NOT NULL DEFAULT '', inviato DATETIME NOT NULL, KEY k_eva (evento_id, dipendente_id, momento),
      CONSTRAINT fk_eva_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE CASCADE) $T");
}

/** v60: listino dei fornitori (corsi) e righe di costo sotto il singolo evento. */
function ev_costi_tabelle_crea(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_forn_listino (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, fornitore_id INT NOT NULL, codice VARCHAR(40) NOT NULL DEFAULT '', descrizione VARCHAR(255) NOT NULL,
      um VARCHAR(12) NOT NULL DEFAULT 'cad', prezzo DECIMAL(12,2) NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, ordine INT NOT NULL DEFAULT 0, KEY k_fl_forn (fornitore_id),
      CONSTRAINT fk_fl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_fl_forn FOREIGN KEY (fornitore_id) REFERENCES fornitori(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_evento_costi (id INT AUTO_INCREMENT PRIMARY KEY, evento_id INT NOT NULL, voce_id INT NULL, descrizione VARCHAR(255) NOT NULL, um VARCHAR(12) NOT NULL DEFAULT 'cad',
      quantita DECIMAL(10,2) NOT NULL DEFAULT 1, prezzo DECIMAL(12,2) NOT NULL DEFAULT 0, ordine INT NOT NULL DEFAULT 0, KEY k_ec_ev (evento_id),
      CONSTRAINT fk_ec_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE CASCADE, CONSTRAINT fk_ec_voce FOREIGN KEY (voce_id) REFERENCES str_forn_listino(id) ON DELETE SET NULL) $T");
}

/**
 * v209 (schema 131): costi per persona, mezzo o attrezzatura e con l'articolo del listino del fornitore.
 * - str_evento_costi.part_id → str_evento_part (personale) oppure mzpart_id → str_evento_mezzi (mezzi e attrezzature), CHECK: al massimo uno;
 *   togliendo il partecipante dall'evento si tolgono le sue righe (CASCADE). Le righe vecchie senza partecipante restano «a corpo».
 * - str_evento_costi.listino_id → listini (SET NULL): il listino del fornitore da cui viene il prezzo dell'articolo.
 */
function ev_costi_partecipanti(PDO $pdo, string $T): void
{
    // calendario e costi dei mezzi sono funzioni a sé (menu dei mezzi): nei menu personalizzati vanno dove sta «Mezzi e attrezzature», subito dopo
    if (tabella_esiste('menu_cfg')) foreach ($pdo->query("SELECT azienda_id, divisione_id, padre, ordine FROM menu_cfg WHERE chiave = 'strrisorse'")->fetchAll() as $m)
        foreach (['strcalmezzi' => 1, 'strcostimezzi' => 2] as $k => $d) if (!$pdo->query('SELECT 1 FROM menu_cfg WHERE divisione_id = ' . (int)$m['divisione_id'] . " AND chiave = '$k'")->fetch())
            $pdo->prepare("INSERT INTO menu_cfg (azienda_id, divisione_id, chiave, etichetta, padre, ordine, nascosta, aggiornato, aggiornato_da) VALUES (?, ?, ?, '', ?, ?, 0, UTC_TIMESTAMP(), 'aggiornamento v209')")
                ->execute([$m['azienda_id'], $m['divisione_id'], $k, $m['padre'], $m['ordine'] === null ? null : (int)$m['ordine'] + $d]);
    if (!tabella_esiste('str_evento_costi') || colonna_esiste('str_evento_costi', 'part_id')) return;
    $pdo->exec('ALTER TABLE str_evento_costi ADD part_id INT NULL AFTER evento_id, ADD mzpart_id INT NULL AFTER part_id, ADD listino_id INT NULL AFTER articolo_id, ADD KEY k_ec_part (part_id), ADD KEY k_ec_mzp (mzpart_id),
        ADD CONSTRAINT fk_ec_part FOREIGN KEY (part_id) REFERENCES str_evento_part(id) ON DELETE CASCADE, ADD CONSTRAINT fk_ec_mzp FOREIGN KEY (mzpart_id) REFERENCES str_evento_mezzi(id) ON DELETE CASCADE,
        ADD CONSTRAINT fk_ec_lis FOREIGN KEY (listino_id) REFERENCES listini(id) ON DELETE SET NULL, ADD CONSTRAINT ck_ec_uno CHECK (part_id IS NULL OR mzpart_id IS NULL)');
}

/* ---------------- impostazioni degli avvisi (per azienda) ---------------- */
function ev_config(int $az): array
{
    $c = json_decode(impostazione("str_avvisi_$az", ''), true) ?: [];
    return $c + ['canale' => 'nessuno', 'wa_token' => '', 'wa_phone_id' => '', 'wa_template' => 'promemoria_evento', 'wa_lingua' => 'it', 'wa_versione' => 'v23.0',
        'sms_key' => '', 'sms_secret' => '', 'sms_mittente' => 'IGSA', 'telefono_avvisi' => '3402308459', 'email_amministrazione' => '', 'email_attiva' => 1];
}
function ev_config_salva(int $az, array $c): void
{
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["str_avvisi_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
}
/** Configurazione senza segreti, per l'interfaccia. */
function ev_config_json(int $az): array
{
    $c = ev_config($az);
    return ['canale' => $c['canale'], 'waToken' => $c['wa_token'] !== '', 'waPhoneId' => $c['wa_phone_id'], 'waTemplate' => $c['wa_template'], 'waLingua' => $c['wa_lingua'], 'waVersione' => $c['wa_versione'],
        'smsKey' => $c['sms_key'], 'smsSecret' => $c['sms_secret'] !== '', 'smsMittente' => $c['sms_mittente'], 'telefonoAvvisi' => $c['telefono_avvisi'],
        'emailAmministrazione' => $c['email_amministrazione'], 'emailAttiva' => (int)$c['email_attiva']];
}

/* ---------------- date ---------------- */
function ev_oggi(): string { return (new DateTimeImmutable('now', new DateTimeZone(EV_TZ)))->format('Y-m-d'); }
function ev_giorni_a(string $data): int { return (int)(new DateTimeImmutable(ev_oggi()))->diff(new DateTimeImmutable($data))->format('%r%a'); }
function ev_quando(array $e): string
{
    $g = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'][(int)date('w', strtotime($e['data']))];
    $s = $g . ' ' . date('d/m/Y', strtotime($e['data']));
    if (!empty($e['ora_inizio'])) $s .= ' ore ' . substr((string)$e['ora_inizio'], 0, 5) . (!empty($e['ora_fine']) ? '-' . substr((string)$e['ora_fine'], 0, 5) : '');
    return $s;
}

/* ---------------- telefono e messaggi ---------------- */
/** Numero in formato internazionale senza + (es. 393401234567); '' se non valido. */
function ev_telefono(string $t): string
{
    $t = preg_replace('/[^\d+]/', '', $t);
    if (str_starts_with($t, '+')) $t = substr($t, 1); elseif (str_starts_with($t, '00')) $t = substr($t, 2);
    elseif (preg_match('/^3\d{8,9}$/', $t)) $t = '39' . $t;   // cellulare italiano senza prefisso
    return preg_match('/^\d{9,15}$/', $t) ? $t : '';
}
function ev_intestazione(string $momento): string
{
    return match ($momento) { 'conferma' => 'Iscrizione', 'modifica' => 'VARIAZIONE', 'annullato' => 'ANNULLATO', '7' => 'Promemoria: tra 7 giorni', '3' => 'Promemoria: tra 3 giorni', '1' => 'Promemoria: domani', default => 'Avviso' };
}
/** Parti del messaggio (uguali per email, SMS e parametri del modello WhatsApp). */
function ev_parti(array $e, array $d, string $momento, array $cfg): array
{
    $occ = trim(preg_replace('/\s+/', ' ', (string)($e['occorrente'] ?? '')));
    $dove = trim((string)$e['luogo']) . (!empty($e['fornitore']) ? ' (' . $e['fornitore'] . ')' : '');
    $int = ev_intestazione($momento);
    if (ctype_digit($momento)) { $g = ev_giorni_a($e['data']); $int = $g <= 0 ? 'Promemoria: oggi' : ($g === 1 ? 'Promemoria: domani' : "Promemoria: tra $g giorni"); }   // giorni effettivi (anche se il promemoria parte in ritardo)
    return ['intestazione' => $int, 'nome' => trim($d['nome'] . ' ' . $d['cognome']), 'titolo' => $e['titolo'], 'quando' => ev_quando($e),
        'dove' => $dove !== '' ? $dove : '-', 'occorrente' => $occ !== '' ? $occ : '-', 'note' => trim(preg_replace('/\s+/', ' ', (string)($e['note'] ?? ''))), 'telefono' => $cfg['telefono_avvisi'] ?: '3402308459'];
}
function ev_testo(array $p, string $momento): string
{
    if ($momento === 'annullato') return "{$p['intestazione']} - {$p['nome']}, l'evento «{$p['titolo']}» di {$p['quando']} è stato annullato. Per informazioni chiama il {$p['telefono']}.";
    return "{$p['intestazione']} - {$p['nome']}, sei inserito in: {$p['titolo']}. Quando: {$p['quando']}. Dove: {$p['dove']}. DPI e attrezzatura da portare: {$p['occorrente']}."
        . ($p['note'] !== '' ? " Note: {$p['note']}." : '') . " Se non puoi partecipare avvisa subito il {$p['telefono']}.";
}
function ev_testo_email(array $p, string $momento): string
{
    if ($momento === 'annullato') return ev_testo($p, $momento);
    return "{$p['intestazione']}\n\nCiao {$p['nome']},\nsei inserito in: {$p['titolo']}\n\nQuando: {$p['quando']}\nDove: {$p['dove']}\nDPI e attrezzatura da portare: {$p['occorrente']}\n"
        . ($p['note'] !== '' ? "Note: {$p['note']}\n" : '') . "\nSe non puoi partecipare avvisa subito il {$p['telefono']}.";
}
function ev_http(string $url, array $opz): array
{
    if (!function_exists('curl_init')) return [0, 'estensione curl non disponibile sul server'];
    $ch = curl_init($url);
    curl_setopt_array($ch, $opz + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    return [$code, $r === false ? $err : (string)$r];
}
/** Invia il messaggio breve (WhatsApp o SMS). Ritorna [esito, dettaglio]. */
function ev_invia_messaggio(array $cfg, string $tel, array $p, string $momento): array
{
    if (in_array($cfg['canale'], ['whatsapp', 'sms'], true) && uscita_trattieni($cfg['canale'], $tel, (string)$p['titolo'], ev_testo($p, $momento))) return ['ok', 'ambiente di prova: messaggio nella posta di prova'];   // v308
    if ($cfg['canale'] === 'whatsapp') {
        if ($cfg['wa_token'] === '' || $cfg['wa_phone_id'] === '') return ['errore', 'WhatsApp non configurato'];
        $par = array_map(fn($v) => ['type' => 'text', 'text' => mb_substr(trim(preg_replace('/\s+/', ' ', (string)$v)) ?: '-', 0, 500)],
            [$p['intestazione'], $p['nome'], $p['titolo'], $p['quando'], $p['dove'], $momento === 'annullato' ? '-' : $p['occorrente'], $p['telefono']]);
        $body = ['messaging_product' => 'whatsapp', 'to' => $tel, 'type' => 'template',
            'template' => ['name' => $cfg['wa_template'], 'language' => ['code' => $cfg['wa_lingua'] ?: 'it'], 'components' => [['type' => 'body', 'parameters' => $par]]]];
        [$code, $r] = ev_http('https://graph.facebook.com/' . ($cfg['wa_versione'] ?: 'v23.0') . '/' . rawurlencode($cfg['wa_phone_id']) . '/messages', [CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . posta_decifra($cfg['wa_token']), 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
        if ($code >= 200 && $code < 300) return ['ok', 'WhatsApp inviato'];
        $j = json_decode($r, true); return ['errore', 'WhatsApp: ' . mb_substr((string)($j['error']['message'] ?? $r ?: "HTTP $code"), 0, 200)];
    }
    if ($cfg['canale'] === 'sms') {
        if ($cfg['sms_key'] === '' || $cfg['sms_secret'] === '') return ['errore', 'SMS non configurato'];
        [$code, $r] = ev_http('https://api.smshosting.it/rest/api/sms/send', [CURLOPT_POST => true, CURLOPT_USERPWD => $cfg['sms_key'] . ':' . posta_decifra($cfg['sms_secret']),
            CURLOPT_POSTFIELDS => http_build_query(['to' => $tel, 'from' => mb_substr($cfg['sms_mittente'] ?: 'IGSA', 0, 11), 'text' => mb_substr(ev_testo($p, $momento), 0, 600)])]);
        if ($code >= 200 && $code < 300) return ['ok', 'SMS inviato'];
        $j = json_decode($r, true); return ['errore', 'SMS: ' . mb_substr((string)($j['errorMsg'] ?? $j['message'] ?? $r ?: "HTTP $code"), 0, 200)];
    }
    return ['saltato', 'messaggi non attivi'];
}

/** Evento con i dati per gli avvisi. */
function ev_carica(int $id): ?array
{
    $e = db()->query("SELECT e.*, f.ragione_sociale fornitore FROM str_eventi e LEFT JOIN fornitori f ON f.id = e.fornitore_id WHERE e.id = $id")->fetch();
    return $e ?: null;
}
/**
 * Invia l'avviso $momento ai partecipanti indicati (tutti se vuoto) e lo registra; ritorna i conteggi.
 * Un avviso già riuscito per lo stesso momento e canale non si ripete (salvo 'modifica').
 */
function ev_avvisa(int $evId, string $momento, array $dipIds = []): array
{
    $e = ev_carica($evId); if (!$e) return [];
    $cfg = ev_config((int)$e['azienda_id']);
    $q = 'SELECT d.* FROM str_evento_part p JOIN v_dipendenti_strade d ON d.id = p.dipendente_id WHERE p.evento_id = ' . $evId . ($dipIds ? ' AND d.id IN (' . implode(',', array_map('intval', $dipIds)) . ')' : '') . " AND p.esito <> 'assente'";
    $gia = db()->prepare("SELECT 1 FROM str_evento_avvisi WHERE evento_id = ? AND dipendente_id = ? AND momento = ? AND canale = ? AND esito = 'ok' LIMIT 1");
    $ins = db()->prepare('INSERT INTO str_evento_avvisi (evento_id, dipendente_id, momento, canale, destinatario, esito, dettaglio, inviato) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
    $n = ['email' => 0, 'messaggi' => 0, 'errori' => 0, 'senzaEmail' => 0, 'senzaTelefono' => 0];
    foreach (db()->query($q)->fetchAll() as $d) {
        $p = ev_parti($e, $d, $momento, $cfg);
        if ((int)$cfg['email_attiva']) {
            $mail = trim((string)$d['email']);
            if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) { $n['senzaEmail']++; }
            else { $gia->execute([$evId, $d['id'], $momento, 'email']);
                if ($momento === 'modifica' || !$gia->fetch()) {
                    try { invia_email($mail, "{$p['intestazione']}: {$p['titolo']} - " . date('d/m/Y', strtotime($e['data'])),
                            ev_testo_email($p, $momento) . "\n\nNon rispondere a questa email: per qualsiasi comunicazione chiama il {$p['telefono']}.");
                        $ins->execute([$evId, $d['id'], $momento, 'email', $mail, 'ok', '']); $n['email']++; }
                    catch (Throwable $x) { $ins->execute([$evId, $d['id'], $momento, 'email', $mail, 'errore', mb_substr($x->getMessage(), 0, 250)]); $n['errori']++; }
                } }
        }
        if ($cfg['canale'] !== 'nessuno') {
            $tel = ev_telefono((string)$d['telefono']);
            if ($tel === '') { $n['senzaTelefono']++; }
            else { $gia->execute([$evId, $d['id'], $momento, $cfg['canale']]);
                if ($momento === 'modifica' || !$gia->fetch()) {
                    [$es, $det] = ev_invia_messaggio($cfg, $tel, $p, $momento);
                    $ins->execute([$evId, $d['id'], $momento, $cfg['canale'], $tel, $es, mb_substr($det, 0, 250)]);
                    if ($es === 'ok') $n['messaggi']++; elseif ($es === 'errore') $n['errori']++;
                } }
        }
    }
    return $n;
}

/**
 * Promemoria 7, 3 e 1 giorno prima: si invia il più vicino già dovuto e non ancora inviato,
 * solo a chi era già iscritto prima di quel giorno (chi è stato aggiunto dopo ha già avuto la conferma con tutti i dati).
 * Gira al massimo una volta l'ora (o sempre con $forza), da cron.php o dalle richieste degli utenti collegati.
 */
function ev_promemoria(bool $forza = false): array
{
    $ult = impostazione('str_eventi_giro', '');
    if (!$forza && $ult !== '' && strtotime($ult . ' UTC') > time() - 3600) return ['saltato' => 1];
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('str_eventi_giro', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([gmdate('Y-m-d H:i:s')]);
    $lock = cartella_allegati() . '/eventi.lock'; $fh = @fopen($lock, 'c'); if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) return ['inCorso' => 1];
    $oggi = ev_oggi(); $tot = ['eventi' => 0, 'email' => 0, 'messaggi' => 0, 'errori' => 0];
    try {
        @set_time_limit(300);
        $st = db()->prepare("SELECT id, data FROM str_eventi WHERE stato = 'programmato' AND data > ? AND data <= ? ORDER BY data");
        $st->execute([$oggi, (new DateTimeImmutable($oggi))->modify('+' . max(EV_PROMEMORIA) . ' days')->format('Y-m-d')]);
        foreach ($st->fetchAll() as $e) {
            $g = ev_giorni_a($e['data']);
            $k = null; foreach (EV_PROMEMORIA as $x) if ($g <= $x) $k = $x;   // il promemoria più vicino già dovuto
            if ($k === null) continue;
            $dovuto = (new DateTimeImmutable($e['data']))->modify("-$k days")->format('Y-m-d');
            $ids = [];
            foreach (db()->query("SELECT dipendente_id, aggiunto FROM str_evento_part WHERE evento_id = {$e['id']} AND esito <> 'assente'") as $p) {
                $agg = (new DateTimeImmutable($p['aggiunto'] . ' UTC'))->setTimezone(new DateTimeZone(EV_TZ))->format('Y-m-d');
                if ($agg < $dovuto) $ids[] = (int)$p['dipendente_id'];
            }
            if (!$ids) continue;
            $n = ev_avvisa((int)$e['id'], (string)$k, $ids); $tot['eventi']++;
            foreach (['email', 'messaggi', 'errori'] as $c) $tot[$c] += $n[$c] ?? 0;
        }
    } finally { flock($fh, LOCK_UN); fclose($fh); }
    if ($tot['email'] || $tot['messaggi'] || $tot['errori']) registra('eventi_promemoria', "{$tot['eventi']} eventi: {$tot['email']} email, {$tot['messaggi']} messaggi, {$tot['errori']} errori");
    return $tot;
}

/* ---------------- documenti dei partecipanti ---------------- */
/** Scadenza calcolata dalla validità del tipo (null se il tipo non ha validità). */
function ev_scadenza(array $tp, string $data): ?string
{
    return $tp['validita_mesi'] ? date('Y-m-d', strtotime("$data +{$tp['validita_mesi']} months -1 day")) : null;
}
/** Collega (o crea) il documento del tipo dell'evento a ogni partecipante e ne aggiorna la data prevista di acquisizione. */
function ev_collega_documenti(int $evId, string $chi): void
{
    $e = db()->query("SELECT * FROM str_eventi WHERE id = $evId")->fetch(); if (!$e || !$e['tipo_id'] || $e['stato'] === 'annullato') return;
    $tp = db()->query('SELECT * FROM str_doc_tipi WHERE id = ' . (int)$e['tipo_id'])->fetch(); if (!$tp) return;
    $agg = ($tp['rinnovo'] ?? 'nuovo') === 'aggiorna';
    foreach (db()->query("SELECT * FROM str_evento_part WHERE evento_id = $evId")->fetchAll() as $p) {
        if ($e['stato'] === 'svolto' && $p['esito'] !== '') continue;   // già registrato
        $doc = $p['doc_id'] ? db()->query('SELECT * FROM v_str_dip_doc WHERE id = ' . (int)$p['doc_id'])->fetch() : null;
        if ($doc && (int)$doc['tipo_id'] !== (int)$e['tipo_id']) { ev_scollega($p, $e); $doc = null; }   // cambiato il tipo dell'evento
        if (!$doc) {
            // aggiorna: il documento del dipendente (il più recente); nuovo: un documento ancora da fare (senza data), altrimenti se ne crea uno
            $doc = db()->query('SELECT * FROM v_str_dip_doc WHERE dipendente_id = ' . (int)$p['dipendente_id'] . ' AND tipo_id = ' . (int)$e['tipo_id'] . ' AND padre_id IS NULL'
                . ($agg ? '' : ' AND data IS NULL') . ' ORDER BY COALESCE(scadenza, data, prevista) DESC, id DESC LIMIT 1')->fetch() ?: null;
            $creato = 0;
            if (!$doc) {
                $doc = ['id' => dpers_scrivi(0, ['dipendente_id' => (int)$p['dipendente_id'], 'tipo_id' => (int)$e['tipo_id'], 'prevista' => $e['data'], 'note' => 'Da fare: ' . mb_substr($e['titolo'], 0, 200), 'origine' => 'evento'], $chi)]; $creato = 1;
            }
            db()->prepare('UPDATE str_evento_part SET doc_id = ?, doc_creato = ? WHERE id = ?')->execute([$doc['id'], $creato, $p['id']]);
        }
        dpers_scrivi((int)$doc['id'], ['prevista' => $e['data']], $chi);
    }
}
/** Toglie il collegamento al documento: il documento creato dall'evento e mai compilato si elimina, altrimenti si toglie la data prevista. */
function ev_scollega(array $p, array $e): void
{
    if (!$p['doc_id']) return;
    $doc = db()->query('SELECT d.*, (SELECT COUNT(*) FROM allegati a WHERE a.tipo = \'str_dipdoc\' AND a.ref_id = d.id) n_all FROM v_str_dip_doc d WHERE d.id = ' . (int)$p['doc_id'])->fetch();
    if (!$doc) return;
    if ((int)$p['doc_creato'] && !$doc['data'] && !$doc['scadenza'] && !(int)$doc['n_all']) {
        db()->prepare('UPDATE str_evento_part SET doc_id = NULL WHERE id = ?')->execute([$p['id']]);
        db()->prepare('DELETE FROM documenti WHERE id = ?')->execute([$doc['id']]);
    } elseif ($doc['prevista'] === $e['data']) db()->prepare('UPDATE documenti_personale SET prevista = NULL WHERE documento_id = ?')->execute([$doc['id']]);
}
/**
 * Corso svolto: per i presenti il documento prende la data del corso (e la scadenza dalla validità del tipo);
 * per i documenti che si aggiornano le date precedenti passano nello storico. Per gli assenti si toglie la data prevista.
 */
function ev_registra_esito(int $evId, array $presenti, string $chi): array
{
    $e = db()->query("SELECT * FROM str_eventi WHERE id = $evId")->fetch();
    $tp = $e['tipo_id'] ? db()->query('SELECT * FROM str_doc_tipi WHERE id = ' . (int)$e['tipo_id'])->fetch() : null;
    $n = ['presenti' => 0, 'assenti' => 0, 'documenti' => 0];
    ev_collega_documenti($evId, $chi);
    foreach (db()->query("SELECT * FROM str_evento_part WHERE evento_id = $evId")->fetchAll() as $p) {
        $pres = in_array((int)$p['dipendente_id'], $presenti, true);
        db()->prepare('UPDATE str_evento_part SET esito = ? WHERE id = ?')->execute([$pres ? 'presente' : 'assente', $p['id']]);
        if (!$pres) { $n['assenti']++; ev_scollega($p, $e); continue; }
        $n['presenti']++;
        if (!$tp || !$p['doc_id']) continue;
        $doc = db()->query('SELECT * FROM v_str_dip_doc WHERE id = ' . (int)$p['doc_id'])->fetch(); if (!$doc) continue;
        if ($doc['data'] === $e['data']) continue;   // già aggiornato
        if (($tp['rinnovo'] ?? 'nuovo') === 'aggiorna' && ($doc['data'] || $doc['scadenza']))
            db()->prepare('INSERT INTO str_dip_doc_rinnovi (doc_id, data, scadenza, prevista, numero, ore, livello, stato, registrato, registrato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$doc['id'], $doc['data'], $doc['scadenza'], $doc['prevista'], $doc['numero'], $doc['ore'], $doc['livello'], $doc['stato'], $chi]);
        $note = trim((string)$doc['note']); if (str_starts_with($note, 'Da fare: ')) $note = 'Da evento: ' . substr($note, 9);
        dpers_scrivi((int)$doc['id'], ['data' => $e['data'], 'scadenza' => ev_scadenza($tp, $e['data']), 'prevista' => null, 'note' => $note], $chi);
        $n['documenti']++;
    }
    db()->prepare("UPDATE str_eventi SET stato = 'svolto', svolto_il = UTC_TIMESTAMP(), svolto_da = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute([$chi, $chi, $evId]);
    return $n;
}

/**
 * v214 (schema 135): l'RP di prefatturazione è un documento del motore (tipo RP, ciclo passivo, fornitore): testata in md_teste,
 * righe in md_righe (articolo del listino del fornitore: origine_riga_id = riga del documento LIF valido alla data dell'evento, prezzo del listino)
 * con il collegamento all'evento e al partecipante (persona, mezzo o attrezzatura) in md_righe_eventi.
 * Il costo dell'evento è la somma delle sue righe di RP; l'evento è nell'RP se ha righe. Tolti str_rp, str_evento_costi, str_eventi.rp_id e importo.
 */
function rp_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'RP', 'Riepilogo di prefatturazione (RP)', 'passivo', 'fornitore', '', 1, 'LIF', 37, '')")->execute([$az]);
    return md_tipo($az, 'RP');
}
function ev_rp_documenti(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS md_righe_eventi (riga_id INT NOT NULL PRIMARY KEY, evento_id INT NOT NULL, part_id INT NULL, mzpart_id INT NULL, KEY k_mre_ev (evento_id), KEY k_mre_p (part_id), KEY k_mre_m (mzpart_id),
        CONSTRAINT fk_mre_r FOREIGN KEY (riga_id) REFERENCES md_righe(id) ON DELETE CASCADE, CONSTRAINT fk_mre_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id),
        CONSTRAINT fk_mre_p FOREIGN KEY (part_id) REFERENCES str_evento_part(id), CONSTRAINT fk_mre_m FOREIGN KEY (mzpart_id) REFERENCES str_evento_mezzi(id),
        CONSTRAINT ck_mre_uno CHECK (part_id IS NULL OR mzpart_id IS NULL)) $T");
    if (!tabella_esiste('str_rp') && !colonna_esiste('str_eventi', 'rp_id')) return;
    $fk = fn(string $t, string $n) => (bool)$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$n'")->fetchColumn();
    $costi = tabella_esiste('str_evento_costi');
    // copia di sicurezza cifrata
    $arch = ['str_rp' => tabella_esiste('str_rp') ? $pdo->query('SELECT * FROM str_rp')->fetchAll() : [], 'str_evento_costi' => $costi ? $pdo->query('SELECT * FROM str_evento_costi')->fetchAll() : [],
        'str_eventi' => $pdo->query('SELECT id, azienda_id, ambito, fornitore_id, titolo, data, importo, rp_id FROM str_eventi WHERE importo IS NOT NULL OR rp_id IS NOT NULL')->fetchAll()];
    if ($arch['str_rp'] || $arch['str_evento_costi'] || $arch['str_eventi']) {
        $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        if (file_put_contents("$dir/rp_costi_v214.json", json_encode($arch, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Copia di RP e costi non riuscita: aggiornamento annullato.');
        require_once __DIR__ . '/backup_cifra.php'; try { backup_cifra_file("$dir/rp_costi_v214.json"); } catch (Throwable $e) { }
    }
    $insH = $pdo->prepare('INSERT INTO md_teste (azienda_id, tipo_id, anno, numero, data, stato, fornitore_id, note, creato, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
    $insR = $pdo->prepare('INSERT INTO md_righe (testa_id, ordine, articolo_id, descrizione, um, quantita, prezzo, importo, origine_riga_id, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'\')');
    $insE = $pdo->prepare('INSERT INTO md_righe_eventi (riga_id, evento_id, part_id, mzpart_id) VALUES (?, ?, ?, ?)');
    $righe = function (int $h, array $E) use ($pdo, $insR, $insE, $costi): float {
        $o = 0; $tot = 0.0;
        foreach ($E as $e) {
            $K = $costi ? $pdo->query('SELECT * FROM str_evento_costi WHERE evento_id = ' . (int)$e['id'] . ' ORDER BY ordine, id')->fetchAll() : [];
            if (!$K && $e['importo'] !== null) $K = [['articolo_id' => null, 'listino_id' => null, 'descrizione' => 'Costo a corpo · ' . $e['titolo'], 'um' => 'a corpo', 'quantita' => 1, 'prezzo' => $e['importo'], 'part_id' => null, 'mzpart_id' => null]];
            foreach ($K as $k) {
                $or = ($k['listino_id'] ?? null) && ($k['articolo_id'] ?? null) ? ($pdo->query('SELECT id FROM md_righe WHERE testa_id = ' . (int)$k['listino_id'] . ' AND articolo_id = ' . (int)$k['articolo_id'] . ' LIMIT 1')->fetchColumn() ?: null) : null;
                $imp = round((float)$k['quantita'] * (float)$k['prezzo'], 2); $tot += $imp;
                $insR->execute([$h, ++$o, $k['articolo_id'] ?? null, mb_substr((string)$k['descrizione'], 0, 255), mb_substr((string)$k['um'], 0, 12), $k['quantita'], $k['prezzo'], $imp, $or]);
                $insE->execute([(int)$pdo->lastInsertId(), $e['id'], $k['part_id'] ?? null, $k['mzpart_id'] ?? null]);
            }
        }
        return $tot;
    };
    $num = function (int $az, int $t, int $anno, ?int $voluto = null) use ($pdo): int {
        if ($voluto && !$pdo->query("SELECT 1 FROM md_teste WHERE azienda_id = $az AND tipo_id = $t AND anno = $anno AND numero = $voluto")->fetchColumn()) return $voluto;
        return (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM md_teste WHERE azienda_id = $az AND tipo_id = $t AND anno = $anno")->fetchColumn();
    };
    // 1) RP già fatti: documenti RP confermati con lo stesso numero
    if (tabella_esiste('str_rp')) foreach ($pdo->query('SELECT * FROM str_rp ORDER BY id')->fetchAll() as $r) {
        $E = $pdo->query('SELECT * FROM str_eventi WHERE rp_id = ' . (int)$r['id'] . ' ORDER BY data, id')->fetchAll(); if (!$E) continue;
        $t = (int)rp_tipo((int)$r['azienda_id'])['id'];
        $insH->execute([$r['azienda_id'], $t, $r['anno'], $num((int)$r['azienda_id'], $t, (int)$r['anno'], (int)$r['numero']), $r['data'], 'confermato', $r['fornitore_id'], $r['note'], $r['creato'], $r['creato_da'], $r['creato_da']]);
        $h = (int)$pdo->lastInsertId(); $tot = $righe($h, $E); $pdo->exec("UPDATE md_teste SET totale = $tot WHERE id = $h");
    }
    // 2) eventi con costi ma non ancora in un RP: un RP in bozza per fornitore e ambito
    $q = 'SELECT * FROM str_eventi WHERE ' . (colonna_esiste('str_eventi', 'rp_id') ? 'rp_id IS NULL AND ' : '') . 'fornitore_id IS NOT NULL AND (importo IS NOT NULL' . ($costi ? ' OR EXISTS (SELECT 1 FROM str_evento_costi k WHERE k.evento_id = str_eventi.id)' : '') . ") AND stato <> 'annullato' ORDER BY azienda_id, fornitore_id, ambito, data, id";
    $G = []; foreach ($pdo->query($q)->fetchAll() as $e) $G[$e['azienda_id'] . '|' . $e['fornitore_id'] . '|' . $e['ambito']][] = $e;
    foreach ($G as $k => $E) {
        [$az, $f] = array_map('intval', explode('|', $k)); $t = (int)rp_tipo($az)['id']; $anno = (int)gmdate('Y');
        $insH->execute([$az, $t, $anno, $num($az, $t, $anno), gmdate('Y-m-d'), 'bozza', $f, 'Costi inseriti negli eventi prima della v214', gmdate('Y-m-d H:i:s'), 'aggiornamento', 'aggiornamento']);
        $h = (int)$pdo->lastInsertId(); $tot = $righe($h, $E); $pdo->exec("UPDATE md_teste SET totale = $tot WHERE id = $h");
    }
    // 3) via le tabelle e le colonne sostituite
    if ($fk('str_eventi', 'fk_ev_rp')) $pdo->exec('ALTER TABLE str_eventi DROP FOREIGN KEY fk_ev_rp');
    $drop = array_values(array_filter(['rp_id', 'importo'], fn($c) => colonna_esiste('str_eventi', $c)));
    if ($drop) $pdo->exec('ALTER TABLE str_eventi ' . implode(', ', array_map(fn($c) => "DROP COLUMN $c", $drop)));
    if ($costi) $pdo->exec('DROP TABLE str_evento_costi');
    if (tabella_esiste('str_rp')) $pdo->exec('DROP TABLE str_rp');
}
