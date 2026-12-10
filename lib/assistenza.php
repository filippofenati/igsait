<?php
/* ================= Assistenza da remoto dentro l'app (v314, app 1.30.0) =================
 * La avvia SOLO il dipendente dall'app («🆘 Chiedi assistenza»): mai di nascosto. Finché è attiva, sul telefono c'è la fascia
 * «Assistenza in corso – Termina». L'app manda ogni pochi secondi l'immagine della SOLA schermata dell'app (non del telefono, non con il PIN
 * o la password a video) e riceve i comandi dell'operatore: messaggio, cerchio su un punto, invio dei dati in coda, ricarica, diagnosi.
 * Nessun comando può leggere o cambiare dati fuori da quelli che l'app manda da sola. Si chiude da sola dopo ASS_MIN_SILENZIO minuti senza
 * immagini o ASS_MIN_MAX minuti in tutto. L'immagine è una sola per sessione (allegati/assistenza/<id>.jpg) e si cancella alla chiusura.
 */
defined('PREVISTO') or exit;

const ASS_MIN_SILENZIO = 5;
const ASS_MIN_MAX = 60;
const ASS_COMANDI = ['messaggio', 'evidenzia', 'sincronizza', 'ricarica', 'diagnosi', 'apri_home'];

function ass_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ass_sessioni (id INT AUTO_INCREMENT PRIMARY KEY, dipendente_id INT NULL, utente_id INT NULL, nome VARCHAR(120) NOT NULL DEFAULT '', motivo VARCHAR(500) NOT NULL DEFAULT '',
        stato VARCHAR(8) NOT NULL DEFAULT 'attiva', creato DATETIME NOT NULL, ultimo_frame DATETIME NULL, schermata VARCHAR(60) NOT NULL DEFAULT '', info MEDIUMTEXT NULL, operatore VARCHAR(60) NOT NULL DEFAULT '',
        chiusa DATETIME NULL, chiusa_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_ass (stato, creato),
        CONSTRAINT fk_ass_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL, CONSTRAINT ck_ass_s CHECK (stato IN ('attiva', 'chiusa'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ass_comandi (id INT AUTO_INCREMENT PRIMARY KEY, sessione_id INT NOT NULL, tipo VARCHAR(12) NOT NULL, dati VARCHAR(2000) NOT NULL DEFAULT '', creato DATETIME NOT NULL,
        creato_da VARCHAR(60) NOT NULL DEFAULT '', eseguito DATETIME NULL, esito MEDIUMTEXT NULL, KEY k_assc (sessione_id, eseguito),
        CONSTRAINT fk_assc_s FOREIGN KEY (sessione_id) REFERENCES ass_sessioni(id) ON DELETE CASCADE) $T");
}
function ass_dir(): string { $d = cartella_allegati() . '/assistenza'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
/** Chiude le sessioni scadute (silenzio o durata massima) e ne cancella l'immagine. */
function ass_scadute(): void
{
    $L = db()->query("SELECT id FROM ass_sessioni WHERE stato = 'attiva' AND (COALESCE(ultimo_frame, creato) < UTC_TIMESTAMP() - INTERVAL " . ASS_MIN_SILENZIO . " MINUTE OR creato < UTC_TIMESTAMP() - INTERVAL " . ASS_MIN_MAX . ' MINUTE)')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($L as $id) ass_chiudi((int)$id, 'scaduta');
}
function ass_chiudi(int $id, string $chi): void
{
    db()->prepare("UPDATE ass_sessioni SET stato = 'chiusa', chiusa = UTC_TIMESTAMP(), chiusa_da = ? WHERE id = ? AND stato = 'attiva'")->execute([mb_substr($chi, 0, 60), $id]);
    @unlink(ass_dir() . "/$id.jpg");
}

/** Lato app (token): inizio, immagine + comandi, esito dei comandi, fine. */
function ass_app(string $a, array $d): void
{
    $uid = (int)$d['utente_id'] ?: null; $in = $_SERVER['REQUEST_METHOD'] === 'POST' ? input() : [];
    ass_scadute();
    $mia = function () use ($d): ?array { $st = db()->prepare("SELECT * FROM ass_sessioni WHERE dipendente_id = ? AND stato = 'attiva' ORDER BY id DESC LIMIT 1"); $st->execute([(int)$d['id']]); return $st->fetch() ?: null; };
    switch ($a) {
        case 'app_ass_inizia':
            if ($s = $mia()) json_out(['id' => (int)$s['id']]);
            $nome = trim($d['cognome'] . ' ' . $d['nome']);
            db()->prepare("INSERT INTO ass_sessioni (dipendente_id, utente_id, nome, motivo, creato) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())")->execute([(int)$d['id'], $uid, $nome, mb_substr(trim((string)($in['motivo'] ?? '')), 0, 500)]);
            $id = (int)db()->lastInsertId();
            $ins = db()->prepare("INSERT INTO notifiche (utente_id, ts, link, testo) VALUES (?, UTC_TIMESTAMP(), '#assistenza', ?)");
            foreach (db()->query("SELECT id FROM utenti WHERE ruolo = 'admin' AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $x) $ins->execute([(int)$x, mb_substr("🆘 $nome chiede assistenza sull'app" . (($in['motivo'] ?? '') !== '' ? ': ' . $in['motivo'] : ''), 0, 500)]);
            db()->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES (?, 'assistenza_inizio', ?)")->execute(['app:' . $nome, "sessione $id"]);
            json_out(['id' => $id]);
        case 'app_ass_frame':
            $s = $mia(); if (!$s) json_out(['chiusa' => true]);
            $img = (string)($in['img'] ?? ''); if (preg_match('#^data:image/jpeg;base64,#', $img)) $img = substr($img, 23);
            $bin = $img !== '' ? base64_decode($img, true) : false;
            if ($bin !== false && $bin !== '' && strlen($bin) < 2 * 1048576 && str_starts_with($bin, "\xFF\xD8")) file_put_contents(ass_dir() . "/{$s['id']}.jpg.tmp", $bin) && rename(ass_dir() . "/{$s['id']}.jpg.tmp", ass_dir() . "/{$s['id']}.jpg");
            db()->prepare('UPDATE ass_sessioni SET ultimo_frame = UTC_TIMESTAMP(), schermata = ?, info = ? WHERE id = ?')
                ->execute([mb_substr((string)($in['schermata'] ?? ''), 0, 60), json_encode($in['info'] ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int)$s['id']]);
            $st = db()->prepare('SELECT id, tipo, dati FROM ass_comandi WHERE sessione_id = ? AND eseguito IS NULL ORDER BY id'); $st->execute([(int)$s['id']]); $C = $st->fetchAll();
            if ($C) db()->exec('UPDATE ass_comandi SET eseguito = UTC_TIMESTAMP() WHERE id IN (' . implode(',', array_map(fn($c) => (int)$c['id'], $C)) . ')');
            json_out(['comandi' => array_map(fn($c) => ['id' => (int)$c['id'], 'tipo' => $c['tipo'], 'dati' => json_decode($c['dati'], true) ?? $c['dati']], $C), 'operatore' => $s['operatore']]);
        case 'app_ass_esito':
            $s = $mia(); if (!$s) json_out(['ok' => true]);
            db()->prepare('UPDATE ass_comandi SET esito = ? WHERE id = ? AND sessione_id = ?')->execute([json_encode($in['esito'] ?? null, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int)($in['id'] ?? 0), (int)$s['id']]);
            json_out(['ok' => true]);
        case 'app_ass_fine':
            if ($s = $mia()) { ass_chiudi((int)$s['id'], 'dipendente'); db()->prepare("INSERT INTO registro (utente, azione, dettaglio) VALUES (?, 'assistenza_fine', ?)")->execute(['app:' . $s['nome'], "sessione {$s['id']}"]); }
            json_out(['ok' => true]);
    }
}

/** Lato gestionale (amministratore generale): sessioni, immagine, comandi, chiusura. */
function ass_api(string $a): void
{
    $u = richiedi(); if (($u['ruolo_globale'] ?? $u['ruolo']) !== 'admin' || come_attivo()) errore('L\'assistenza la dà l\'amministratore generale, dal suo utente.', 403);
    ass_scadute();
    switch ($a) {
        case 'ass_elenco':
            json_out(['attive' => db()->query("SELECT id, nome, motivo, creato, ultimo_frame, schermata, operatore FROM ass_sessioni WHERE stato = 'attiva' ORDER BY id DESC")->fetchAll(),
                'recenti' => db()->query("SELECT id, nome, motivo, creato, chiusa, chiusa_da, operatore FROM ass_sessioni WHERE stato = 'chiusa' ORDER BY id DESC LIMIT 20")->fetchAll()]);
        case 'ass_stato':
            $id = (int)($_GET['id'] ?? 0); $st = db()->prepare('SELECT * FROM ass_sessioni WHERE id = ?'); $st->execute([$id]); $s = $st->fetch(); if (!$s) errore('Sessione non trovata.', 404);
            if ($s['operatore'] === '' && $s['stato'] === 'attiva') db()->prepare('UPDATE ass_sessioni SET operatore = ? WHERE id = ?')->execute([chi_scrive(), $id]);
            $c = db()->prepare('SELECT id, tipo, dati, creato, eseguito, esito FROM ass_comandi WHERE sessione_id = ? ORDER BY id DESC LIMIT 20'); $c->execute([$id]);
            json_out(['sessione' => ['id' => (int)$s['id'], 'nome' => $s['nome'], 'motivo' => $s['motivo'], 'stato' => $s['stato'], 'creato' => $s['creato'], 'ultimoFrame' => $s['ultimo_frame'], 'schermata' => $s['schermata'],
                'info' => json_decode((string)$s['info'], true) ?: [], 'immagine' => is_file(ass_dir() . "/$id.jpg") ? (int)filemtime(ass_dir() . "/$id.jpg") : 0],
                'comandi' => array_map(fn($r) => ['id' => (int)$r['id'], 'tipo' => $r['tipo'], 'dati' => json_decode($r['dati'], true) ?? $r['dati'], 'creato' => $r['creato'], 'eseguito' => $r['eseguito'], 'esito' => json_decode((string)$r['esito'], true)], $c->fetchAll())]);
        case 'ass_immagine':
            $id = (int)($_GET['id'] ?? 0); $f = ass_dir() . "/$id.jpg"; if (!is_file($f)) errore('Nessuna immagine.', 404);
            header('Content-Type: image/jpeg'); header('Cache-Control: no-store'); readfile($f); exit;
        case 'ass_comando':
            $in = input(); $id = (int)($in['id'] ?? 0); $t = (string)($in['tipo'] ?? '');
            if (!in_array($t, ASS_COMANDI, true)) errore('Comando non previsto.');
            $st = db()->prepare("SELECT 1 FROM ass_sessioni WHERE id = ? AND stato = 'attiva'"); $st->execute([$id]); if (!$st->fetchColumn()) errore('La sessione è chiusa.');
            $dati = $in['dati'] ?? '';
            if ($t === 'messaggio') $dati = mb_substr(trim((string)$dati), 0, 500);
            if ($t === 'evidenzia') $dati = ['x' => max(0, min(100, (float)($dati['x'] ?? 0))), 'y' => max(0, min(100, (float)($dati['y'] ?? 0))), 'testo' => mb_substr((string)($dati['testo'] ?? ''), 0, 120)];
            db()->prepare('INSERT INTO ass_comandi (sessione_id, tipo, dati, creato, creato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, $t, json_encode($dati, JSON_UNESCAPED_UNICODE), chi_scrive()]);
            json_out(['ok' => true]);
        case 'ass_chiudi':
            $id = (int)(input()['id'] ?? 0); ass_chiudi($id, chi_scrive()); registra('assistenza_fine', "sessione $id"); json_out(['ok' => true]);
    }
}
