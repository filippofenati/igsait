<?php
/**
 * v230 — Registro PEC (una casella per azienda).
 * - Le PEC restano nella casella del gestore: il programma la legge in IMAP (senza scaricare né cancellare) e salva solo la scheda
 *   (busta, testo trascritto, elenco degli allegati con l'impronta). Gli allegati si leggono dalla casella quando si aprono.
 * - Entrata: «da smistare» → lo smistatore compila collegamenti (accordo quadro, attuativo, ODL, cantiere, documento, persone, mezzi,
 *   fornitore, committente…), ufficio dell'organigramma e persone (lettura monitorata, riscontro entro una data) → «smistata»: solo ora la vedono i destinatari.
 * - Uscita: inviata dal programma (SMTP del gestore + copia nella cartella «Inviata» in IMAP) o da Outlook (letta dalla cartella «Inviata», da smistare).
 *   Le risposte ereditano i collegamenti della PEC a cui rispondono. Ricevute (accettazione, consegna, mancata consegna) agganciate alla PEC come albero.
 * - Registro: numero progressivo per anno e verso (E/U), assegnato allo smistamento (entrata) o all'invio (uscita).
 * - Conservazione: stato «da conservare» (entrata smistata; uscita con l'esito della consegna); l'invio a IX (Able Tech) arriva con le sue API.
 */
if (!defined('PREVISTO')) exit;

const PEC_COLL = [   // collegamenti di ricerca: tipo => [etichetta, tabella]
    'aq' => ['Accordo quadro', 'str_accordi_quadro'], 'att' => ['Attuativo', 'str_attuativi'], 'odl' => ['ODL', 'str_odl'], 'cantiere' => ['Cantiere', 'cantieri'],
    'documento' => ['Documento (rapportino, prestazione, ordine, fattura…)', 'md_teste'], 'contratto' => ['Contratto', 'contratti'],
    'cliente' => ['Committente / cliente', 'clienti'], 'fornitore' => ['Fornitore', 'fornitori'], 'dipendente' => ['Persona', 'dipendenti'],
    'mezzo' => ['Mezzo', 'mezzi'], 'attrezzatura' => ['Attrezzatura', 'attrezzature']];
const PEC_RICEVUTE = ['accettazione' => 'Accettazione', 'non-accettazione' => 'Non accettazione', 'presa-in-carico' => 'Presa in carico', 'avvenuta-consegna' => 'Consegna',
    'mancata-consegna' => 'Mancata consegna', 'preavviso-mancata-consegna' => 'Preavviso di mancata consegna', 'rilevazione-virus' => 'Rilevazione virus'];
const PEC_CONSEGNA = ['' => '', 'inviata' => 'Inviata', 'accettata' => 'Accettata', 'parziale' => 'Consegnata in parte', 'consegnata' => 'Consegnata', 'mancata' => 'Mancata consegna', 'non_accettata' => 'Non accettata'];
const PEC_CONS = ['' => '', 'da_conservare' => 'Da conservare', 'inviata' => 'Inviata in conservazione', 'conservata' => 'Conservata', 'errore' => 'Errore di conservazione'];
const PEC_MAX_GIRO = 40;

