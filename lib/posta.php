<?php
/**
 * Richieste extra da email: una casella dedicata (es. ticket@igsafm.it) riceve le mail inoltrate da Outlook;
 * il programma le scarica (POP3 su SSL, senza estensioni PHP particolari), riconosce cliente, cantiere, oggetto e
 * descrizione con regole (e, se configurata, con l'intelligenza artificiale) e crea una richiesta extra "da controllare"
 * con la mail allegata (.eml) e i suoi allegati.
 */
if (!defined('PREVISTO')) { http_response_code(403); exit; }

const POSTA_DOMINI_GENERICI = ['gmail.com', 'libero.it', 'hotmail.com', 'hotmail.it', 'outlook.com', 'outlook.it', 'live.com', 'live.it', 'yahoo.com', 'yahoo.it', 'icloud.com', 'virgilio.it',
    'tiscali.it', 'alice.it', 'tim.it', 'fastwebnet.it', 'pec.it', 'legalmail.it', 'arubapec.it', 'postecert.it', 'pec.aruba.it', 'gigapec.it', 'sicurezzapostale.it', 'me.com', 'msn.com'];
const POSTA_MAX_PER_GIRO = 15;

/* ---------- impostazioni (per azienda), password e chiave cifrate ---------- */
function posta_chiave_cifra(): string { $c = config(); return hash('sha256', 'igsa-posta|' . ($c['db_pass'] ?? '') . '|' . ($c['db_name'] ?? ''), true); }
function posta_cifra(string $v): string
{
    if ($v === '') return '';
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt($v, 'aes-256-gcm', posta_chiave_cifra(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $c);
}
function posta_decifra(string $v): string
{
    if ($v === '') return '';
    $b = base64_decode($v, true); if ($b === false || strlen($b) < 29) return '';
    $r = openssl_decrypt(substr($b, 28), 'aes-256-gcm', posta_chiave_cifra(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    return $r === false ? '' : $r;
}
/** Casella unica delle richieste da email (fuori dalle aziende): l'azienda si sceglie mail per mail. */
function posta_config(): array
{
    $j = json_decode(impostazione('posta_in', '{}'), true) ?: [];
    return $j + ['indirizzo' => '', 'server' => 'pop.hostinger.com', 'porta' => 995, 'password' => '', 'attiva' => 0, 'ai_chiave' => '', 'ai_modello' => 'claude-haiku-4-5', 'ai_attiva' => 0,
        'ultimo' => '', 'esito' => '', 'importate' => 0];
}
function posta_config_salva(array $c): void
{
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(['posta_in', json_encode($c, JSON_UNESCAPED_UNICODE)]);
}

/* ---------- POP3 su SSL ---------- */
final class Pop3
{
    private $s;
    public function __construct(string $host, int $porta, string $utente, string $password)
    {
        $loc = in_array($host, ['127.0.0.1', 'localhost'], true);   // solo per le prove in locale
        $ctx = stream_context_create(['ssl' => ['verify_peer' => !$loc, 'verify_peer_name' => !$loc, 'allow_self_signed' => $loc, 'SNI_enabled' => true]]);
        $this->s = @stream_socket_client("ssl://$host:$porta", $en, $es, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->s) throw new RuntimeException("Collegamento al server di posta $host:$porta non riuscito ($es).");
        stream_set_timeout($this->s, 30);
        $this->ok($this->riga(), 'benvenuto');
        $this->cmd('USER ' . $utente); $r = $this->cmd('PASS ' . $password);
        if (!str_starts_with($r, '+OK')) throw new RuntimeException('Utente o password della casella non accettati dal server di posta.');
    }
    private function riga(): string { $l = fgets($this->s, 8192); if ($l === false) throw new RuntimeException('Il server di posta non risponde.'); return rtrim($l, "\r\n"); }
    private function ok(string $r, string $cosa): string { if (!str_starts_with($r, '+OK')) throw new RuntimeException("Errore del server di posta ($cosa): $r"); return $r; }
    public function cmd(string $c): string { fwrite($this->s, $c . "\r\n"); return $this->riga(); }
    private function multi(): string { $o = []; while (($l = fgets($this->s, 65536)) !== false) { $l = rtrim($l, "\r\n"); if ($l === '.') break; $o[] = str_starts_with($l, '..') ? substr($l, 1) : $l; } return implode("\r\n", $o); }
    /** [numero => uidl] */
    public function elenco(): array { $this->ok($this->cmd('UIDL'), 'UIDL'); $L = []; foreach (explode("\r\n", $this->multi()) as $r) if (preg_match('/^(\d+)\s+(\S+)/', $r, $m)) $L[(int)$m[1]] = $m[2]; return $L; }
    public function scarica(int $n): string { $this->ok($this->cmd("RETR $n"), 'RETR'); return $this->multi() . "\r\n"; }
    public function elimina(int $n): void { $this->ok($this->cmd("DELE $n"), 'DELE'); }
    public function chiudi(): void { if ($this->s) { @fwrite($this->s, "QUIT\r\n"); @fgets($this->s); @fclose($this->s); $this->s = null; } }
}

/* ---------- lettura del messaggio (MIME) ---------- */
function mime_intestazioni(string $h): array
{
    $h = preg_replace("/\r?\n[ \t]+/", ' ', $h);
    $out = [];
    foreach (preg_split("/\r?\n/", $h) as $l) if (preg_match('/^([A-Za-z0-9-]+):\s*(.*)$/', $l, $m)) { $k = strtolower($m[1]); $out[$k] = isset($out[$k]) ? $out[$k] : $m[2]; }
    return $out;
}
function mime_decodifica_intestazione(string $v): string
{
    $r = @iconv_mime_decode($v, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
    return $r === false ? $v : $r;
}
function mime_parametro(string $v, string $p): string
{
    if (preg_match('/' . $p . '\*=([^\']*)\'[^\']*\'([^;]+)/i', $v, $m)) return @iconv($m[1] ?: 'UTF-8', 'UTF-8//IGNORE', rawurldecode(trim($m[2]))) ?: rawurldecode(trim($m[2]));
    if (preg_match('/' . $p . '="([^"]*)"/i', $v, $m) || preg_match('/' . $p . '=([^;\s]+)/i', $v, $m)) return mime_decodifica_intestazione($m[1]);
    return '';
}
function mime_utf8(string $t, string $cs): string
{
    $cs = strtoupper(trim($cs ?: 'UTF-8'));
    if ($cs === 'UTF-8' || $cs === 'US-ASCII') return mb_check_encoding($t, 'UTF-8') ? $t : mb_convert_encoding($t, 'UTF-8', 'ISO-8859-1');
    $r = @iconv($cs, 'UTF-8//IGNORE', $t); return $r === false ? mb_convert_encoding($t, 'UTF-8', 'ISO-8859-1') : $r;
}
/** Messaggio → ['h' => intestazioni, 'testo' => testo semplice, 'html' => html, 'allegati' => [[nome, mime, contenuto]], 'inclusi' => [messaggi inoltrati come allegato]] */
function mime_leggi(string $raw, int $prof = 0): array
{
    [$hh, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
    $h = mime_intestazioni($hh);
    $r = ['h' => $h, 'testo' => '', 'html' => '', 'allegati' => [], 'inclusi' => []];
    $ct = $h['content-type'] ?? 'text/plain'; $tipo = strtolower(trim(explode(';', $ct)[0]));
    $cte = strtolower(trim($h['content-transfer-encoding'] ?? ''));
    $dec = fn($b) => $cte === 'base64' ? (string)base64_decode(preg_replace('/\s+/', '', $b)) : ($cte === 'quoted-printable' ? quoted_printable_decode($b) : $b);
    if (str_starts_with($tipo, 'multipart/') && ($bd = mime_parametro($ct, 'boundary')) !== '') {
        $parti = preg_split('/\r?\n--' . preg_quote($bd, '/') . '(?:--)?\s*\r?\n/', "\r\n" . $body);
        foreach (array_slice($parti, 1) as $p) {
            if (trim($p) === '' || $prof > 6) continue;
            $x = mime_leggi($p, $prof + 1);
            if ($r['testo'] === '' && $x['testo'] !== '') $r['testo'] = $x['testo'];
            if ($r['html'] === '' && $x['html'] !== '') $r['html'] = $x['html'];
            $r['allegati'] = array_merge($r['allegati'], $x['allegati']); $r['inclusi'] = array_merge($r['inclusi'], $x['inclusi']);
        }
        return $r;
    }
    $disp = $h['content-disposition'] ?? '';
    $nome = mime_parametro($disp, 'filename') ?: mime_parametro($ct, 'name');
    if ($tipo === 'message/rfc822') { $inc = $dec($body); $r['inclusi'][] = mime_leggi($inc, $prof + 1); $r['allegati'][] = [($nome ?: 'messaggio_inoltrato') . (str_ends_with(strtolower($nome), '.eml') ? '' : '.eml'), 'message/rfc822', $inc]; return $r; }
    if ($nome !== '' || stripos($disp, 'attachment') === 0) { $r['allegati'][] = [$nome ?: 'allegato', $tipo, $dec($body)]; return $r; }
    $cs = mime_parametro($ct, 'charset');
    if ($tipo === 'text/plain') $r['testo'] = mime_utf8($dec($body), $cs);
    elseif ($tipo === 'text/html') $r['html'] = mime_utf8($dec($body), $cs);
    return $r;
}
function html_in_testo(string $h): string
{
    $h = preg_replace('#<(style|script|head)[^>]*>.*?</\1>#is', '', $h);
    $h = preg_replace('#<br\s*/?>|</p>|</div>|</tr>|</h\d>|</li>#i', "\n", $h);
    $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
    return trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", $t));
}
function email_in(string $v): array
{
    $v = mime_decodifica_intestazione($v);
    if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>/', $v, $m)) return [trim($m[1]), strtolower(trim($m[2]))];
    if (preg_match('/[\w.+-]+@[\w-]+(\.[\w-]+)+/', $v, $m)) return ['', strtolower($m[0])];
    return ['', ''];
}

/* ---------- riconoscimento dei campi con regole ---------- */
/** Ricava dalla mail ricevuta (anche inoltrata) mittente originale, oggetto, data e testo. */
function posta_analizza(array $M, array $interni): array
{
    $h = $M['h'];
    [$nomeDa, $da] = email_in($h['from'] ?? '');
    $ogg = trim(mime_decodifica_intestazione($h['subject'] ?? ''));
    $data = ($t = strtotime($h['date'] ?? '')) ? gmdate('Y-m-d', $t) : gmdate('Y-m-d');
    $testo = trim($M['testo'] !== '' ? $M['testo'] : html_in_testo($M['html']));
    $inoltro = false; $inoltroDa = $da;
    // inoltrata come allegato (.eml): si usa il messaggio originale
    if ($M['inclusi']) { $o = $M['inclusi'][0]; [$n2, $e2] = email_in($o['h']['from'] ?? ''); if ($e2 !== '') { $nomeDa = $n2; $da = $e2; $inoltro = true;
        $ogg = trim(mime_decodifica_intestazione($o['h']['subject'] ?? '')) ?: $ogg; $data = ($t = strtotime($o['h']['date'] ?? '')) ? gmdate('Y-m-d', $t) : $data;
        $testo = trim($o['testo'] !== '' ? $o['testo'] : html_in_testo($o['html'])) ?: $testo; } }
    // inoltrata nel testo (Outlook: "Da: … Inviato: … A: … Oggetto: …")
    $dominio = fn($e) => strtolower(substr(strrchr($e, '@') ?: '', 1));
    if (!$inoltro && (in_array($dominio($da), $interni, true) || preg_match('/^\s*(I|Fw|Fwd|Inoltro|R|Re)\s*:/i', $ogg))) {
        if (preg_match('/^[ >]*(?:Da|From|De)\s*:\s*(.+)$/mi', $testo, $m, PREG_OFFSET_CAPTURE)) {
            [$n2, $e2] = email_in($m[1][0]);
            if ($e2 === '' && preg_match('/[\w.+-]+@[\w-]+(\.[\w-]+)+/', substr($testo, $m[0][1], 400), $mm)) $e2 = strtolower($mm[0]);
            if ($e2 !== '') {
                $inoltro = true; $nomeDa = $n2 ?: $nomeDa; $da = $e2;
                $blocco = substr($testo, $m[0][1]);
                if (preg_match('/^[ >]*(?:Oggetto|Subject|Objet)\s*:\s*(.+)$/mi', $blocco, $mo)) $ogg = trim($mo[1]);
                if (preg_match('/^[ >]*(?:Inviato|Data|Sent|Date)\s*:\s*(.+)$/mi', $blocco, $md) && ($t = posta_data_it($md[1]))) $data = $t;
                // testo originale: dopo l'intestazione dell'inoltro (prima riga vuota dopo "Oggetto:")
                $p = preg_match('/^[ >]*(?:Oggetto|Subject|Objet)\s*:.*$/mi', $blocco, $mx, PREG_OFFSET_CAPTURE) ? $mx[0][1] + strlen($mx[0][0]) : 0;
                $orig = trim(substr($blocco, $p));
                $nota = trim(preg_replace('/[\s_\-=*]+$/u', '', preg_replace('/-{2,}\s*(messaggio originale|original message)\s*-{2,}/iu', '', substr($testo, 0, $m[0][1]))));
                $testo = $orig . ($nota !== '' && !preg_match('/^-+\s*(messaggio|original)/i', $nota) ? "\n\n— Nota di chi ha inoltrato: " . trim(preg_replace('/-{3,}.*$/s', '', $nota)) : '');
            }
        }
    }
    $ogg = trim(preg_replace('/^\s*((I|Fw|Fwd|Inoltro|R|Re|RIF)\s*:\s*)+/i', '', $ogg));
    $testo = preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $testo));
    $nomeDa = mb_scrub($nomeDa, 'UTF-8');
    return ['da' => $da, 'nome_da' => $nomeDa, 'inoltrata_da' => $inoltro ? $inoltroDa : '', 'oggetto' => mb_substr($ogg !== '' ? $ogg : '(senza oggetto)', 0, 200), 'data' => $data, 'testo' => mb_substr(trim($testo), 0, 9000)];
}
function posta_data_it(string $s): ?string
{
    $mesi = ['gennaio' => 1, 'febbraio' => 2, 'marzo' => 3, 'aprile' => 4, 'maggio' => 5, 'giugno' => 6, 'luglio' => 7, 'agosto' => 8, 'settembre' => 9, 'ottobre' => 10, 'novembre' => 11, 'dicembre' => 12];
    if (preg_match('/(\d{1,2})\s+(' . implode('|', array_keys($mesi)) . ')\s+(\d{4})/i', $s, $m)) return sprintf('%04d-%02d-%02d', $m[3], $mesi[strtolower($m[2])], $m[1]);
    if (preg_match('#(\d{1,2})/(\d{1,2})/(\d{4})#', $s, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    return ($t = strtotime($s)) ? gmdate('Y-m-d', $t) : null;
}
function posta_norm(string $s): string { $s = mb_strtolower(@iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s); return trim(preg_replace('/[^a-z0-9]+/', ' ', $s)); }
/** Cliente e cantiere dalla mail: [clienteId, cantiereId, note di riconoscimento] */
function posta_riconosci(array $A, int $az): array
{
    $note = []; $cli = 0; $cant = 0; $forza = 0;   // $forza: quanto è sicuro il riconoscimento (per suggerire l'azienda)
    $e = $A['da']; $dom = strtolower(substr(strrchr($e, '@') ?: '', 1));
    if ($e !== '') {
        $st = db()->prepare("SELECT id, ragione_sociale FROM clienti WHERE azienda_id = ? AND (LOWER(email) = ? OR LOWER(pec) = ?) ORDER BY attivo DESC LIMIT 2"); $st->execute([$az, $e, $e]); $R = $st->fetchAll();
        if (!$R) { $st = db()->prepare("SELECT DISTINCT k.id, k.ragione_sociale FROM contatti c JOIN clienti k ON k.id = c.ref_id WHERE c.tipo = 'cliente' AND k.azienda_id = ? AND LOWER(c.email) = ? LIMIT 2"); $st->execute([$az, $e]); $R = $st->fetchAll(); }
        if (count($R) === 1) { $cli = (int)$R[0]['id']; $note[] = "cliente da indirizzo del mittente ($e)"; $forza += 6; }
        elseif ($dom !== '' && !in_array($dom, POSTA_DOMINI_GENERICI, true)) {
            $st = db()->prepare("SELECT DISTINCT k.id, k.ragione_sociale FROM clienti k LEFT JOIN contatti c ON c.tipo = 'cliente' AND c.ref_id = k.id WHERE k.azienda_id = ? AND k.attivo = 1
                AND (LOWER(k.email) LIKE ? OR LOWER(k.pec) LIKE ? OR LOWER(c.email) LIKE ?) LIMIT 3");
            $st->execute([$az, "%@$dom", "%@$dom", "%@$dom"]); $R = $st->fetchAll();
            if (count($R) === 1) { $cli = (int)$R[0]['id']; $note[] = "cliente dal dominio del mittente (@$dom)"; $forza += 4; }
            elseif (count($R) > 1) $note[] = "più clienti con il dominio @$dom: scegli quello giusto";
        }
    }
    // cantiere: nomi, destinazioni e codici project citati in oggetto e testo
    $txt = ' ' . posta_norm($A['oggetto'] . ' ' . $A['testo']) . ' ';
    $sql = "SELECT k.id, k.nome, k.cliente_id, k.codice_project, d.nome AS dest FROM v_cantieri_facility k LEFT JOIN destinazioni d ON d.id = k.destinazione_id
        WHERE k.azienda_id = ? AND k.tipologia <> 'generale' AND (k.fine IS NULL OR k.fine >= CURDATE() - INTERVAL 60 DAY)" . ($cli ? ' AND (k.cliente_id = ? OR k.cliente_fatt_id = ?)' : '');
    $st = db()->prepare($sql); $st->execute($cli ? [$az, $cli, $cli] : [$az]); $K = $st->fetchAll();
    $stop = array_flip(['via', 'viale', 'piazza', 'corso', 'strada', 'pulizie', 'pulizia', 'reparti', 'cantiere', 'servizio', 'servizi', 'presso', 'sede', 'della', 'delle', 'degli', 'stabilimento', 'provinciale', 'extra']);
    $punti = [];
    foreach ($K as $k) {
        $p = 0;
        foreach ([$k['nome'], $k['dest']] as $n) { $nn = posta_norm((string)$n); if (strlen($nn) >= 5 && str_contains($txt, " $nn ")) $p += 10; }
        foreach (preg_split('/[\s,]+/', (string)$k['codice_project']) as $cp) if (strlen($cp) >= 3 && str_contains($txt, ' ' . posta_norm($cp) . ' ')) $p += 10;
        foreach (array_unique(explode(' ', posta_norm($k['nome'] . ' ' . $k['dest']))) as $w) if (strlen($w) >= 5 && !isset($stop[$w]) && !ctype_digit($w) && str_contains($txt, " $w ")) $p += 2;
        if ($p) $punti[(int)$k['id']] = $p;
    }
    arsort($punti);
    $top = array_slice($punti, 0, 2, true); $ids = array_keys($top);
    if ($ids && (count($ids) === 1 || $top[$ids[0]] > $top[$ids[1]])) {
        $cant = $ids[0]; $kk = array_values(array_filter($K, fn($x) => (int)$x['id'] === $cant))[0];
        $note[] = 'cantiere citato nel testo (' . $kk['nome'] . ')'; $forza += min(10, $top[$cant]);
        if (!$cli) { $cli = (int)$kk['cliente_id']; $note[] = 'cliente dal cantiere'; }
    } elseif ($cli && count($K) === 1) { $cant = (int)$K[0]['id']; $note[] = 'unico cantiere attivo del cliente'; $forza += 1; }
    elseif ($ids) $note[] = 'più cantieri possibili: scegli quello giusto';
    return [$cli, $cant, $note, $forza];
}

/* ---------- intelligenza artificiale (facoltativa) ---------- */
/** Chiede all'AI cliente, cantiere, oggetto e descrizione scegliendo tra gli elenchi forniti. Restituisce [] se non configurata o in errore. */
function posta_ai(array $A, int $az, array $cfg): array
{
    $chiave = posta_decifra((string)$cfg['ai_chiave']);
    if (empty($cfg['ai_attiva']) || $chiave === '') return [];
    $st = db()->prepare("SELECT id, ragione_sociale FROM clienti WHERE azienda_id = ? AND attivo = 1 ORDER BY ragione_sociale LIMIT 400"); $st->execute([$az]);
    $C = array_map(fn($r) => $r['id'] . ' | ' . $r['ragione_sociale'], $st->fetchAll());
    $st = db()->prepare("SELECT k.id, k.nome, k.cliente_id, IFNULL(d.nome, '') dest FROM v_cantieri_facility k LEFT JOIN destinazioni d ON d.id = k.destinazione_id WHERE k.azienda_id = ? AND k.tipologia <> 'generale' AND (k.fine IS NULL OR k.fine >= CURDATE() - INTERVAL 60 DAY) ORDER BY k.nome LIMIT 800"); $st->execute([$az]);
    $K = array_map(fn($r) => $r['id'] . ' | ' . $r['nome'] . ' | cliente ' . $r['cliente_id'] . ($r['dest'] !== '' ? ' | ' . $r['dest'] : ''), $st->fetchAll());
    $prompt = "Sei l'assistente di un'impresa di pulizie e facility management. Da questa email di un cliente va creata una richiesta di lavoro extra.\n"
        . "Scegli il cliente e il cantiere SOLO tra quelli elencati (usa l'id; 0 se non sei sicuro). Rispondi solo con JSON: {\"cliente_id\": n, \"cantiere_id\": n, \"oggetto\": \"max 120 caratteri\", \"descrizione\": \"cosa chiede il cliente, chiaro e completo, in italiano\", \"motivo\": \"come hai riconosciuto cliente e cantiere\"}.\n\n"
        . "CLIENTI (id | nome):\n" . implode("\n", $C) . "\n\nCANTIERI (id | nome | cliente | destinazione):\n" . implode("\n", $K)
        . "\n\nEMAIL\nMittente: {$A['nome_da']} <{$A['da']}>\nOggetto: {$A['oggetto']}\nData: {$A['data']}\nTesto:\n" . mb_substr($A['testo'], 0, 6000);
    if (!function_exists('curl_init')) return ['errore' => 'estensione curl non disponibile sul server'];
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['x-api-key: ' . $chiave, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['model' => $cfg['ai_modello'] ?: 'claude-haiku-4-5', 'max_tokens' => 800, 'messages' => [['role' => 'user', 'content' => $prompt]]])]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($res === false || $code !== 200) return ['errore' => "risposta AI non valida (HTTP $code)"];
    $t = json_decode($res, true)['content'][0]['text'] ?? '';
    if (!preg_match('/\{.*\}/s', $t, $m)) return ['errore' => 'risposta AI non leggibile'];
    $j = json_decode($m[0], true);
    return is_array($j) ? $j : ['errore' => 'risposta AI non leggibile'];
}

/* ---------- creazione delle richieste ---------- */
/** Cliente segnaposto "da assegnare" dell'azienda (le richieste da email senza cliente riconosciuto). */
function posta_cliente_segnaposto(int $az): int
{
    $k = "cliente_da_assegnare_$az"; $id = (int)impostazione($k, '0');
    if ($id) { $st = db()->prepare('SELECT COUNT(*) FROM clienti WHERE id = ?'); $st->execute([$id]); if ((int)$st->fetchColumn()) return $id; }
    db()->prepare("INSERT INTO clienti (ragione_sociale, note, attivo, aggiornato, aggiornato_da, azienda_id) VALUES ('— DA ASSEGNARE (richieste da email) —', 'Segnaposto: le richieste extra arrivate per email senza cliente riconosciuto. Non usarlo per altro.', 0, UTC_TIMESTAMP(), 'sistema', ?)")->execute([$az]);
    $id = (int)db()->lastInsertId(); anag_div('clienti', $id, 'facility', $az);
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute([$k, (string)$id]);
    return $id;
}
function posta_categoria_email(): ?int
{
    $st = db()->query("SELECT id FROM doc_categorie WHERE ambito = 'richiesta' AND padre_id IS NOT NULL AND nome = 'Email ricevuta' LIMIT 1"); $id = (int)$st->fetchColumn();
    if ($id) return $id;
    $p = (int)db()->query("SELECT id FROM doc_categorie WHERE ambito = 'richiesta' AND padre_id IS NULL LIMIT 1")->fetchColumn();
    if (!$p) return null;
    db()->prepare("INSERT INTO doc_categorie (nome, padre_id, ordine, ambito) VALUES ('Email ricevuta', ?, 99, 'richiesta')")->execute([$p]);
    return (int)db()->lastInsertId();
}
/** Salva un contenuto nella cartella degli allegati e restituisce il percorso relativo. */
function posta_file(string $cont): string
{
    $dir = cartella_allegati() . '/' . gmdate('Y'); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = gmdate('Y') . '/' . bin2hex(random_bytes(16)) . '.dat';
    if (file_put_contents(cartella_allegati() . '/' . $file, $cont) === false) throw new RuntimeException('Impossibile salvare il file della mail.');
    return $file;
}
/** Aziende con la divisione Facility (dove arrivano le richieste extra). */
function posta_aziende(): array
{
    return db()->query("SELECT a.id, a.nome FROM aziende a JOIN divisioni d ON d.azienda_id = a.id AND d.codice = 'facility' AND d.attivo = 1 ORDER BY a.id")->fetchAll();
}
/** Riconoscimento in tutte le aziende: per ognuna cliente, cantiere, note e punteggio; l'azienda suggerita è quella col punteggio più alto. */
function posta_suggerisci(array $A): array
{
    $per = [];
    foreach (posta_aziende() as $a) {
        [$cli, $cant, $note, $pt] = posta_riconosci($A, (int)$a['id']);
        $nc = $cli ? (string)db()->query('SELECT ragione_sociale FROM clienti WHERE id = ' . (int)$cli)->fetchColumn() : '';
        $nk = $cant ? (string)db()->query('SELECT nome FROM v_cantieri_facility WHERE id = ' . (int)$cant)->fetchColumn() : '';
        $per[(int)$a['id']] = ['azienda' => $a['nome'], 'clienteId' => $cli, 'cliente' => $nc, 'cantiereId' => $cant, 'cantiere' => $nk, 'note' => $note, 'punti' => $pt];
    }
    $best = 0; $max = 0; $pari = false;
    foreach ($per as $az => $x) { if ($x['punti'] > $max) { $max = $x['punti']; $best = $az; $pari = false; } elseif ($x['punti'] === $max && $max > 0) $pari = true; }
    return ['aziende' => $per, 'suggerita' => $max > 0 && !$pari ? $best : 0];
}
/** Mette una mail nella "posta in arrivo" (da smistare). Restituisce l'id, 0 se già presente. */
function posta_importa(string $raw): int
{
    $M = mime_leggi($raw);
    $mid = mb_substr(trim($M['h']['message-id'] ?? '') ?: sha1($raw), 0, 250);
    $st = db()->prepare('SELECT id FROM posta_arrivo WHERE message_id = ?'); $st->execute([$mid]);
    if ($st->fetchColumn()) return 0;
    $cfg = posta_config();
    $interni = array_values(array_unique(array_filter(['igsasrl.it', 'igsafm.it', 'igsait.com', strtolower(substr(strrchr((string)$cfg['indirizzo'], '@') ?: '', 1))])));
    $A = posta_analizza($M, $interni);
    $sug = posta_suggerisci($A);
    $files = [['nome' => mb_substr(preg_replace('/[\\\\\/:*?"<>|]+/', '_', $A['oggetto']), 0, 80) . '.eml', 'mime' => 'message/rfc822', 'file' => posta_file($raw), 'byte' => strlen($raw), 'email' => 1]];
    foreach (array_slice($M['allegati'], 0, 20) as [$n, $mi, $c])
        if ($c !== '' && strlen($c) <= 20 * 1024 * 1024 && !preg_match('/^image\/(gif|bmp)$/', $mi) && !(str_starts_with($mi, 'image/') && strlen($c) < 15000))   // le immagini piccole sono loghi e firme
            $files[] = ['nome' => mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', $n), 0, 200) ?: 'allegato', 'mime' => $mi ?: 'application/octet-stream', 'file' => posta_file($c), 'byte' => strlen($c), 'email' => 0];
    db()->prepare("INSERT INTO posta_arrivo (ricevuta, message_id, mittente, nome_mittente, inoltrata_da, oggetto, data_mail, testo, allegati, suggerimento, stato) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, ?, 'da_smistare')")
        ->execute([$mid, mb_substr($A['da'], 0, 200), mb_substr($A['nome_da'], 0, 200), mb_substr($A['inoltrata_da'], 0, 200), $A['oggetto'], $A['data'], $A['testo'], json_encode($files, JSON_UNESCAPED_UNICODE), json_encode($sug, JSON_UNESCAPED_UNICODE)]);
    return (int)db()->lastInsertId();
}
/** Dalla mail in arrivo crea, nell'azienda scelta, una richiesta extra "da controllare" o una segnalazione aperta. Restituisce [id, numero]. */
function posta_smista(int $pid, int $az, string $chi, string $come = 'richiesta'): array
{
    $st = db()->prepare("SELECT * FROM posta_arrivo WHERE id = ? FOR UPDATE"); 
    $pdo = db(); $pdo->beginTransaction();
    $st->execute([$pid]); $P = $st->fetch();
    if (!$P) errore('Mail non trovata.', 404);
    if ($P['stato'] !== 'da_smistare') errore('Questa mail è già stata smistata o scartata: ricarica la pagina.');
    if (!in_array($az, array_map(fn($a) => (int)$a['id'], posta_aziende()), true)) errore('Azienda non valida.');
    $A = ['da' => $P['mittente'], 'nome_da' => $P['nome_mittente'], 'inoltrata_da' => $P['inoltrata_da'], 'oggetto' => $P['oggetto'], 'data' => $P['data_mail'] ?: gmdate('Y-m-d'), 'testo' => (string)$P['testo']];
    $sug = json_decode((string)$P['suggerimento'], true) ?: [];
    $x = $sug['aziende'][$az] ?? null;
    [$cli, $cant, $note] = $x ? [(int)$x['clienteId'], (int)$x['cantiereId'], (array)$x['note']] : posta_riconosci($A, $az);
    $ogg = $A['oggetto']; $desc = $A['testo'];
    $ai = posta_ai($A, $az, posta_config());
    if ($ai && empty($ai['errore'])) {
        $s1 = db()->prepare('SELECT COUNT(*) FROM clienti WHERE id = ? AND azienda_id = ?'); $s2 = db()->prepare('SELECT cliente_id FROM v_cantieri_facility WHERE id = ? AND azienda_id = ?');
        if (!empty($ai['cliente_id'])) { $s1->execute([(int)$ai['cliente_id'], $az]); if ((int)$s1->fetchColumn()) { if ((int)$ai['cliente_id'] !== $cli) $note[] = 'cliente scelto dall\'AI'; $cli = (int)$ai['cliente_id']; } }
        if (!empty($ai['cantiere_id'])) { $s2->execute([(int)$ai['cantiere_id'], $az]); $kc = $s2->fetchColumn(); if ($kc && (!$cli || (int)$kc === $cli)) { if ((int)$ai['cantiere_id'] !== $cant) $note[] = 'cantiere scelto dall\'AI'; $cant = (int)$ai['cantiere_id']; $cli = $cli ?: (int)$kc; } }
        if (!empty($ai['oggetto'])) $ogg = mb_substr(trim((string)$ai['oggetto']), 0, 200);
        if (!empty($ai['descrizione'])) $desc = trim((string)$ai['descrizione']) . "\n\n— Testo originale della mail —\n" . $A['testo'];
        if (!empty($ai['motivo'])) $note[] = 'AI: ' . mb_substr((string)$ai['motivo'], 0, 300);
    } elseif (!empty($ai['errore'])) $note[] = 'AI non disponibile: ' . $ai['errore'];
    $dest = null; $cliFatt = null; $serv = null;
    if ($cant) { $s = db()->prepare('SELECT * FROM v_cantieri_facility WHERE id = ?'); $s->execute([$cant]); $k = $s->fetch(); $dest = $k['destinazione_id'] ?: null; $cliFatt = (int)($k['cliente_fatt_id'] ?: $k['cliente_id']); $serv = $k['servizio_id'] ?: null; $cli = (int)$k['cliente_id']; }
    if (!$cli) { $cli = posta_cliente_segnaposto($az); $note[] = 'cliente non riconosciuto: da assegnare'; }
    $intest = 'Ricevuta via email da ' . trim(($A['nome_da'] !== '' ? $A['nome_da'] . ' ' : '') . "<{$A['da']}>") . ($A['inoltrata_da'] !== '' ? " (inoltrata da {$A['inoltrata_da']})" : '') . ' il ' . date('d/m/Y', strtotime($A['data'])) . ".\n\n";
    $anno = (int)substr($A['data'], 0, 4) ?: (int)gmdate('Y');
    if ($come === 'segnalazione') {
        $s = $pdo->prepare('SELECT COALESCE(MAX(numero),0) + 1 FROM segnalazioni WHERE azienda_id = ? AND anno = ? FOR UPDATE'); $s->execute([$az, $anno]); $num = (int)$s->fetchColumn();
        $pdo->prepare("INSERT INTO segnalazioni SET cliente_id = ?, destinazione_id = ?, cantiere_id = ?, priorita = 'media', oggetto = ?, descrizione = ?, data = ?, segnalato_da = ?, canale = 'email', note = ?,
            azienda_id = ?, anno = ?, numero = ?, stato = 'aperta', creato = UTC_TIMESTAMP(), creato_da = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ?")
            ->execute([$cli, $dest, $cant ?: null, $ogg, mb_substr($intest . $desc, 0, 20000), $A['data'] . ' ' . gmdate('H:i:s'), mb_substr(trim(($A['nome_da'] !== '' ? $A['nome_da'] . ' ' : '') . "<{$A['da']}>"), 0, 150),
                mb_substr('Creata dalla mail. Riconoscimento: ' . implode('; ', $note), 0, 5000), $az, $anno, $num, $chi, $chi]);
        $sid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO segnalazioni_stati (segnalazione_id, stato, nota, quando, utente) VALUES (?, 'aperta', 'Segnalazione registrata dalla mail', UTC_TIMESTAMP(), ?)")->execute([$sid, $chi]);
        $ins = $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, ordine, azienda_id, divisione_id) VALUES ('segnalazione', ?, ?, ?, ?, ?, 'email', ?, ?, ?)"); $ord = 0;
        foreach (json_decode((string)$P['allegati'], true) ?: [] as $f) $ins->execute([$sid, $f['nome'], $f['file'], $f['mime'], (int)$f['byte'], ++$ord, $az, divisione_di($az, 'facility')]);
        $pdo->prepare("UPDATE posta_arrivo SET stato = 'smistata', creata_come = 'segnalazione', azienda_id = ?, segnalazione_id = ?, smistata_da = ?, smistata_il = UTC_TIMESTAMP() WHERE id = ?")->execute([$az, $sid, $chi, $pid]);
        $pdo->commit();
        return [$sid, sprintf('S%d/%03d', $anno, $num)];
    }
    $s = $pdo->prepare('SELECT COALESCE(MAX(numero),0) + 1 FROM richieste_extra WHERE anno = ? AND azienda_id = ? FOR UPDATE'); $s->execute([$anno, $az]); $num = (int)$s->fetchColumn();
    $pdo->prepare("INSERT INTO richieste_extra (anno, numero, data_richiesta, cliente_id, destinazione_id, cantiere_id, servizio_id, oggetto, descrizione, categoria, stato, cliente_fatt_id, aggiornato_da, azienda_id,
        origine, email_mittente, email_id, riconoscimento) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'preventivo', 'da_controllare', ?, ?, ?, 'email', ?, ?, ?)")
        ->execute([$anno, $num, $A['data'], $cli, $dest, $cant ?: null, $serv, $ogg, mb_substr($intest . $desc, 0, 10000), $cliFatt, $chi, $az, mb_substr($A['da'], 0, 200), $P['message_id'], mb_substr(implode('; ', $note), 0, 2000)]);
    $rid = (int)$pdo->lastInsertId();
    $cat = posta_categoria_email(); $ord = 0;
    $ins = $pdo->prepare("INSERT INTO allegati (tipo, ref_id, nome, file, mime, dimensione, caricato_da, categoria_id, ordine, azienda_id, divisione_id) VALUES ('richiesta', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach (json_decode((string)$P['allegati'], true) ?: [] as $f) $ins->execute([$rid, $f['nome'], $f['file'], $f['mime'], (int)$f['byte'], 'email', !empty($f['email']) ? $cat : null, ++$ord, $az, divisione_di($az, 'facility')]);
    $pdo->prepare("UPDATE posta_arrivo SET stato = 'smistata', creata_come = 'richiesta', azienda_id = ?, richiesta_id = ?, smistata_da = ?, smistata_il = UTC_TIMESTAMP() WHERE id = ?")->execute([$az, $rid, $chi, $pid]);
    $pdo->commit();
    return [$rid, sprintf('%d/%03d', $anno, $num)];
}
/** Scarica le mail nuove della casella e le mette nella posta in arrivo. */
function posta_controlla(bool $forza = false): array
{
    $cfg = posta_config();
    $salva = function (string $esito, int $n) { $c = posta_config(); $c['ultimo'] = gmdate('Y-m-d H:i:s'); $c['esito'] = $esito; $c['importate'] = (int)$c['importate'] + $n; posta_config_salva($c); };
    if (empty($cfg['attiva'])) return ['importate' => 0, 'errore' => 'casella non attiva'];
    if ($cfg['indirizzo'] === '' || $cfg['password'] === '') { if ($forza) $salva('casella non configurata: manca indirizzo o password', 0); return ['importate' => 0, 'errore' => 'casella non configurata: manca indirizzo o password']; }
    if (!$forza && $cfg['ultimo'] && strtotime($cfg['ultimo'] . ' UTC') > time() - 300) return ['importate' => 0, 'errore' => '', 'saltato' => 1];
    $lock = cartella_allegati() . '/posta.lock'; $fh = @fopen($lock, 'c'); if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) return ['importate' => 0, 'errore' => 'controllo già in corso'];
    $n = 0; $err = '';
    try {
        @set_time_limit(120);
        $p = new Pop3((string)$cfg['server'], (int)$cfg['porta'], (string)$cfg['indirizzo'], posta_decifra((string)$cfg['password']));
        foreach (array_slice($p->elenco(), 0, POSTA_MAX_PER_GIRO, true) as $num => $uid) {
            $raw = $p->scarica($num);
            try { if (posta_importa($raw)) $n++; $p->elimina($num); }   // tolta dalla casella solo se salvata nel programma
            catch (Throwable $e) { if (db_in_transazione()) db()->rollBack(); $err = 'una mail non importata: ' . $e->getMessage(); }
        }
        $p->chiudi();
    } catch (Throwable $e) { $err = $e->getMessage(); }
    $salva($err !== '' ? $err : "ok, $n nuove mail", $n);
    flock($fh, LOCK_UN); fclose($fh);
    if ($n) registra('posta_importata', "$n mail in arrivo da smistare");
    return ['importate' => $n, 'errore' => $err];
}
function posta_tabella_crea(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS posta_arrivo (id INT AUTO_INCREMENT PRIMARY KEY, ricevuta DATETIME NOT NULL, message_id VARCHAR(250) NOT NULL, mittente VARCHAR(200) NOT NULL DEFAULT '',
      nome_mittente VARCHAR(200) NOT NULL DEFAULT '', inoltrata_da VARCHAR(200) NOT NULL DEFAULT '', oggetto VARCHAR(200) NOT NULL DEFAULT '', data_mail DATE NULL, testo MEDIUMTEXT NULL,
      allegati MEDIUMTEXT NULL, suggerimento MEDIUMTEXT NULL, stato ENUM('da_smistare','smistata','scartata') NOT NULL DEFAULT 'da_smistare', azienda_id INT NULL, richiesta_id INT NULL,
      smistata_da VARCHAR(60) NOT NULL DEFAULT '', smistata_il DATETIME NULL, UNIQUE KEY uk_pa_mid (message_id), KEY k_pa_stato (stato)) $T");
    // v51: la mail può diventare una richiesta extra o una segnalazione
    if (!colonna_esiste('posta_arrivo', 'creata_come')) $pdo->exec("ALTER TABLE posta_arrivo ADD creata_come VARCHAR(12) NOT NULL DEFAULT '' AFTER richiesta_id, ADD segnalazione_id INT NULL AFTER creata_come");
}
