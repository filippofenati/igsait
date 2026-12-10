<?php
/* ================= Aggiornamenti dell'app «IGSA lavoro» dall'app stessa (v312, app 1.28.0) =================
 * Due livelli, entrambi pubblicati da chi fa il rilascio (aggiorna.php, azione app_rilascio_carica) e scaricati dall'app:
 * - pacchetto delle pagine (zip della cartella app/ con config.js del server): l'app lo scarica e lo applica alla riapertura
 *   (plugin Live Update). È FIRMATO fuori dal server con una chiave RSA privata che sul server non c'è: l'app installata ha la
 *   chiave pubblica e scarta un pacchetto non firmato da noi, anche se arrivasse dal nostro server. Sul server ci sono solo zip e firma.
 *   Ogni pacchetto dichiara la versione minima dell'app installata (nativoMin, versionCode dell'APK) di cui ha bisogno.
 * - APK (solo Android): quando cambia la parte del telefono (permessi, componenti). L'app lo scarica (con il suo token) e apre
 *   l'installazione di Android; Android lo accetta solo se firmato con la stessa chiave dell'app già installata.
 * Restano gli ultimi APP_RIL_TENERE file per tipo, in allegati/app_rilasci (cartella protetta, si scarica solo da qui).
 */
defined('PREVISTO') or exit;

const APP_RIL_TENERE = 3;

function appagg_dir(): string
{
    $d = cartella_allegati() . '/app_rilasci';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");
    return $d;
}
function appagg_stato(): array { return json_decode(impostazione('app_rilascio', ''), true) ?: []; }
function appagg_salva(array $s): void { db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('app_rilascio', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($s, JSON_UNESCAPED_SLASHES)]); }
function appagg_ver_ok(string $v): bool { return (bool)preg_match('/^\d{1,2}\.\d{1,2}\.\d{1,2}$/', $v); }

/** Informazioni per l'app; gli indirizzi sono relativi al server dell'app (BASE) (pubbliche: non contengono dati; il pacchetto delle pagine è lo stesso codice pubblico di /app/). */
function appagg_info(): array
{
    $s = appagg_stato(); $o = ['bundle' => null, 'apk' => null];
    if (!empty($s['bundle']) && is_file(appagg_dir() . '/' . $s['bundle']['file']))
        $o['bundle'] = ['versione' => $s['bundle']['versione'], 'nativoMin' => (int)$s['bundle']['nativoMin'], 'firma' => $s['bundle']['firma'], 'byte' => (int)$s['bundle']['byte'],
            'url' => 'api.php?a=appagg_bundle&v=' . rawurlencode($s['bundle']['versione'])];
    if (!empty($s['apk']) && is_file(appagg_dir() . '/' . $s['apk']['file']))
        $o['apk'] = ['versione' => $s['apk']['versione'], 'versionCode' => (int)$s['apk']['versionCode'], 'byte' => (int)$s['apk']['byte'], 'sha256' => $s['apk']['sha256'], 'note' => (string)($s['apk']['note'] ?? ''),
            'url' => 'api.php?a=app_apk'];
    return $o;
}
/** Richieste senza token: informazioni e pacchetto delle pagine. */
function appagg_pubblico(string $a): void
{
    app_cors(); if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }
    if ($a === 'appagg_info') json_out(appagg_info());
    $s = appagg_stato()['bundle'] ?? null; $v = (string)($_GET['v'] ?? '');
    if (!$s || $v !== $s['versione']) errore('Pacchetto non disponibile.', 404);
    $f = appagg_dir() . '/' . $s['file']; if (!is_file($f)) errore('Pacchetto non disponibile.', 404);
    header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('X-Signature: ' . $s['firma']); header('Cache-Control: no-store');
    readfile($f); exit;
}
/** APK: solo per i telefoni attivati (token dell'app). */
function appagg_apk(): void
{
    $s = appagg_stato()['apk'] ?? null; if (!$s) errore('Nessun aggiornamento disponibile.', 404);
    $f = appagg_dir() . '/' . $s['file']; if (!is_file($f)) errore('Nessun aggiornamento disponibile.', 404);
    header('Content-Type: application/vnd.android.package-archive'); header('Content-Length: ' . filesize($f));
    header('Content-Disposition: attachment; filename="IGSA-lavoro-' . $s['versione'] . '.apk"'); header('Cache-Control: no-store');
    readfile($f); exit;
}
/**
 * Caricamento a pezzi (da aggiorna.php): $in = tipo (bundle|apk), versione, parte, parti, dati (base64), sha256 (hex del file intero),
 * per il bundle firma (base64) e nativoMin, per l'APK versionCode e note. All'ultimo pezzo si controlla l'impronta e si pubblica.
 */