function pec_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_caselle (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, indirizzo VARCHAR(150) NOT NULL DEFAULT '', utente VARCHAR(150) NOT NULL DEFAULT '',
        password TEXT NULL, imap_host VARCHAR(120) NOT NULL DEFAULT '', imap_porta SMALLINT NOT NULL DEFAULT 993, smtp_host VARCHAR(120) NOT NULL DEFAULT '', smtp_porta SMALLINT NOT NULL DEFAULT 465,
        smtp_sicurezza VARCHAR(4) NOT NULL DEFAULT 'ssl', cartella_in VARCHAR(100) NOT NULL DEFAULT 'INBOX', cartella_out VARCHAR(100) NOT NULL DEFAULT '', dal DATE NULL, attiva TINYINT(1) NOT NULL DEFAULT 0,
        stato TEXT NULL, ultimo DATETIME NULL, esito VARCHAR(500) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_pecc_az (azienda_id), CONSTRAINT fk_pecc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_messaggi (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, casella_id INT NOT NULL, verso CHAR(1) NOT NULL, tipo VARCHAR(30) NOT NULL DEFAULT 'pec',
        padre_id INT NULL, risposta_a_id INT NULL, anno SMALLINT NULL, numero INT NULL, message_id VARCHAR(250) NOT NULL DEFAULT '', rif_message_id VARCHAR(250) NOT NULL DEFAULT '',
        cartella VARCHAR(100) NOT NULL DEFAULT '', uidvalidity BIGINT NULL, uid BIGINT NULL, data DATETIME NOT NULL, mittente VARCHAR(250) NOT NULL DEFAULT '', mittente_nome VARCHAR(250) NOT NULL DEFAULT '',
        destinatari TEXT NULL, cc TEXT NULL, oggetto VARCHAR(500) NOT NULL DEFAULT '', testo MEDIUMTEXT NULL, allegati TEXT NULL, dimensione INT NOT NULL DEFAULT 0, impronta CHAR(64) NOT NULL DEFAULT '',
        stato VARCHAR(15) NOT NULL DEFAULT 'da_smistare', consegna VARCHAR(15) NOT NULL DEFAULT '', cons_stato VARCHAR(15) NOT NULL DEFAULT '', cons_id VARCHAR(120) NOT NULL DEFAULT '', cons_il DATETIME NULL,
        cons_esito VARCHAR(500) NOT NULL DEFAULT '', ufficio_nodo_id INT NULL, note TEXT NULL, smistata_da VARCHAR(60) NOT NULL DEFAULT '', smistata_il DATETIME NULL,
        creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_pecm_num (azienda_id, verso, anno, numero), KEY k_pecm_lista (azienda_id, stato, data), KEY k_pecm_msg (casella_id, message_id(120)), KEY k_pecm_rif (casella_id, rif_message_id(120)),
        KEY k_pecm_padre (padre_id), KEY k_pecm_risp (risposta_a_id), KEY k_pecm_cons (cons_stato), FULLTEXT KEY ft_pecm (oggetto, testo, mittente, destinatari),
        CONSTRAINT fk_pecm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_pecm_cas FOREIGN KEY (casella_id) REFERENCES pec_caselle(id),
        CONSTRAINT fk_pecm_padre FOREIGN KEY (padre_id) REFERENCES pec_messaggi(id) ON DELETE SET NULL, CONSTRAINT fk_pecm_risp FOREIGN KEY (risposta_a_id) REFERENCES pec_messaggi(id) ON DELETE SET NULL,
        CONSTRAINT fk_pecm_uff FOREIGN KEY (ufficio_nodo_id) REFERENCES org_nodi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_collegamenti (pec_id INT NOT NULL, tipo VARCHAR(15) NOT NULL, ref_id INT NOT NULL, PRIMARY KEY (pec_id, tipo, ref_id), KEY k_pecl_ref (tipo, ref_id),
        CONSTRAINT fk_pecl_pec FOREIGN KEY (pec_id) REFERENCES pec_messaggi(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_destinatari (pec_id INT NOT NULL, utente_id INT NOT NULL, monitora TINYINT(1) NOT NULL DEFAULT 0, riscontro_entro DATE NULL, letta_il DATETIME NULL,
        riscontro_il DATETIME NULL, riscontro_nota VARCHAR(500) NOT NULL DEFAULT '', PRIMARY KEY (pec_id, utente_id), KEY k_pecd_ut (utente_id, letta_il),
        CONSTRAINT fk_pecd_pec FOREIGN KEY (pec_id) REFERENCES pec_messaggi(id) ON DELETE CASCADE, CONSTRAINT fk_pecd_ut FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_richieste (id INT AUTO_INCREMENT PRIMARY KEY, pec_id INT NOT NULL, utente_id INT NOT NULL, testo TEXT NULL, stato VARCHAR(10) NOT NULL DEFAULT 'aperta',
        risposta_id INT NULL, creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, evasa_il DATETIME NULL, KEY k_pecr_stato (stato), KEY k_pecr_pec (pec_id),
        CONSTRAINT fk_pecr_pec FOREIGN KEY (pec_id) REFERENCES pec_messaggi(id) ON DELETE CASCADE, CONSTRAINT fk_pecr_ut FOREIGN KEY (utente_id) REFERENCES utenti(id),
        CONSTRAINT fk_pecr_risp FOREIGN KEY (risposta_id) REFERENCES pec_messaggi(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pec_eventi (id INT AUTO_INCREMENT PRIMARY KEY, pec_id INT NOT NULL, quando DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, utente VARCHAR(60) NOT NULL DEFAULT '',
        azione VARCHAR(30) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '', KEY k_pece_pec (pec_id), CONSTRAINT fk_pece_pec FOREIGN KEY (pec_id) REFERENCES pec_messaggi(id) ON DELETE CASCADE) $T");
}

/* ---------------- IMAP su SSL (senza estensioni PHP) ---------------- */
final class Imap
{
    private $s; private int $n = 0;
    public function __construct(string $host, int $porta, string $utente, string $password)
    {
        uscita_esterna('la casella PEC');   // v308
        $loc = in_array($host, ['127.0.0.1', 'localhost'], true);   // solo per le prove in locale
        $ctx = stream_context_create(['ssl' => ['verify_peer' => !$loc, 'verify_peer_name' => !$loc, 'allow_self_signed' => $loc, 'SNI_enabled' => true]]);
        $this->s = @stream_socket_client("ssl://$host:$porta", $en, $es, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->s) throw new RuntimeException("Collegamento alla casella PEC $host:$porta non riuscito ($es).");
        stream_set_timeout($this->s, 60);
        $this->riga();
        [$st] = $this->cmd('LOGIN ' . $this->q($utente) . ' ' . $this->q($password));
        if ($st !== 'OK') throw new RuntimeException('Utente o password della casella PEC non accettati dal gestore.');
    }
    private function q(string $v): string { return '"' . addcslashes($v, '"\\') . '"'; }
    private function riga(): string { $l = fgets($this->s, 65536); if ($l === false) throw new RuntimeException('La casella PEC non risponde.'); return $l; }
    /** Comando: [stato OK/NO/BAD, righe di risposta (con i letterali {n} uniti alla riga)] */
    public function cmd(string $c): array
    {
        $t = 'A' . (++$this->n); fwrite($this->s, "$t $c\r\n"); $R = [];
        for (;;) {
            $l = $this->riga();
            while (preg_match('/\{(\d+)\}\r\n$/', $l, $m)) { $lit = ''; $n = (int)$m[1]; while (strlen($lit) < $n) { $x = fread($this->s, min(65536, $n - strlen($lit))); if ($x === false || $x === '') throw new RuntimeException('Lettura dalla casella PEC interrotta.'); $lit .= $x; }
                $l = substr($l, 0, -strlen($m[0])) . "\0LIT" . count($R) . "\0" . $this->riga(); $R['lit' . count($R)] = $lit; }
            if (str_starts_with($l, "$t ")) { $st = strtoupper(strtok(substr($l, strlen($t) + 1), ' ')); return [$st, $R, trim($l)]; }
            $R[] = rtrim($l, "\r\n");
        }
    }
    /** [uidvalidity, uidnext] */
    public function seleziona(string $cartella): array
    {
        [$st, $R, $fine] = $this->cmd('EXAMINE ' . $this->q($cartella)); if ($st !== 'OK') throw new RuntimeException("Cartella «{$cartella}» non trovata nella casella PEC ($fine).");
        $v = 0; $nx = 0; foreach ($R as $k => $l) if (is_int($k)) { if (preg_match('/UIDVALIDITY (\d+)/', $l, $m)) $v = (int)$m[1]; if (preg_match('/UIDNEXT (\d+)/', $l, $m)) $nx = (int)$m[1]; }
        return [$v, $nx];
    }
    /** UID dei messaggi con UID > $dopo (e, alla prima lettura, dalla data $dal). */
    public function uid_nuovi(int $dopo, ?string $dal): array
    {
        $q = 'UID SEARCH UID ' . ($dopo + 1) . ':*' . ($dal ? ' SINCE ' . date('j-M-Y', strtotime($dal)) : '');
        [$st, $R] = $this->cmd($q); $o = [];
        foreach ($R as $k => $l) if (is_int($k) && str_starts_with($l, '* SEARCH')) foreach (preg_split('/\s+/', trim(substr($l, 8))) as $x) if ((int)$x > $dopo) $o[] = (int)$x;
        sort($o); return $o;
    }
    public function uid_da_message_id(string $mid): ?int
    {
        [$st, $R] = $this->cmd('UID SEARCH HEADER Message-ID ' . $this->q($mid));
        foreach ($R as $k => $l) if (is_int($k) && preg_match('/^\* SEARCH (\d+)/', $l, $m)) return (int)$m[1];
        return null;
    }
    public function scarica(int $uid): ?string
    {
        [$st, $R] = $this->cmd("UID FETCH $uid BODY.PEEK[]"); if ($st !== 'OK') return null;
        foreach ($R as $k => $v) if (is_string($k)) return $v;
        return null;
    }
    /** Cartelle: [nome => attributi] */
    public function cartelle(): array
    {
        [$st, $R] = $this->cmd('LIST "" "*"'); $o = [];
        foreach ($R as $k => $l) if (is_int($k) && preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', $l, $m)) $o[trim(stripslashes(trim($m[2])), '"')] = $m[1];
        return $o;
    }
    public function aggiungi(string $cartella, string $raw): void
    {
        fwrite($this->s, 'A' . (++$this->n) . ' APPEND ' . $this->q($cartella) . ' (\\Seen) {' . strlen($raw) . "}\r\n"); $t = 'A' . $this->n;
        $l = $this->riga(); if ($l[0] !== '+') throw new RuntimeException('Copia nella cartella della posta inviata rifiutata: ' . trim($l));
        fwrite($this->s, $raw . "\r\n");
        for (;;) { $l = $this->riga(); if (str_starts_with($l, "$t ")) { if (strtoupper(strtok(substr($l, strlen($t) + 1), ' ')) !== 'OK') throw new RuntimeException('Copia nella posta inviata non riuscita: ' . trim($l)); return; } }
    }
    public function chiudi(): void { if ($this->s) { @fwrite($this->s, 'A' . (++$this->n) . " LOGOUT\r\n"); @fclose($this->s); $this->s = null; } }
}

/* ---------------- casella ---------------- */
function pec_casella(int $az): array
{
    $c = db()->query("SELECT * FROM pec_caselle WHERE azienda_id = $az")->fetch();
    return $c ?: ['id' => 0, 'azienda_id' => $az, 'indirizzo' => '', 'utente' => '', 'password' => '', 'imap_host' => '', 'imap_porta' => 993, 'smtp_host' => '', 'smtp_porta' => 465, 'smtp_sicurezza' => 'ssl',
        'cartella_in' => 'INBOX', 'cartella_out' => '', 'dal' => null, 'attiva' => 0, 'stato' => null, 'ultimo' => null, 'esito' => ''];
}
function pec_casella_json(array $c): array
{
    return ['id' => (int)$c['id'], 'indirizzo' => $c['indirizzo'], 'utente' => $c['utente'], 'password' => $c['password'] ? 1 : 0, 'imapHost' => $c['imap_host'], 'imapPorta' => (int)$c['imap_porta'],
        'smtpHost' => $c['smtp_host'], 'smtpPorta' => (int)$c['smtp_porta'], 'smtpSicurezza' => $c['smtp_sicurezza'], 'cartellaIn' => $c['cartella_in'], 'cartellaOut' => $c['cartella_out'],
        'dal' => $c['dal'] ?? '', 'attiva' => (int)$c['attiva'], 'ultimo' => $c['ultimo'] ?? '', 'esito' => $c['esito']];
}
function pec_imap(array $c): Imap { return new Imap($c['imap_host'], (int)$c['imap_porta'], $c['utente'] ?: $c['indirizzo'], posta_decifra((string)$c['password'])); }

/* ---------------- lettura dei messaggi ---------------- */
function pec_indirizzi(string $v): array
{
    $v = mime_decodifica_intestazione($v); $o = [];
    preg_match_all('/[\w.+\'-]+@[\w-]+(?:\.[\w-]+)+/u', $v, $m); foreach ($m[0] as $x) $o[] = strtolower($x);
    return array_values(array_unique($o));
}
function pec_msgid(string $v): string { return preg_match('/<([^>]+)>/', $v, $m) ? $m[1] : trim($v); }
/** Messaggio della casella → scheda: tipo (pec, ricevute, anomalia, email), busta e testo del messaggio originale; allegati del messaggio (senza i file tecnici della busta). */
function pec_analizza(string $raw): array
{
    $M = mime_leggi($raw); $h = $M['h'];
    $tr = strtolower(trim($h['x-trasporto'] ?? '')); $ric = strtolower(trim($h['x-ricevuta'] ?? ''));
    if ($ric === 'errore-consegna') $ric = 'mancata-consegna'; if ($ric === 'preavviso-errore-consegna') $ric = 'preavviso-mancata-consegna';
    $tipo = $ric !== '' && $ric !== 'posta-certificata' ? $ric : ($tr === 'posta-certificata' ? 'pec' : ($tr === 'errore' ? 'anomalia' : 'email'));
    $o = ['tipo' => $tipo, 'message_id' => pec_msgid($h['message-id'] ?? ''), 'rif_message_id' => pec_msgid($h['x-riferimento-message-id'] ?? ''), 'in_reply_to' => pec_msgid($h['in-reply-to'] ?? '')];
    $int = $M; $tecnici = [];
    if ($tipo === 'pec' && $M['inclusi']) {   // busta di trasporto: il messaggio originale è postacert.eml
        foreach ($M['allegati'] as $i => $a) if (preg_match('/^(postacert\.eml|daticert\.xml|smime\.p7s)$/i', $a[0])) $tecnici[] = $i;
        $int = $M['inclusi'][0]; $o['in_reply_to'] = pec_msgid($int['h']['in-reply-to'] ?? '') ?: $o['in_reply_to'];
        $o['message_id_originale'] = pec_msgid($int['h']['message-id'] ?? '');
    }
    $hh = $int['h'];
    [$nm, $em] = email_in($hh['from'] ?? ''); if ($tipo === 'pec' && $em === '') [$nm, $em] = email_in($h['reply-to'] ?? $h['from'] ?? '');
    $o['mittente'] = $em; $o['mittente_nome'] = mb_substr(preg_replace('/^Per conto di:\s*/i', '', $nm), 0, 250);
    $o['destinatari'] = pec_indirizzi($hh['to'] ?? ''); $o['cc'] = pec_indirizzi($hh['cc'] ?? '');
    $o['oggetto'] = mb_substr(mime_decodifica_intestazione($hh['subject'] ?? ''), 0, 500);
    if ($tipo !== 'pec' && $tipo !== 'email' && $tipo !== 'anomalia') $o['oggetto'] = mb_substr(preg_replace('/^(ACCETTAZIONE|CONSEGNA|AVVISO DI [A-Z ]+|ANOMALIA MESSAGGIO|POSTA CERTIFICATA):\s*/i', '', mime_decodifica_intestazione($h['subject'] ?? '')), 0, 500);
    $d = strtotime((string)($hh['date'] ?? $h['date'] ?? '')); $o['data'] = gmdate('Y-m-d H:i:s', $d ?: time());
    $t = $int['testo'] !== '' ? $int['testo'] : html_in_testo($int['html']); $o['testo'] = mb_substr(trim($t), 0, 60000);
    $A = $tipo === 'pec' ? $int['allegati'] : array_values(array_filter($M['allegati'], fn($a, $i) => !in_array($i, $tecnici, true), ARRAY_FILTER_USE_BOTH));
    $o['allegati'] = array_map(fn($a, $i) => ['i' => $i, 'nome' => mb_substr($a[0], 0, 200), 'mime' => $a[1], 'byte' => strlen($a[2]), 'sha256' => hash('sha256', $a[2])], $A, array_keys($A));
    if ($tipo === 'avvenuta-consegna' || $tipo === 'mancata-consegna') {   // destinatario della ricevuta (dai dati di certificazione)
        foreach ($M['allegati'] as $a) if (strtolower($a[0]) === 'daticert.xml' && preg_match('/<consegna>([^<]+)<\/consegna>/', $a[2], $m)) $o['consegna_a'] = strtolower(trim($m[1]));
    }
    return $o;
}
/** Allegato $i del messaggio (come elencato in pec_analizza): [nome, mime, contenuto] */
function pec_allegato_da_raw(string $raw, string $tipo, int $i): ?array
{
    $M = mime_leggi($raw);
    if ($tipo === 'pec' && $M['inclusi']) return $M['inclusi'][0]['allegati'][$i] ?? null;
    $A = array_values(array_filter($M['allegati'], fn($a) => !($tipo === 'pec' && preg_match('/^(postacert\.eml|daticert\.xml|smime\.p7s)$/i', $a[0]))));
    return $A[$i] ?? null;
}

/* ---------------- registrazione dei messaggi letti dalla casella ---------------- */
function pec_numero_nuovo(int $az, string $verso, int $anno): int
{
    return (int)db()->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM pec_messaggi WHERE azienda_id = $az AND verso = " . db()->quote($verso) . " AND anno = $anno FOR UPDATE")->fetchColumn();
}
function pec_evento(int $id, string $chi, string $azione, string $nota = ''): void
{
    db()->prepare('INSERT INTO pec_eventi (pec_id, utente, azione, nota) VALUES (?, ?, ?, ?)')->execute([$id, $chi, $azione, mb_substr($nota, 0, 500)]);
}
/** Registra un messaggio letto da una cartella (se non c'è già); ritorna l'id o 0. */
function pec_importa(array $c, string $cartella, int $uv, int $uid, string $raw, string $verso): int
{
    $A = pec_analizza($raw); $cid = (int)$c['id']; $az = (int)$c['azienda_id'];
    $mid = $A['message_id'] ?: 'sha256:' . hash('sha256', $raw);
    $st = db()->prepare('SELECT id FROM pec_messaggi WHERE casella_id = ? AND message_id = ? AND verso = ? LIMIT 1'); $st->execute([$cid, $mid, $verso]);
    if ($x = (int)$st->fetchColumn()) { db()->prepare('UPDATE pec_messaggi SET cartella = ?, uidvalidity = ?, uid = ?, dimensione = ?, impronta = ? WHERE id = ?')->execute([$cartella, $uv, $uid, strlen($raw), hash('sha256', $raw), $x]); return 0; }
    $ric = isset(PEC_RICEVUTE[$A['tipo']]);
    if ($verso === 'U' && $A['tipo'] !== 'email' && $A['tipo'] !== 'pec') return 0;   // nella posta inviata solo i messaggi spediti
    $padre = null; $risp = null;
    if ($ric && $A['rif_message_id'] !== '') { $st = db()->prepare("SELECT id FROM pec_messaggi WHERE casella_id = ? AND verso = 'U' AND message_id = ? LIMIT 1"); $st->execute([$cid, $A['rif_message_id']]); $padre = (int)$st->fetchColumn() ?: null; }
    if (!$ric && $A['in_reply_to'] !== '') { $st = db()->prepare('SELECT id FROM pec_messaggi WHERE casella_id = ? AND (message_id = ? OR rif_message_id = ?) AND padre_id IS NULL LIMIT 1'); $st->execute([$cid, $A['in_reply_to'], $A['in_reply_to']]); $risp = (int)$st->fetchColumn() ?: null; }
    $stato = $ric ? 'ricevuta' : 'da_smistare'; $anno = null; $num = null;
    if ($verso === 'U') { $anno = (int)substr($A['data'], 0, 4); $num = pec_numero_nuovo($az, 'U', $anno); }
    $J = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    db()->prepare('INSERT INTO pec_messaggi (azienda_id, casella_id, verso, tipo, padre_id, risposta_a_id, anno, numero, message_id, rif_message_id, cartella, uidvalidity, uid, data, mittente, mittente_nome,
        destinatari, cc, oggetto, testo, allegati, dimensione, impronta, stato, consegna, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$az, $cid, $ric ? 'E' : $verso, $verso === 'U' ? 'pec' : $A['tipo'], $padre, $risp, $anno, $num, $mid, ($ric ? $A['rif_message_id'] : ($A['message_id_originale'] ?? '')), $cartella, $uv, $uid, $A['data'], $A['mittente'], $A['mittente_nome'],
            $J($ric ? (isset($A['consegna_a']) ? [$A['consegna_a']] : []) : $A['destinatari']), $J($ric ? [] : $A['cc']), $A['oggetto'], $A['testo'], $J($A['allegati']), strlen($raw), hash('sha256', $raw),
            $stato, $verso === 'U' ? 'inviata' : '', 'casella']);
    $id = (int)db()->lastInsertId();
    if ($verso === 'U') {   // ricevute arrivate prima del messaggio (inviato da Outlook e letto dopo): si agganciano ora
        db()->prepare("UPDATE pec_messaggi SET padre_id = ? WHERE casella_id = ? AND rif_message_id = ? AND padre_id IS NULL AND id <> ? AND tipo IN ('" . implode("','", array_keys(PEC_RICEVUTE)) . "')")->execute([$id, $cid, $mid, $id]);
        pec_evento($id, 'casella', 'registrata', 'dalla posta inviata (' . $cartella . ')'); pec_consegna($id);
    } elseif ($padre) pec_consegna($padre);
    return $id;
}
/** Esito della consegna di una PEC in uscita dalle sue ricevute; con l'esito definitivo diventa «da conservare» (se smistata). */
function pec_consegna(int $id): void
{
    $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id")->fetch(); if (!$m || $m['verso'] !== 'U') return;
    $R = db()->query("SELECT tipo, destinatari FROM pec_messaggi WHERE padre_id = $id")->fetchAll();
    $n = count(array_unique(array_merge(json_decode($m['destinatari'] ?: '[]', true) ?: [], json_decode($m['cc'] ?: '[]', true) ?: []))) ?: 1;
    $c = ['accettazione' => 0, 'non-accettazione' => 0, 'avvenuta-consegna' => 0, 'mancata-consegna' => 0];
    foreach ($R as $r) if (isset($c[$r['tipo']])) $c[$r['tipo']]++;
    $k = $c['non-accettazione'] ? 'non_accettata' : ($c['avvenuta-consegna'] >= $n ? 'consegnata' : ($c['mancata-consegna'] && $c['avvenuta-consegna'] + $c['mancata-consegna'] >= $n ? ($c['avvenuta-consegna'] ? 'parziale' : 'mancata')
        : ($c['avvenuta-consegna'] ? 'parziale' : ($c['accettazione'] ? 'accettata' : 'inviata'))));
    $fin = in_array($k, ['consegnata', 'mancata', 'non_accettata'], true) || ($k === 'parziale' && $c['avvenuta-consegna'] + $c['mancata-consegna'] >= $n);
    db()->prepare("UPDATE pec_messaggi SET consegna = ?, cons_stato = IF(? AND stato = 'smistata' AND cons_stato = '', 'da_conservare', cons_stato) WHERE id = ?")->execute([$k, $fin ? 1 : 0, $id]);
}
/** Lettura della casella: posta inviata (prima, per agganciare le ricevute) e posta in arrivo; al più ogni 5 minuti salvo $forza. */
function pec_controlla(int $az, bool $forza = false): array
{
    $c = pec_casella($az);
    if (!$c['id'] || !(int)$c['attiva']) return ['nuove' => 0, 'errore' => 'casella non attiva'];
    if (!$forza && $c['ultimo'] && strtotime($c['ultimo'] . ' UTC') > time() - 300) return ['nuove' => 0, 'errore' => '', 'saltato' => 1];
    $lock = cartella_allegati() . "/pec_$az.lock"; $fh = @fopen($lock, 'c'); if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) return ['nuove' => 0, 'errore' => 'lettura già in corso'];
    $S = json_decode((string)$c['stato'], true) ?: []; $n = 0; $err = ''; $nuove = [];
    try {
        @set_time_limit(180); $im = pec_imap($c); $tot = 0;
        foreach (array_filter([[$c['cartella_out'], 'U'], [$c['cartella_in'] ?: 'INBOX', 'E']], fn($x) => $x[0] !== '') as [$cart, $verso]) {
            [$uv] = $im->seleziona($cart); $k = $cart;
            if (($S[$k]['uv'] ?? 0) !== $uv) $S[$k] = ['uv' => $uv, 'uid' => 0];
            foreach ($im->uid_nuovi((int)$S[$k]['uid'], $S[$k]['uid'] ? null : ($c['dal'] ?: gmdate('Y-m-d', time() - 7 * 86400))) as $uid) {
                if ($tot >= PEC_MAX_GIRO) break 2;
                $raw = $im->scarica($uid); $tot++;
                if ($raw !== null) { try { db()->beginTransaction(); $id = pec_importa($c, $cart, $uv, $uid, $raw, $verso); db()->commit(); if ($id) { $n++; $nuove[] = $id; } }
                    catch (Throwable $e) { if (db_in_transazione()) db()->rollBack(); $err = "un messaggio (UID $uid) non letto: " . $e->getMessage(); break 2; } }
                $S[$k]['uid'] = $uid;
            }
        }
        $im->chiudi();
    } catch (Throwable $e) { $err = $e->getMessage(); }
    // uscita accettata ma senza ricevute di consegna dopo 24 ore (destinatario non PEC): si conserva con le ricevute che ci sono
    db()->exec("UPDATE pec_messaggi SET cons_stato = 'da_conservare' WHERE azienda_id = $az AND verso = 'U' AND tipo = 'pec' AND stato = 'smistata' AND cons_stato = '' AND consegna IN ('accettata', 'parziale') AND data < UTC_TIMESTAMP() - INTERVAL 1 DAY");
    db()->prepare('UPDATE pec_caselle SET stato = ?, ultimo = UTC_TIMESTAMP(), esito = ? WHERE id = ?')->execute([json_encode($S), mb_substr($err !== '' ? $err : "ok, $n nuovi messaggi", 0, 500), $c['id']]);
    flock($fh, LOCK_UN); fclose($fh);
    if ($n) { registra('pec_lette', "$n messaggi (azienda $az)"); $ds = (int)db()->query("SELECT COUNT(*) FROM pec_messaggi WHERE id IN (" . implode(',', $nuove) . ") AND stato = 'da_smistare'")->fetchColumn();
        if ($ds) pec_notifica(pec_smistatori($az), $az, '#pec', "PEC da smistare: $ds " . ($ds === 1 ? 'nuova' : 'nuove') . ' nella casella ' . $c['indirizzo'] . '.'); }
    return ['nuove' => $n, 'errore' => $err];
}
/** Messaggio completo dalla casella (con una copia temporanea di 15 minuti, per aprire più allegati di seguito). */
function pec_raw(array $m): string
{
    $dir = cartella_allegati() . '/pec_tmp'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
    foreach (glob("$dir/*.eml") ?: [] as $f) if (filemtime($f) < time() - 900) @unlink($f);
    $f = "$dir/" . (int)$m['id'] . '.eml'; if (is_file($f)) return (string)file_get_contents($f);
    if ($m['cartella'] === '') errore('Il messaggio non è (ancora) nella casella PEC: riprova tra qualche minuto.');
    $c = pec_casella((int)$m['azienda_id']); $im = pec_imap($c); [$uv] = $im->seleziona($m['cartella']); $uid = (int)$m['uid'];
    if ($uv !== (int)$m['uidvalidity']) { $uid = $im->uid_da_message_id($m['message_id']) ?? 0;
        if ($uid) db()->prepare('UPDATE pec_messaggi SET uidvalidity = ?, uid = ? WHERE id = ?')->execute([$uv, $uid, $m['id']]); }
    $raw = $uid ? $im->scarica($uid) : null; $im->chiudi();
    if ($raw === null) errore('Il messaggio non è più nella casella PEC (spostato o cancellato): si recupererà dalla conservazione.');
    if ($m['impronta'] !== '' && hash('sha256', $raw) !== $m['impronta']) registra('pec_impronta', 'PEC ' . $m['id'] . ': il messaggio nella casella è diverso da quello registrato');
    @file_put_contents($f, $raw); @chmod($f, 0600);
    return $raw;
}

/* ---------------- invio ---------------- */
function pec_mime(string $da, array $a, array $cc, string $oggetto, string $testo, array $allegati, string $mid, string $inReplyTo): string
{
    $enc = fn($t) => preg_match('/[^\x20-\x7e]/', $t) ? '=?UTF-8?B?' . base64_encode($t) . '?=' : $t;
    $h = "From: <$da>\r\nTo: " . implode(', ', array_map(fn($x) => "<$x>", $a)) . "\r\n" . ($cc ? 'Cc: ' . implode(', ', array_map(fn($x) => "<$x>", $cc)) . "\r\n" : '')
        . 'Subject: ' . $enc($oggetto) . "\r\nDate: " . date('r') . "\r\nMessage-ID: <$mid>\r\n" . ($inReplyTo !== '' ? "In-Reply-To: <$inReplyTo>\r\nReferences: <$inReplyTo>\r\n" : '') . "MIME-Version: 1.0\r\n";
    $t = rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r", "\n"], "\r\n", $testo)), 76, "\r\n"));
    if (!$allegati) return $h . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n$t\r\n";
    $b = 'pec_' . bin2hex(random_bytes(12));
    $c = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n$t\r\n";
    foreach ($allegati as $x) { $nome = str_replace(['"', "\r", "\n"], '', $x['nome']);
        $c .= "--$b\r\nContent-Type: {$x['mime']}; name=\"" . $enc($nome) . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nome) . "\r\n\r\n"
            . rtrim(chunk_split(base64_encode($x['contenuto']), 76, "\r\n")) . "\r\n"; }
    return $h . "Content-Type: multipart/mixed; boundary=\"$b\"\r\n\r\n$c--$b--\r\n";
}
function pec_smtp(array $c, array $dest, string $raw): void
{
    if (uscita_trattieni_mime('pec', $dest, $raw)) return;   // v308: in prova la PEC resta nella posta di prova
    $host = $c['smtp_host']; $porta = (int)$c['smtp_porta']; $sic = $c['smtp_sicurezza'];
    $loc = in_array($host, ['127.0.0.1', 'localhost'], true);
    $ctx = stream_context_create(['ssl' => ['verify_peer' => !$loc, 'verify_peer_name' => !$loc, 'allow_self_signed' => $loc]]);
    $fp = @stream_socket_client(($sic === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$porta", $en, $es, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("Collegamento al server di invio PEC $host:$porta non riuscito ($es).");
    stream_set_timeout($fp, 60);
    $leggi = function () use ($fp) { $r = ''; while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function (string $x, array $ok) use ($fp, $leggi) { if ($x !== '') fwrite($fp, $x . "\r\n"); $r = $leggi(); if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('Invio PEC rifiutato dal gestore: ' . trim($r)); return $r; };
    $cmd('', [220]); $cmd('EHLO igsa', [250]);
    if ($sic === 'tls') { $cmd('STARTTLS', [220]); if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Invio PEC: STARTTLS non riuscito.'); $cmd('EHLO igsa', [250]); }
    $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($c['utente'] ?: $c['indirizzo']), [334]); $cmd(base64_encode(posta_decifra((string)$c['password'])), [235]);
    $cmd('MAIL FROM:<' . $c['indirizzo'] . '>', [250]); foreach ($dest as $d) $cmd("RCPT TO:<$d>", [250, 251]);
    $cmd('DATA', [354]); $cmd(preg_replace('/^\./m', '..', rtrim($raw, "\r\n")) . "\r\n.", [250]); $cmd('QUIT', [221]); fclose($fp);
}
/**
 * Invia una PEC dalla casella dell'azienda. $in: a, cc, oggetto, testo, rispostaA (id), richiestaId, collegamenti, ufficioId, destinatari, note; $files: [[nome, mime, contenuto]].
 * Le risposte ereditano collegamenti, ufficio e persone della PEC a cui rispondono (modificabili); le altre li devono avere.
 */
function pec_invia(int $az, array $u, array $in, array $files): int
{
    $c = pec_casella($az); if (!$c['id'] || !(int)$c['attiva'] || $c['smtp_host'] === '') errore('La casella PEC dell\'azienda non è configurata per l\'invio.');
    $em = fn($s) => array_values(array_unique(array_filter(array_map('strtolower', array_map('trim', preg_split('/[,;\s]+/', (string)$s))))));
    $a = $em($in['a'] ?? ''); $cc = $em($in['cc'] ?? '');
    foreach (array_merge($a, $cc) as $x) if (!filter_var($x, FILTER_VALIDATE_EMAIL)) errore("Indirizzo non valido: $x");
    if (!$a) errore('Indica a chi inviare la PEC.');
    $ogg = testo($in['oggetto'] ?? '', 500, true, 'Oggetto'); $txt = testo($in['testo'] ?? '', 60000, true, 'Testo');
    $rid = (int)($in['rispostaA'] ?? 0) ?: null; $orig = null;
    if ($rid) { $orig = db()->query("SELECT * FROM pec_messaggi WHERE id = $rid AND azienda_id = $az")->fetch() ?: errore('PEC a cui rispondere non trovata.'); }
    $tot = array_sum(array_map(fn($f) => strlen($f[2]), $files)); if ($tot > 30 * 1048576) errore('Allegati troppo grandi (al massimo 30 MB in tutto).');
    $mid = bin2hex(random_bytes(16)) . '@' . (substr(strrchr($c['indirizzo'], '@') ?: '@igsa', 1));
    $inr = $orig ? ($orig['verso'] === 'E' ? ($orig['rif_message_id'] ?: $orig['message_id']) : $orig['message_id']) : '';   // in entrata: il Message-ID del messaggio originale (dentro la busta)
    $raw = pec_mime($c['indirizzo'], $a, $cc, $ogg, $txt, array_map(fn($f) => ['nome' => $f[0], 'mime' => $f[1], 'contenuto' => $f[2]], $files), $mid, $inr);
    $attr = pec_attributi_leggi($az, $in, !$orig);
    pec_smtp($c, array_merge($a, $cc), $raw);   // inviata: da qui in poi si registra comunque
    $pdo = db(); $pdo->beginTransaction();
    $anno = (int)gmdate('Y'); $num = pec_numero_nuovo($az, 'U', $anno); $J = fn($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
    $al = array_map(fn($f, $i) => ['i' => $i, 'nome' => mb_substr($f[0], 0, 200), 'mime' => $f[1], 'byte' => strlen($f[2]), 'sha256' => hash('sha256', $f[2])], $files, array_keys($files));
    $pdo->prepare("INSERT INTO pec_messaggi (azienda_id, casella_id, verso, tipo, risposta_a_id, anno, numero, message_id, data, mittente, destinatari, cc, oggetto, testo, allegati, dimensione, impronta, stato, consegna,
        ufficio_nodo_id, note, smistata_da, smistata_il, creato_da) VALUES (?, ?, 'U', 'pec', ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, 'smistata', 'inviata', ?, ?, ?, UTC_TIMESTAMP(), ?)")
        ->execute([$az, $c['id'], $rid, $anno, $num, $mid, $c['indirizzo'], $J($a), $J($cc), $ogg, $txt, $J($al), strlen($raw), hash('sha256', $raw), $attr['ufficio'], $attr['note'], $u['username'], $u['username']]);
    $id = (int)$pdo->lastInsertId();
    pec_attributi_scrivi($id, $attr, $u, false);
    pec_evento($id, $u['username'], 'inviata', 'a ' . implode(', ', array_merge($a, $cc)));
    if ($rq = (int)($in['richiestaId'] ?? 0)) { $pdo->prepare("UPDATE pec_richieste SET stato = 'evasa', risposta_id = ?, evasa_il = UTC_TIMESTAMP() WHERE id = ? AND stato = 'aperta'")->execute([$id, $rq]);
        $r = db()->query("SELECT * FROM pec_richieste WHERE id = $rq")->fetch(); if ($r) pec_notifica([(int)$r['utente_id']], $az, '#pec/' . $id, "Risposta inviata: PEC U $anno/$num «" . mb_substr($ogg, 0, 80) . '»'); }
    if ($orig) pec_evento((int)$orig['id'], $u['username'], 'risposta', "PEC U $anno/$num");
    if (($fi = (int)($in['fluInvio'] ?? 0)) && tabella_esiste('flu_invii')) $pdo->prepare("UPDATE flu_invii SET stato = 'inviato', pec_id = ?, quando = UTC_TIMESTAMP(), chi = ? WHERE id = ?")->execute([$id, $u['username'], $fi]);   // v269: sollecito del flusso dei contratti
    $pdo->commit();
    if ($c['cartella_out'] !== '') { try { $im = pec_imap($c); $im->aggiungi($c['cartella_out'], $raw); $im->chiudi(); } catch (Throwable $e) { registra('pec_copia_inviata', "PEC $id: " . mb_substr($e->getMessage(), 0, 200)); } }
    registra('pec_inviata', "U $anno/$num");
    return $id;
}

/* ---------------- attributi (collegamenti, ufficio, persone) ---------------- */
/** Controlla gli attributi in arrivo dal programma: collegamenti [{tipo, id}], ufficio, destinatari [{utenteId, monitora, riscontroEntro}], note. */
function pec_attributi_leggi(int $az, array $in, bool $obbligatori): array
{
    $L = [];
    foreach ((array)($in['collegamenti'] ?? []) as $x) { $t = (string)($x['tipo'] ?? ''); $r = (int)($x['id'] ?? 0); if (!isset(PEC_COLL[$t]) || !$r) continue;
        $tab = PEC_COLL[$t][1]; if (!db()->query("SELECT 1 FROM $tab WHERE id = $r AND azienda_id = $az")->fetchColumn()) errore('Collegamento non valido (' . PEC_COLL[$t][0] . ').'); $L["$t|$r"] = [$t, $r]; }
    $uff = (int)($in['ufficioId'] ?? 0) ?: null;
    if ($uff && !db()->query("SELECT 1 FROM org_nodi n JOIN org_schemi s ON s.id = n.schema_id WHERE n.id = $uff AND s.azienda_id = $az")->fetchColumn()) errore('Ufficio non valido.');
    $D = [];
    foreach ((array)($in['destinatari'] ?? []) as $x) { $ui = (int)($x['utenteId'] ?? 0); if (!$ui) continue;
        if (!db()->query("SELECT 1 FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id JOIN divisioni d ON d.id = a.divisione_id WHERE u.id = $ui AND u.attivo = 1 AND d.azienda_id = $az LIMIT 1")->fetchColumn()) errore('Persona non valida tra i destinatari.');
        $D[$ui] = ['monitora' => empty($x['monitora']) ? 0 : 1, 'entro' => data_iso($x['riscontroEntro'] ?? '', 'riscontro entro')]; }
    if ($obbligatori && !$uff) errore('Indica l\'ufficio competente.');
    if ($obbligatori && !$L) errore('Indica almeno un collegamento (accordo quadro, ODL, cantiere, fornitore, committente…): serve per ritrovare la PEC.');
    return ['coll' => array_values($L), 'ufficio' => $uff, 'dest' => $D, 'note' => testo($in['note'] ?? '', 4000, false, 'Note')];
}
/** Scrive collegamenti e persone (le persone già presenti conservano lettura e riscontro); notifica le persone nuove se $notifica. */
function pec_attributi_scrivi(int $id, array $A, array $u, bool $notifica): void
{
    db()->exec("DELETE FROM pec_collegamenti WHERE pec_id = $id");
    $ins = db()->prepare('INSERT INTO pec_collegamenti (pec_id, tipo, ref_id) VALUES (?, ?, ?)'); foreach ($A['coll'] as [$t, $r]) $ins->execute([$id, $t, $r]);
    $prima = array_map('intval', db()->query("SELECT utente_id FROM pec_destinatari WHERE pec_id = $id")->fetchAll(PDO::FETCH_COLUMN));
    if ($A['dest']) db()->exec("DELETE FROM pec_destinatari WHERE pec_id = $id AND utente_id NOT IN (" . implode(',', array_keys($A['dest'])) . ')'); else db()->exec("DELETE FROM pec_destinatari WHERE pec_id = $id");
    $up = db()->prepare('INSERT INTO pec_destinatari (pec_id, utente_id, monitora, riscontro_entro) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE monitora = VALUES(monitora), riscontro_entro = VALUES(riscontro_entro)');
    foreach ($A['dest'] as $ui => $x) $up->execute([$id, $ui, $x['monitora'], $x['entro']]);
    db()->prepare('UPDATE pec_messaggi SET ufficio_nodo_id = ?, note = ? WHERE id = ?')->execute([$A['ufficio'], $A['note'], $id]);
    if ($notifica && ($nuovi = array_values(array_diff(array_keys($A['dest']), $prima)))) {
        $m = db()->query("SELECT azienda_id, verso, anno, numero, oggetto, mittente FROM pec_messaggi WHERE id = $id")->fetch();
        foreach ($nuovi as $ui) { $x = $A['dest'][$ui];
            pec_notifica([$ui], (int)$m['azienda_id'], "#pec/$id", 'PEC ' . pec_num_txt($m) . ' da ' . $m['mittente'] . ': «' . mb_substr($m['oggetto'], 0, 90) . '»' . ($x['entro'] ? ' · riscontro entro il ' . date('d/m/Y', strtotime($x['entro'])) : ''), $u['id'] ?? 0); }
    }
}
function pec_num_txt(array $m): string { return $m['numero'] ? $m['verso'] . ' ' . $m['anno'] . '/' . str_pad((string)$m['numero'], 5, '0', STR_PAD_LEFT) : ($m['verso'] === 'E' ? 'in entrata' : 'in uscita'); }
/** Smistamento della PEC (entrata o uscita da Outlook): numero di registro, attributi, persone notificate; «da conservare». */
function pec_smista(int $az, array $u, int $id, array $in): void
{
    $m = db()->query("SELECT * FROM pec_messaggi WHERE id = $id AND azienda_id = $az")->fetch() ?: errore('PEC non trovata.', 404);
    if (isset(PEC_RICEVUTE[$m['tipo']])) errore('Le ricevute non si smistano: seguono la loro PEC.');
    $A = pec_attributi_leggi($az, $in, empty($in['soloAttributi']));
    $pdo = db(); $pdo->beginTransaction();
    if ($m['stato'] !== 'smistata' && empty($in['soloAttributi'])) {
        $anno = $m['anno'] ?: (int)substr($m['data'], 0, 4); $num = $m['numero'] ?: pec_numero_nuovo($az, $m['verso'], (int)$anno);
        $cons = $m['verso'] === 'E' || in_array($m['consegna'], ['consegnata', 'mancata', 'non_accettata'], true) ? 'da_conservare' : '';
        $pdo->prepare("UPDATE pec_messaggi SET stato = 'smistata', anno = ?, numero = ?, smistata_da = ?, smistata_il = UTC_TIMESTAMP(), cons_stato = IF(cons_stato = '', ?, cons_stato) WHERE id = ?")->execute([$anno, $num, $u['username'], $cons, $id]);
        pec_evento($id, $u['username'], 'smistata');
    } else pec_evento($id, $u['username'], 'attributi');
    pec_attributi_scrivi($id, $A, $u, $m['stato'] === 'smistata' || empty($in['soloAttributi']));
    $pdo->commit();
}
/** Proposte per lo smistamento, senza intelligenza artificiale: mittente nelle anagrafiche, codici nell'oggetto, PEC precedenti dello stesso mittente o a cui risponde. */
function pec_proposte(array $m): array
{
    $az = (int)$m['azienda_id']; $C = []; $uff = null; $D = [];
    $ind = $m['verso'] === 'E' ? [$m['mittente']] : array_merge(json_decode($m['destinatari'] ?: '[]', true) ?: [], json_decode($m['cc'] ?: '[]', true) ?: []);
    foreach (array_filter($ind) as $e) {
        foreach (['fornitore' => 'fornitori', 'cliente' => 'clienti'] as $t => $tab) { $st = db()->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND (LOWER(pec) = ? OR LOWER(email) = ?) LIMIT 3"); $st->execute([$az, $e, $e]); foreach ($st as $x) $C["$t|{$x['id']}"] = [$t, (int)$x['id']]; }
    }
    if (preg_match_all('/\b[A-Z0-9][A-Z0-9\/._-]{5,}\b/i', $m['oggetto'], $mm)) foreach (array_unique($mm[0]) as $cod) foreach (['odl' => 'str_odl', 'att' => 'str_attuativi', 'aq' => 'str_accordi_quadro'] as $t => $tab) {
        $st = db()->prepare("SELECT id FROM $tab WHERE azienda_id = ? AND (codice = ? OR codice_committente = ?) LIMIT 2"); $st->execute([$az, $cod, $cod]); foreach ($st as $x) $C["$t|{$x['id']}"] = [$t, (int)$x['id']]; }
    $prec = null;
    if ($m['risposta_a_id']) $prec = (int)$m['risposta_a_id'];
    elseif ($m['verso'] === 'E') { $st = db()->prepare("SELECT id FROM pec_messaggi WHERE azienda_id = ? AND mittente = ? AND stato = 'smistata' AND id <> ? ORDER BY data DESC LIMIT 1"); $st->execute([$az, $m['mittente'], $m['id']]); $prec = (int)$st->fetchColumn() ?: null; }
    if ($prec) {
        $p = db()->query("SELECT ufficio_nodo_id FROM pec_messaggi WHERE id = $prec")->fetch(); $uff = $p ? ((int)$p['ufficio_nodo_id'] ?: null) : null;
        foreach (db()->query("SELECT utente_id, monitora FROM pec_destinatari WHERE pec_id = $prec") as $x) $D[] = ['utenteId' => (int)$x['utente_id'], 'monitora' => (int)$x['monitora'], 'riscontroEntro' => ''];
        if ($m['risposta_a_id']) foreach (db()->query("SELECT tipo, ref_id FROM pec_collegamenti WHERE pec_id = $prec") as $x) $C["{$x['tipo']}|{$x['ref_id']}"] = [$x['tipo'], (int)$x['ref_id']];
    }
    return ['collegamenti' => array_map(fn($x) => ['tipo' => $x[0], 'id' => $x[1], 'nome' => pec_coll_nome($x[0], $x[1])], array_values($C)), 'ufficioId' => $uff ?? 0, 'destinatari' => $D, 'da' => $prec];
}

/* ---------------- ricerche e nomi ---------------- */
function pec_coll_nome(string $t, int $id): string
{
    $q = ['aq' => "SELECT CONCAT('AQ ', codice, ' · ', descrizione) FROM str_accordi_quadro WHERE id = ?", 'att' => "SELECT CONCAT('Att. ', codice, ' · ', descrizione) FROM str_attuativi WHERE id = ?",
        'odl' => "SELECT CONCAT('ODL ', codice, ' · ', descrizione) FROM str_odl WHERE id = ?", 'cantiere' => "SELECT CONCAT(codice, ' · ', descrizione) FROM cantieri WHERE id = ?",
        'documento' => "SELECT CONCAT(t.codice, ' ', h.anno, '/', h.numero, IF(h.oggetto <> '', CONCAT(' · ', LEFT(h.oggetto, 60)), '')) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = ?",
        'contratto' => "SELECT CONCAT(protocollo, ' · ', LEFT(oggetto, 60)) FROM contratti WHERE id = ?", 'cliente' => 'SELECT ragione_sociale FROM clienti WHERE id = ?', 'fornitore' => 'SELECT ragione_sociale FROM fornitori WHERE id = ?',
        'dipendente' => "SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = ?", 'mezzo' => "SELECT CONCAT(codice, IF(targa <> '', CONCAT(' ', targa), ''), ' · ', descrizione) FROM mezzi WHERE id = ?",
        'attrezzatura' => "SELECT CONCAT(codice, ' · ', descrizione) FROM attrezzature WHERE id = ?"][$t] ?? null;
    if (!$q) return ''; $st = db()->prepare($q); $st->execute([$id]); return (string)$st->fetchColumn();
}
function pec_cerca(int $az, string $t, string $q): array
{
    if (!isset(PEC_COLL[$t]) || mb_strlen($q) < 2) return [];
    $l = "%$q%";
    $S = ['aq' => ["SELECT id FROM str_accordi_quadro WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'att' => ["SELECT id FROM str_attuativi WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'odl' => ["SELECT id FROM str_odl WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'cantiere' => ["SELECT id FROM cantieri WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY attivo DESC, codice DESC LIMIT 15", 3],
        'documento' => ["SELECT h.id FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = ? AND (CONCAT(t.codice, ' ', h.anno, '/', h.numero) LIKE ? OR h.oggetto LIKE ? OR h.riferimento LIKE ?) ORDER BY h.id DESC LIMIT 15", 3],
        'contratto' => ["SELECT id FROM contratti WHERE azienda_id = ? AND (protocollo LIKE ? OR oggetto LIKE ?) ORDER BY id DESC LIMIT 15", 2],
        'cliente' => ["SELECT id FROM clienti WHERE azienda_id = ? AND (ragione_sociale LIKE ? OR partita_iva LIKE ? OR pec LIKE ?) ORDER BY attivo DESC, ragione_sociale LIMIT 15", 3],
        'fornitore' => ["SELECT id FROM fornitori WHERE azienda_id = ? AND (ragione_sociale LIKE ? OR partita_iva LIKE ? OR pec LIKE ?) ORDER BY attivo DESC, ragione_sociale LIMIT 15", 3],
        'dipendente' => ["SELECT id FROM dipendenti WHERE azienda_id = ? AND CONCAT(cognome, ' ', nome) LIKE ? ORDER BY stato = 'cessato', cognome, nome LIMIT 15", 1],
        'mezzo' => ["SELECT id FROM mezzi WHERE azienda_id = ? AND (codice LIKE ? OR targa LIKE ? OR descrizione LIKE ?) ORDER BY attivo DESC, codice LIMIT 15", 3],
        'attrezzatura' => ["SELECT id FROM attrezzature WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR matricola LIKE ?) ORDER BY attivo DESC, codice LIMIT 15", 3]][$t];
    $st = db()->prepare($S[0]); $st->execute(array_merge([$az], array_fill(0, $S[1], $l)));
    return array_map(fn($i) => ['tipo' => $t, 'id' => (int)$i, 'nome' => pec_coll_nome($t, (int)$i)], $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Uffici: caselle dell'organigramma aziendale dell'azienda (con il percorso). */
function pec_uffici(int $az): array
{
    $N = db()->query("SELECT n.id, n.padre_id, n.nome FROM org_nodi n JOIN org_schemi s ON s.id = n.schema_id WHERE s.azienda_id = $az AND s.tipo = 'aziendale' ORDER BY n.ordine, n.id")->fetchAll(PDO::FETCH_UNIQUE);
    $o = []; foreach ($N as $id => $n) { $p = []; $x = $n; $g = 0; while ($x && $g++ < 10) { array_unshift($p, $x['nome']); $x = $x['padre_id'] ? ($N[$x['padre_id']] ?? null) : null; }
        $o[] = ['id' => (int)$id, 'nome' => implode(' › ', $p)]; }
    usort($o, fn($a, $b) => strcmp($a['nome'], $b['nome'])); return $o;
}
/** Utenti attivi con accesso a una divisione dell'azienda. */
function pec_utenti(int $az): array
{
    return array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['nome'] ?: $x['username']], db()->query("SELECT DISTINCT u.id, u.nome, u.username FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id
        JOIN divisioni d ON d.id = a.divisione_id WHERE u.attivo = 1 AND d.azienda_id = $az ORDER BY u.nome, u.username")->fetchAll());
}
/** Smistatori: utenti con «pec» in modifica in una divisione dell'azienda. */
function pec_smistatori(int $az): array
{
    $o = [];
    foreach (db()->query("SELECT id FROM divisioni WHERE azienda_id = $az AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $div) {
        $R = array_keys(array_filter(permessi_div((int)$div), fn($f) => ($f['pec'] ?? 'N') === 'M')); if (!$R) continue;
        $st = db()->prepare('SELECT u.id FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id WHERE u.attivo = 1 AND a.divisione_id = ? AND a.ruolo IN (' . implode(',', array_fill(0, count($R), '?')) . ')');
        $st->execute(array_merge([(int)$div], $R)); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $i) $o[(int)$i] = 1;
    }
    return array_keys($o);
}
function pec_notifica(array $dest, int $az, string $link, string $testo, int $escludi = 0): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $dest), fn($i) => $i && $i !== $escludi))); if (!$ids) return;
    $div = (int)db()->query("SELECT id FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY id LIMIT 1")->fetchColumn();
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach ($ids as $i) $ins->execute([$i, $az, $div ?: null, $link, mb_substr($testo, 0, 500)]);
}

/* ---------------- visibilità e dati per le pagine ---------------- */
/** Ruolo dell'utente sulla PEC: smistatore (vede e fa tutto), lettore (vede tutto), destinatario (solo le sue, smistate), nessuno. */
function pec_ruolo(array $u, ?array $m = null): string
{
    if (puo($u, 'pec', 'M')) return 'smistatore';
    if (puo($u, 'pec', 'L')) return 'lettore';
    if ($m && $m['stato'] === 'smistata') { $pid = (int)($m['padre_id'] ?: $m['id']);
        if (db()->query("SELECT 1 FROM pec_destinatari WHERE pec_id = $pid AND utente_id = " . (int)$u['id'])->fetchColumn()) return 'destinatario';
        if (db()->query("SELECT 1 FROM pec_richieste WHERE risposta_id = $pid AND utente_id = " . (int)$u['id'])->fetchColumn()) return 'destinatario'; }
    return '';
}
function pec_riga_json(array $m): array
{
    return ['id' => (int)$m['id'], 'verso' => $m['verso'], 'tipo' => $m['tipo'], 'numero' => pec_num_txt($m), 'data' => $m['data'], 'mittente' => $m['mittente'], 'mittenteNome' => $m['mittente_nome'],
        'destinatari' => json_decode($m['destinatari'] ?: '[]', true) ?: [], 'oggetto' => $m['oggetto'], 'stato' => $m['stato'], 'consegna' => $m['consegna'], 'consStato' => $m['cons_stato'],
        'nAllegati' => count(json_decode($m['allegati'] ?: '[]', true) ?: []), 'letta' => array_key_exists('letta_il', $m) ? ($m['letta_il'] ? 1 : 0) : null, 'ufficio' => $m['uff'] ?? '',
        'anteprima' => mb_substr(preg_replace('/\s+/', ' ', (string)$m['testo']), 0, 140), 'richieste' => (int)($m['nric'] ?? 0)];
}
function pec_doc_json(array $m, array $u, string $ruolo): array
{
    $id = (int)$m['id'];
    $j = pec_riga_json($m) + ['cc' => json_decode($m['cc'] ?: '[]', true) ?: [], 'testo' => (string)$m['testo'], 'allegati' => json_decode($m['allegati'] ?: '[]', true) ?: [],
        'ufficioId' => (int)($m['ufficio_nodo_id'] ?? 0), 'note' => (string)($m['note'] ?? ''), 'smistataDa' => $m['smistata_da'], 'smistataIl' => $m['smistata_il'] ?? '', 'rispostaA' => null,
        'consId' => $m['cons_id'], 'consIl' => $m['cons_il'] ?? '', 'consEsito' => $m['cons_esito'], 'nellaCasella' => $m['cartella'] !== '' ? 1 : 0, 'ruolo' => $ruolo];
    $j['ricevute'] = array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'nome' => PEC_RICEVUTE[$r['tipo']] ?? $r['tipo'], 'data' => $r['data'], 'per' => implode(', ', json_decode($r['destinatari'] ?: '[]', true) ?: []),
        'nAllegati' => count(json_decode($r['allegati'] ?: '[]', true) ?: [])], db()->query("SELECT * FROM pec_messaggi WHERE padre_id = $id ORDER BY data, id")->fetchAll());
    $j['collegamenti'] = array_map(fn($x) => ['tipo' => $x['tipo'], 'id' => (int)$x['ref_id'], 'nome' => pec_coll_nome($x['tipo'], (int)$x['ref_id'])], db()->query("SELECT * FROM pec_collegamenti WHERE pec_id = $id")->fetchAll());
    $j['destinatariInterni'] = array_map(fn($x) => ['utenteId' => (int)$x['utente_id'], 'nome' => $x['n'] ?: $x['username'], 'monitora' => (int)$x['monitora'], 'riscontroEntro' => $x['riscontro_entro'] ?? '',
        'lettaIl' => $x['letta_il'] ?? '', 'riscontroIl' => $x['riscontro_il'] ?? '', 'riscontroNota' => $x['riscontro_nota']], db()->query("SELECT d.*, u.nome n, u.username FROM pec_destinatari d JOIN utenti u ON u.id = d.utente_id WHERE d.pec_id = $id ORDER BY u.nome")->fetchAll());
    $j['richieste'] = array_map(fn($r) => ['id' => (int)$r['id'], 'utente' => $r['n'] ?: $r['username'], 'utenteId' => (int)$r['utente_id'], 'testo' => (string)$r['testo'], 'stato' => $r['stato'], 'creato' => $r['creato'], 'rispostaId' => (int)($r['risposta_id'] ?? 0)],
        db()->query("SELECT r.*, u.nome n, u.username FROM pec_richieste r JOIN utenti u ON u.id = r.utente_id WHERE r.pec_id = $id ORDER BY r.id")->fetchAll());
    $vede = fn($r) => $ruolo !== 'destinatario' || pec_ruolo($u, $r) !== '';   // il destinatario vede i collegamenti solo alle PEC che può aprire
    if ($m['risposta_a_id']) { $r = db()->query('SELECT * FROM pec_messaggi WHERE id = ' . (int)$m['risposta_a_id'])->fetch(); if ($r && $vede($r)) $j['rispostaA'] = ['id' => (int)$r['id'], 'numero' => pec_num_txt($r), 'oggetto' => $r['oggetto']]; }
    $j['risposte'] = array_values(array_map(fn($r) => ['id' => (int)$r['id'], 'numero' => pec_num_txt($r), 'oggetto' => $r['oggetto'], 'data' => $r['data'], 'verso' => $r['verso']], array_filter(db()->query("SELECT * FROM pec_messaggi WHERE risposta_a_id = $id ORDER BY data")->fetchAll(), $vede)));
    $j['eventi'] = $ruolo === 'destinatario' ? [] : array_map(fn($e) => ['quando' => $e['quando'], 'utente' => $e['utente'], 'azione' => $e['azione'], 'nota' => $e['nota']], db()->query("SELECT * FROM pec_eventi WHERE pec_id = $id ORDER BY id")->fetchAll());
    $mio = array_values(array_filter($j['destinatariInterni'], fn($x) => $x['utenteId'] === (int)$u['id']));
    $j['mio'] = $mio[0] ?? null;
    if ($ruolo === 'destinatario') { $j['destinatariInterni'] = array_values(array_filter($j['destinatariInterni'], fn($x) => $x['utenteId'] === (int)$u['id'])); $j['note'] = ''; }
    if ($ruolo === 'smistatore' && $m['stato'] === 'da_smistare') $j['proposte'] = pec_proposte($m);
    return $j;
}
/** Il destinatario apre la PEC: lettura registrata (la prima volta). */
function pec_segna_letta(int $id, array $u): void
{
    $st = db()->prepare('UPDATE pec_destinatari SET letta_il = UTC_TIMESTAMP() WHERE pec_id = ? AND utente_id = ? AND letta_il IS NULL'); $st->execute([$id, (int)$u['id']]);
    if ($st->rowCount()) pec_evento($id, $u['username'], 'letta');
}
/** Elenco per cartella: da_smistare, entrata, uscita, mie, riscontri, richieste, scartate, tutte; q = testo; coll = tipo|id. */
function pec_elenco(int $az, array $u, string $ruolo, string $cart, string $q, string $coll, int $pag): array
{
    $W = ["m.azienda_id = $az", "m.tipo NOT IN ('" . implode("','", array_keys(PEC_RICEVUTE)) . "')"]; $P = []; $uid = (int)$u['id']; $join = '';
    $mie = $ruolo === 'destinatario' || $ruolo === '' || $cart === 'mie' || $cart === 'riscontri';
    if ($mie) { $join = "JOIN pec_destinatari d ON d.pec_id = m.id AND d.utente_id = $uid"; $W[] = "m.stato = 'smistata'"; if ($cart === 'riscontri') $W[] = 'd.riscontro_entro IS NOT NULL AND d.riscontro_il IS NULL'; }
    else switch ($cart) {
        case 'da_smistare': $W[] = "m.stato = 'da_smistare'"; break;
        case 'entrata': $W[] = "m.verso = 'E' AND m.stato = 'smistata'"; break;
        case 'uscita': $W[] = "m.verso = 'U' AND m.stato = 'smistata'"; break;
        case 'scartate': $W[] = "m.stato = 'scartata'"; break;
        case 'richieste': $W[] = "EXISTS (SELECT 1 FROM pec_richieste r WHERE r.pec_id = m.id AND r.stato = 'aperta')"; break;
        case 'attesa': $W[] = "EXISTS (SELECT 1 FROM pec_destinatari x WHERE x.pec_id = m.id AND ((x.monitora = 1 AND x.letta_il IS NULL) OR (x.riscontro_entro IS NOT NULL AND x.riscontro_il IS NULL)))"; break;
        case 'conservazione': $W[] = "m.cons_stato IN ('da_conservare', 'inviata', 'errore')"; break;
        default: $W[] = "m.stato <> 'scartata'";
    }
    if ($q !== '') { if (mb_strlen($q) >= 3) { $W[] = '(MATCH (m.oggetto, m.testo, m.mittente, m.destinatari) AGAINST (? IN BOOLEAN MODE) OR m.oggetto LIKE ? OR m.mittente LIKE ? OR CONCAT(m.verso, \' \', m.anno, \'/\', LPAD(m.numero, 5, \'0\')) LIKE ?)';
            array_push($P, implode(' ', array_map(fn($w) => '+' . preg_replace('/[^\p{L}\p{N}@._-]/u', '', $w) . '*', array_filter(preg_split('/\s+/', $q), fn($w) => mb_strlen($w) >= 3))) ?: $q, "%$q%", "%$q%", "%$q%"); }
        else { $W[] = '(m.oggetto LIKE ? OR m.mittente LIKE ?)'; array_push($P, "%$q%", "%$q%"); } }
    if (preg_match('/^([a-z]+)\|(\d+)$/', $coll, $x) && isset(PEC_COLL[$x[1]])) { $W[] = 'EXISTS (SELECT 1 FROM pec_collegamenti c WHERE c.pec_id = m.id AND c.tipo = ? AND c.ref_id = ?)'; array_push($P, $x[1], (int)$x[2]); }
    $sel = $mie ? ', d.letta_il' : '';
    $st = db()->prepare("SELECT m.id, m.verso, m.tipo, m.anno, m.numero, m.data, m.mittente, m.mittente_nome, m.destinatari, m.oggetto, m.stato, m.consegna, m.cons_stato, m.allegati, LEFT(m.testo, 400) testo $sel,
        (SELECT n.nome FROM org_nodi n WHERE n.id = m.ufficio_nodo_id) uff, (SELECT COUNT(*) FROM pec_richieste r WHERE r.pec_id = m.id AND r.stato = 'aperta') nric
        FROM pec_messaggi m $join WHERE " . implode(' AND ', $W) . ' ORDER BY m.data DESC, m.id DESC LIMIT 101 OFFSET ' . max(0, $pag) * 100);
    $st->execute($P); $R = $st->fetchAll();
    return ['righe' => array_map('pec_riga_json', array_slice($R, 0, 100)), 'altre' => count($R) > 100 ? 1 : 0];
}
/** Conteggi delle cartelle (per il menu di sinistra). */
function pec_conteggi(int $az, array $u, string $ruolo): array
{
    $uid = (int)$u['id'];
    $o = ['mie' => (int)db()->query("SELECT COUNT(*) FROM pec_destinatari d JOIN pec_messaggi m ON m.id = d.pec_id WHERE d.utente_id = $uid AND m.azienda_id = $az AND m.stato = 'smistata' AND d.letta_il IS NULL")->fetchColumn(),
        'riscontri' => (int)db()->query("SELECT COUNT(*) FROM pec_destinatari d JOIN pec_messaggi m ON m.id = d.pec_id WHERE d.utente_id = $uid AND m.azienda_id = $az AND m.stato = 'smistata' AND d.riscontro_entro IS NOT NULL AND d.riscontro_il IS NULL")->fetchColumn()];
    if ($ruolo === 'smistatore' || $ruolo === 'lettore') {
        $o['da_smistare'] = (int)db()->query("SELECT COUNT(*) FROM pec_messaggi WHERE azienda_id = $az AND stato = 'da_smistare'")->fetchColumn();
        $o['richieste'] = (int)db()->query("SELECT COUNT(DISTINCT r.pec_id) FROM pec_richieste r JOIN pec_messaggi m ON m.id = r.pec_id WHERE m.azienda_id = $az AND r.stato = 'aperta'")->fetchColumn();
        $o['attesa'] = (int)db()->query("SELECT COUNT(DISTINCT x.pec_id) FROM pec_destinatari x JOIN pec_messaggi m ON m.id = x.pec_id WHERE m.azienda_id = $az AND ((x.monitora = 1 AND x.letta_il IS NULL) OR (x.riscontro_entro IS NOT NULL AND x.riscontro_il IS NULL))")->fetchColumn();
        $o['conservazione'] = (int)db()->query("SELECT COUNT(*) FROM pec_messaggi WHERE azienda_id = $az AND cons_stato IN ('da_conservare', 'errore')")->fetchColumn();
    }
    return $o;
}