function appagg_carica(array $in): array
{
    $tipo = (string)($in['tipo'] ?? ''); $v = (string)($in['versione'] ?? '');
    if (!in_array($tipo, ['bundle', 'apk'], true) || !appagg_ver_ok($v)) throw new RuntimeException('Tipo o versione non validi.');
    $p = (int)($in['parte'] ?? 0); $n = (int)($in['parti'] ?? 0); $dati = base64_decode((string)($in['dati'] ?? ''), true);
    if ($n < 1 || $n > 200 || $p < 1 || $p > $n || $dati === false) throw new RuntimeException('Pezzo non valido.');
    $d = appagg_dir(); $nome = ($tipo === 'bundle' ? 'pagine-' : 'IGSA-lavoro-') . $v . ($tipo === 'bundle' ? '.zip' : '.apk'); $tmp = "$d/$nome.part";
    if ($p === 1) @unlink($tmp);
    elseif (!is_file($tmp)) throw new RuntimeException('Manca il pezzo precedente: ricomincia.');
    if (file_put_contents($tmp, $dati, FILE_APPEND) === false) throw new RuntimeException('Scrittura non riuscita.');
    if ($p < $n) return ['ok' => true, 'parte' => $p];
    $sha = hash_file('sha256', $tmp);
    if (!hash_equals(strtolower((string)($in['sha256'] ?? '')), $sha)) { @unlink($tmp); throw new RuntimeException('File arrivato incompleto (impronta diversa).'); }
    rename($tmp, "$d/$nome");
    $s = appagg_stato();
    if ($tipo === 'bundle') {
        $f = (string)($in['firma'] ?? ''); if (base64_decode($f, true) === false || strlen($f) < 100) throw new RuntimeException('Firma mancante.');
        $s['bundle'] = ['versione' => $v, 'file' => $nome, 'byte' => filesize("$d/$nome"), 'sha256' => $sha, 'firma' => $f, 'nativoMin' => (int)($in['nativoMin'] ?? 0), 'pubblicato' => gmdate('Y-m-d H:i:s')];
    } else {
        $vc = (int)($in['versionCode'] ?? 0); if ($vc < 1) throw new RuntimeException('versionCode mancante.');
        $s['apk'] = ['versione' => $v, 'file' => $nome, 'byte' => filesize("$d/$nome"), 'sha256' => $sha, 'versionCode' => $vc, 'note' => mb_substr((string)($in['note'] ?? ''), 0, 500), 'pubblicato' => gmdate('Y-m-d H:i:s')];
    }
    appagg_salva($s);
    foreach (['pagine-*.zip', 'IGSA-lavoro-*.apk'] as $g) { $L = glob("$d/$g") ?: []; usort($L, fn($a, $b) => filemtime($a) <=> filemtime($b)); foreach (array_slice($L, 0, max(0, count($L) - APP_RIL_TENERE)) as $x) if (basename($x) !== ($s['bundle']['file'] ?? '') && basename($x) !== ($s['apk']['file'] ?? '')) @unlink($x); }
    return ['ok' => true, 'pubblicato' => $s[$tipo]];
}
