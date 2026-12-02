<?php
/**
 * Selezione e assunzioni (divisione Strade): richieste di valutazione CV e di ricerca personale (anche dal capo cantiere),
 * candidati (dipendenti «potenziali»), proposte e lettere di assunzione da modelli collegati ai CCNL, moduli della qualità,
 * autorizzazione del datore di lavoro con firma, invio al candidato, pacchetto dell'assunzione e storico di stati, date e utenti.
 */
declare(strict_types=1);

const HR_STATI_RICHIESTA = ['inviata' => 'Inviata', 'presa_in_carico' => 'Presa in carico', 'programmato' => 'Colloquio programmato', 'colloquio_fatto' => 'Colloquio fatto',
    'proposta' => 'Preparazione proposta', 'chiusa' => 'Chiusa', 'annullata' => 'Annullata'];
const HR_STATI_CANDIDATO = ['da_valutare' => 'Da valutare', 'programmato' => 'Colloquio programmato', 'colloquio_fatto' => 'Colloquio fatto', 'idoneo' => 'Idoneo',
    'non_idoneo' => 'Non idoneo', 'proposta' => 'Proposta', 'assunto' => 'Assunto', 'ritirato' => 'Ritirato'];
const HR_STATI_LETTERA = ['bozza' => 'Bozza', 'da_autorizzare' => 'Da autorizzare', 'autorizzata' => 'Autorizzata', 'inviata' => 'Inviata al candidato',
    'accettata' => 'Accettata', 'rifiutata' => 'Rifiutata', 'firmata' => 'Firmata (assunto)', 'annullata' => 'Annullata'];
/** Campi della proposta/assunzione che finiscono nel testo con i segnaposto. */
const HR_CAMPI = ['tempo' => 'Tempo pieno/parziale', 'durata' => 'Determinato/indeterminato', 'decorrenza' => 'Decorrenza', 'decorrenza_libera' => 'Decorrenza (testo libero)',
    'scadenza' => 'Scadenza', 'durata_mesi' => 'Durata (testo)', 'validita' => 'Proposta valida fino al', 'luogo_lavoro' => 'Luogo di lavoro', 'categoria' => 'Categoria',
    'qualifica' => 'Qualifica', 'livello' => 'Livello', 'mansione' => 'Mansione', 'retribuzione' => 'Retribuzione', 'ore_settimanali' => 'Ore settimanali', 'giornate' => 'Giornate presunte',
    'prova' => 'Periodo di prova', 'esigenze' => 'Esigenze (contratto a termine)', 'luogo' => 'Luogo della firma', 'data' => 'Data della lettera', 'pagine' => 'Pagine', 'note' => 'Note'];

function hr_tabelle_crea(PDO $pdo, string $T): void
{
    $pdo->exec("ALTER TABLE str_dipendenti MODIFY stato ENUM('in_forza','cessato','potenziale') NOT NULL DEFAULT 'in_forza'");
    if (!colonna_esiste('str_dip_doc', 'tag')) $pdo->exec("ALTER TABLE str_dip_doc ADD tag VARCHAR(500) NOT NULL DEFAULT ''");
    $pdo->exec("ALTER TABLE allegati MODIFY tipo ENUM('richiesta','rapportino','cliente','prev_stampa','prev_corredo','prev_pdf','segnalazione','contr_stampa','contr_corredo','contr_pdf','documento','str_nodo','str_aq','str_att','str_odl','str_prest','str_dipdoc','str_ccnl','str_cantiere','str_fornitore','art_tecnica','art_sicurezza','rda','str_hr_rich','str_hr_modello','str_hr_firma','str_hr_lettera','str_prog','str_anomalia','str_mezzo','str_segn','str_segn_img') NOT NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_hr_richieste (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, tipo VARCHAR(10) NOT NULL, area_id INT NULL, ruolo VARCHAR(200) NOT NULL DEFAULT '',
      descrizione TEXT NULL, posti SMALLINT NOT NULL DEFAULT 1, note TEXT NULL, stato VARCHAR(20) NOT NULL DEFAULT 'inviata', data_colloquio DATETIME NULL, assegnato_a VARCHAR(60) NOT NULL DEFAULT '',
      richiesto_da VARCHAR(60) NOT NULL, richiesto_il DATETIME NOT NULL, origine VARCHAR(12) NOT NULL DEFAULT 'operativo', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_hrr (azienda_id, stato), CONSTRAINT fk_hrr_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_hrr_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_hr_candidati (id INT AUTO_INCREMENT PRIMARY KEY, richiesta_id INT NOT NULL, dipendente_id INT NOT NULL, stato VARCHAR(20) NOT NULL DEFAULT 'da_valutare',
      data_colloquio DATETIME NULL, note TEXT NULL, aggiunto DATETIME NOT NULL, aggiunto_da VARCHAR(60) NOT NULL DEFAULT '', UNIQUE KEY uk_hrc (richiesta_id, dipendente_id),
      CONSTRAINT fk_hrc_r FOREIGN KEY (richiesta_id) REFERENCES str_hr_richieste(id) ON DELETE CASCADE, CONSTRAINT fk_hrc_d FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_hr_modelli (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, genere VARCHAR(12) NOT NULL, nome VARCHAR(150) NOT NULL, ccnl VARCHAR(500) NOT NULL DEFAULT '',
      contenuto MEDIUMTEXT NULL, sempre TINYINT(1) NOT NULL DEFAULT 0, ordine INT NOT NULL DEFAULT 0, attivo TINYINT(1) NOT NULL DEFAULT 1, aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      KEY k_hrm (azienda_id, genere), CONSTRAINT fk_hrm_az FOREIGN KEY (azienda_id) REFERENCES aziende(id)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_hr_lettere (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, genere VARCHAR(12) NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL,
      richiesta_id INT NULL, candidato_id INT NULL, proposta_id INT NULL, dipendente_id INT NOT NULL, ccnl_id INT NULL, ccnl_livello_id INT NULL, modello_id INT NULL,
      dati TEXT NULL, contenuto MEDIUMTEXT NULL, moduli TEXT NULL, stato VARCHAR(20) NOT NULL DEFAULT 'bozza', autorizzata_da VARCHAR(60) NOT NULL DEFAULT '', autorizzata_il DATETIME NULL,
      inviata_il DATETIME NULL, inviata_a VARCHAR(200) NOT NULL DEFAULT '', inviata_da VARCHAR(60) NOT NULL DEFAULT '', esito_il DATETIME NULL, token VARCHAR(48) NULL, token_scade DATETIME NULL, doc_id INT NULL,
      creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
      UNIQUE KEY uk_hrl (azienda_id, genere, anno, numero), UNIQUE KEY uk_hrl_tok (token), KEY k_hrl_dip (dipendente_id),
      CONSTRAINT fk_hrl_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_hrl_dip FOREIGN KEY (dipendente_id) REFERENCES str_dipendenti(id),
      CONSTRAINT fk_hrl_ric FOREIGN KEY (richiesta_id) REFERENCES str_hr_richieste(id) ON DELETE SET NULL, CONSTRAINT fk_hrl_cand FOREIGN KEY (candidato_id) REFERENCES str_hr_candidati(id) ON DELETE SET NULL,
      CONSTRAINT fk_hrl_prop FOREIGN KEY (proposta_id) REFERENCES str_hr_lettere(id) ON DELETE SET NULL, CONSTRAINT fk_hrl_ccnl FOREIGN KEY (ccnl_id) REFERENCES str_ccnl(id) ON DELETE SET NULL,
      CONSTRAINT fk_hrl_liv FOREIGN KEY (ccnl_livello_id) REFERENCES str_ccnl_livelli(id) ON DELETE SET NULL, CONSTRAINT fk_hrl_mod FOREIGN KEY (modello_id) REFERENCES str_hr_modelli(id) ON DELETE SET NULL,
      CONSTRAINT fk_hrl_doc FOREIGN KEY (doc_id) REFERENCES str_dip_doc(id) ON DELETE SET NULL) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS str_hr_storico (id INT AUTO_INCREMENT PRIMARY KEY, oggetto VARCHAR(12) NOT NULL, ref_id INT NOT NULL, stato VARCHAR(20) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
      quando DATETIME NOT NULL, utente VARCHAR(60) NOT NULL DEFAULT '', KEY k_hrs (oggetto, ref_id)) $T");
}

/** Tipi di documento della selezione (CV con tag, proposta) e modelli di partenza per l'azienda (una volta sola). */
function hr_inizializza(int $az): void
{
    $pdo = db();
    $ins = $pdo->prepare('INSERT IGNORE INTO str_doc_tipi (azienda_id, codice, nome, gruppo, speciale, campi, validita_mesi, sensibile, in_riepilogo, ordine, rinnovo) VALUES (?, ?, ?, ?, ?, ?, NULL, 0, 0, ?, ?)');
    $ins->execute([$az, 'cv', 'Curriculum vitae', 'Selezione', 'cv', 'data,tag,descrizione', 5, 'nuovo']);
    $ins->execute([$az, 'proposta', 'Proposta di assunzione', 'Selezione', 'proposta', 'data,scadenza,tipo_contratto,ccnl', 6, 'nuovo']);
    if ((int)$pdo->query("SELECT COUNT(*) FROM str_hr_modelli WHERE azienda_id = $az")->fetchColumn()) return;
    $f = __DIR__ . '/modelli/hr_modelli.json'; $M = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    $ccnl = $pdo->query("SELECT id, nome FROM str_ccnl WHERE azienda_id = $az")->fetchAll();
    $ins = $pdo->prepare("INSERT INTO str_hr_modelli (azienda_id, genere, nome, ccnl, contenuto, sempre, ordine, attivo, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, ?, 1, UTC_TIMESTAMP(), 'sistema')");
    foreach ($M as $i => $m) {
        $ids = [];
        foreach (array_filter(array_map('trim', explode(',', (string)$m['ccnl']))) as $nome) foreach ($ccnl as $c) if (strcasecmp($c['nome'], $nome) === 0) $ids[] = (int)$c['id'];
        if ($m['ccnl'] !== '' && !$ids) continue;   // CCNL non presente in questa azienda
        $sempre = (int)($m['contenuto']['sempre'] ?? 0); unset($m['contenuto']['sempre']);
        $ins->execute([$az, $m['genere'], $m['nome'], implode(',', $ids), json_encode($m['contenuto'], JSON_UNESCAPED_UNICODE), $sempre, ($i + 1) * 10]);
    }
}

/* ---------------- impostazioni (azienda, firma, email) ---------------- */
function hr_cfg(int $az): array
{
    $c = json_decode(impostazione("str_hr_$az", ''), true) ?: [];
    return $c + ['aziendaNome' => 'IGSA SRL', 'aziendaDati' => "IGSA S.R.L. con sede legale 48124 - RAVENNA (RA), VIA SANT'EGIDIO FRAZ SAN MICHELE codice fiscale 02760110391 e partita I.V.A. 02760110391, esercente l'attività di CURA E MANUTENZIONE DEL PAESAGGIO, in persona del suo/a legale rappresentante AMADEI GIAN MARCO, codice fiscale MDAGMR87C10E730R",
        'rappresentante' => 'AMADEI GIAN MARCO', 'luogo' => 'RAVENNA', 'emailPersonale' => '', 'emailAutorizzazioni' => '', 'validitaGiorni' => 7];
}
function hr_cfg_salva(int $az, array $c): void
{
    db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)')->execute(["str_hr_$az", json_encode($c, JSON_UNESCAPED_UNICODE)]);
}

/* ---------------- storico di stati, date e utenti ---------------- */
function hr_storico(string $ogg, int $id, string $stato, string $nota, string $chi): void
{
    db()->prepare('INSERT INTO str_hr_storico (oggetto, ref_id, stato, nota, quando, utente) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)')->execute([$ogg, $id, $stato, mb_substr($nota, 0, 500), $chi]);
}
function hr_storico_di(string $ogg, array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return [];
    $R = []; foreach (db()->query("SELECT * FROM str_hr_storico WHERE oggetto = " . db()->quote($ogg) . ' AND ref_id IN (' . implode(',', $ids) . ') ORDER BY id') as $r)
        $R[(int)$r['ref_id']][] = ['stato' => $r['stato'], 'nota' => $r['nota'], 'quando' => $r['quando'], 'utente' => $r['utente']];
    return $R;
}

/* ---------------- testo: segnaposto e blocchi ---------------- */
function hr_it(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
/** Dati della lettera con i valori del dipendente, del CCNL e della configurazione: mappa {{segnaposto}} → valore. */
function hr_segnaposto(array $L): array
{
    $az = (int)$L['azienda_id']; $cfg = hr_cfg($az); $D = json_decode((string)$L['dati'], true) ?: [];
    $d = db()->query('SELECT d.*, ln.valore luogo_nascita, ci.valore cittadinanza, ma.valore mansione FROM v_dipendenti_strade d LEFT JOIN str_tabelle ln ON ln.id = d.luogo_nascita_id
        LEFT JOIN str_tabelle ci ON ci.id = d.cittadinanza_id LEFT JOIN str_tabelle ma ON ma.id = d.mansione_id WHERE d.id = ' . (int)$L['dipendente_id'])->fetch() ?: [];
    $c = $L['ccnl_id'] ? db()->query('SELECT * FROM str_ccnl WHERE id = ' . (int)$L['ccnl_id'])->fetch() : null;
    $lv = $L['ccnl_livello_id'] ? db()->query('SELECT * FROM str_ccnl_livelli WHERE id = ' . (int)$L['ccnl_livello_id'])->fetch() : null;
    $nome = mb_strtoupper(trim(($d['cognome'] ?? '') . ' ' . ($d['nome'] ?? '')));
    $sig = ($d['sesso'] ?? '') === 'F' ? 'Signora' : 'Signor';
    $res = trim(($d['indirizzo'] ?? '') . (($d['comune'] ?? '') !== '' ? ' - ' . $d['comune'] . (($d['provincia'] ?? '') !== '' ? ' (' . $d['provincia'] . ')' : '') : '') . (($d['cap'] ?? '') !== '' ? ' - cap ' . $d['cap'] : ''), ' -');
    $nato = trim((string)($d['luogo_nascita'] ?? ''));
    $det = ($D['durata'] ?? 'determinato') !== 'indeterminato';
    $dec = $D['decorrenza'] ?? ''; $sca = $D['scadenza'] ?? '';
    $v = [
        'azienda' => $cfg['aziendaNome'], 'azienda_dati' => $cfg['aziendaDati'], 'rappresentante' => $cfg['rappresentante'],
        'luogo' => ($D['luogo'] ?? '') ?: $cfg['luogo'], 'data' => hr_it(($D['data'] ?? '') ?: substr((string)$L['creato'], 0, 10)),
        'lavoratore' => $nome, 'sig' => $sig, 'nato_a' => $nato, 'data_nascita' => hr_it($d['data_nascita'] ?? null), 'sesso' => $d['sesso'] ?? '', 'residenza' => $res,
        'codice_fiscale' => $d['codice_fiscale'] ?? '', 'cittadinanza' => (string)($d['cittadinanza'] ?? ''), 'telefono' => $d['telefono'] ?? '', 'email' => $d['email'] ?? '',
        'ccnl' => $c ? mb_strtoupper($c['nome']) . ($c['variante'] ? ' (' . $c['variante'] . ')' : '') : '', 'ccnl_nome' => $c ? mb_strtoupper($c['nome']) : '',
        'livello' => ($D['livello'] ?? '') ?: ($lv['livello'] ?? ''), 'qualifica' => ($D['qualifica'] ?? '') ?: ($lv['qualifica'] ?? ''), 'categoria' => $D['categoria'] ?? '',
        'mansione' => ($D['mansione'] ?? '') ?: (string)($d['mansione'] ?? ''),
        'tempo' => ($D['tempo'] ?? 'pieno') === 'parziale' ? 'tempo parziale' : 'tempo pieno',
        'tipo_contratto' => 'A TEMPO ' . (($D['tempo'] ?? 'pieno') === 'parziale' ? 'PARZIALE' : 'PIENO') . ' E ' . ($det ? 'DETERMINATO' : 'INDETERMINATO'),
        'decorrenza' => hr_it($dec ?: null), 'scadenza' => hr_it($sca ?: null), 'durata_mesi' => $D['durata_mesi'] ?? '', 'validita' => hr_it(($D['validita'] ?? '') ?: null),
        'decorrenza_testo' => $dec ? 'dal ' . hr_it($dec) : (($D['decorrenza_libera'] ?? '') ?: 'con decorrenza dalla data in cui Lei dichiarerà la propria disponibilità'),
        'durata_testo' => $det ? ($sca ? ' a tempo determinato fino al ' . hr_it($sca) : (($D['durata_mesi'] ?? '') !== '' ? ' a tempo determinato per la durata di ' . $D['durata_mesi'] : ' a tempo determinato')) : ' a tempo indeterminato',
        'durata_assunzione' => $det ? 'Il contratto di lavoro si intende stipulato a tempo determinato con inizio della prestazione lavorativa il giorno ' . hr_it($dec ?: null) . ($sca ? ' e con scadenza il giorno ' . hr_it($sca) : '') . '. Ciascuna parte, pertanto, considerata la natura di contratto a tempo determinato, potrà recedere dallo stesso solo ai sensi dell\'art. 2119 c.c.. Alla scadenza del termine previsto dal contratto, il rapporto di lavoro si intenderà definitivamente risolto ad ogni effetto senza necessità di ulteriore preavviso.'
            : 'Il contratto di lavoro si intende stipulato a tempo indeterminato con inizio della prestazione lavorativa il giorno ' . hr_it($dec ?: null) . '.',
        'luogo_lavoro' => $D['luogo_lavoro'] ?? '', 'retribuzione' => $D['retribuzione'] ?? '', 'ore_settimanali' => $D['ore_settimanali'] ?? '', 'giornate' => $D['giornate'] ?? '',
        'prova' => $D['prova'] ?? '', 'esigenze' => ($D['esigenze'] ?? '') ?: 'stagionale', 'pagine' => ($D['pagine'] ?? '') ?: '3', 'note' => $D['note'] ?? '',
        'numero' => ($L['genere'] === 'proposta' ? 'P' : 'A') . '-' . $L['anno'] . '-' . str_pad((string)$L['numero'], 3, '0', STR_PAD_LEFT),
    ];
    $v['lavoratore_dati'] = "$sig $nome nato/a a $nato il {$v['data_nascita']} (sesso {$v['sesso']}) e residente in $res codice fiscale {$v['codice_fiscale']}";
    $map = []; foreach ($v as $k => $x) $map['{{' . $k . '}}'] = (string)$x;
    return $map;
}
/** Elenco dei segnaposto per l'interfaccia. */
function hr_segnaposto_elenco(): array
{
    return ['azienda', 'azienda_dati', 'rappresentante', 'luogo', 'data', 'numero', 'lavoratore', 'lavoratore_dati', 'sig', 'nato_a', 'data_nascita', 'sesso', 'residenza', 'codice_fiscale', 'cittadinanza',
        'ccnl', 'livello', 'qualifica', 'categoria', 'mansione', 'tipo_contratto', 'tempo', 'decorrenza', 'decorrenza_testo', 'scadenza', 'durata_mesi', 'durata_testo', 'durata_assunzione', 'validita',
        'luogo_lavoro', 'retribuzione', 'ore_settimanali', 'giornate', 'prova', 'esigenze', 'pagine', 'note'];
}
/**
 * Blocchi del documento: lettera (titolo, intestazione, articoli, chiusura, firme, accettazione, ricevuta) seguita dai moduli di testo.
 * $firma: ['nome' => ..., 'quando' => ..., 'file' => percorso immagine] se autorizzata.
 */
function hr_blocchi(array $L, ?array $firma, bool $conModuli): array
{
    $sp = hr_segnaposto($L); $r = fn(string $t) => strtr($t, $sp);
    $C = json_decode((string)$L['contenuto'], true) ?: [];
    $B = [];
    foreach (preg_split('/\r?\n/', trim((string)($C['titolo'] ?? ''))) as $i => $t) if (trim($t) !== '') $B[] = ['t' => 'titolo', 'x' => $r($t), 'grande' => $i === 0];
    if (trim((string)($C['intestazione'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($C['intestazione'])];
    $n = 0;
    foreach ($C['sezioni'] ?? [] as $s) {
        $tit = trim((string)($s['titolo'] ?? ''));
        if ($tit !== '') $B[] = ['t' => 'sez', 'x' => empty($s['nonum']) ? 'Art. ' . (++$n) . ') ' . $r($tit) : $r($tit)];
        if (trim((string)($s['testo'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($s['testo'])];
    }
    if (trim((string)($C['chiusura'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($C['chiusura'])];
    $B[] = ['t' => 'firme', 'tipo' => 'entrambi', 'sp' => $sp, 'firma' => $firma, 'letto' => true];
    if (trim((string)($C['accettazione'] ?? '')) !== '') { $B[] = ['t' => 'titolo', 'x' => 'PER ACCETTAZIONE', 'grande' => false]; $B[] = ['t' => 'titolo', 'x' => '(ex art. 1341 e seg. del Codice civile)', 'grande' => false, 'piccolo' => true];
        $B[] = ['t' => 'testo', 'x' => $r($C['accettazione'])]; $B[] = ['t' => 'firme', 'tipo' => 'entrambi', 'sp' => $sp, 'firma' => $firma]; }
    if (trim((string)($C['ricevuta'] ?? '')) !== '') { $B[] = ['t' => 'titolo', 'x' => 'PER RICEVUTA', 'grande' => false]; $B[] = ['t' => 'testo', 'x' => $r($C['ricevuta'])]; $B[] = ['t' => 'firme', 'tipo' => 'ricevuta', 'sp' => $sp]; }
    if ($conModuli) foreach (hr_moduli_testo($L) as $m) {
        $mc = json_decode((string)$m['contenuto'], true) ?: [];
        $B[] = ['t' => 'pagina'];
        foreach (preg_split('/\r?\n/', trim((string)($mc['titolo'] ?? $m['nome']))) as $i => $t) if (trim($t) !== '') $B[] = ['t' => 'titolo', 'x' => $r($t), 'grande' => $i === 0];
        if (trim((string)($mc['intestazione'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($mc['intestazione'])];
        foreach ($mc['sezioni'] ?? [] as $s) { if (trim((string)($s['titolo'] ?? '')) !== '') $B[] = ['t' => 'sez', 'x' => $r($s['titolo'])]; if (trim((string)($s['testo'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($s['testo'])]; }
        $fm = $mc['firme'] ?? 'lavoratore';
        if ($fm !== 'nessuna') $B[] = ['t' => 'firme', 'tipo' => $fm, 'sp' => $sp, 'firma' => $firma];
        if (trim((string)($mc['dopoFirme'] ?? '')) !== '') $B[] = ['t' => 'testo', 'x' => $r($mc['dopoFirme'])];
    }
    return $B;
}
/** Moduli della lettera di assunzione: testo (nel documento) e file (stampati a parte). */
function hr_moduli(array $L): array
{
    $ids = array_values(array_filter(array_map('intval', json_decode((string)($L['moduli'] ?? ''), true) ?: [])));
    if (!$ids) return [];
    return db()->query('SELECT * FROM str_hr_modelli WHERE genere = \'modulo\' AND azienda_id = ' . (int)$L['azienda_id'] . ' AND id IN (' . implode(',', $ids) . ') ORDER BY ordine, nome')->fetchAll();
}
function hr_modulo_file(array $m): ?array
{
    $a = db()->query("SELECT * FROM allegati WHERE tipo = 'str_hr_modello' AND ref_id = " . (int)$m['id'] . ' ORDER BY id DESC LIMIT 1')->fetch();
    if ($a) return ['path' => cartella_allegati() . '/' . $a['file'], 'nome' => $a['nome'], 'mime' => $a['mime']];
    $c = json_decode((string)$m['contenuto'], true) ?: [];
    if (!empty($c['file']) && preg_match('/^[A-Za-z0-9_.-]+$/', $c['file']) && is_file(__DIR__ . '/modelli/' . $c['file'])) return ['path' => __DIR__ . '/modelli/' . $c['file'], 'nome' => $c['file'], 'mime' => 'application/pdf'];
    return null;
}
function hr_moduli_testo(array $L): array { return array_values(array_filter(hr_moduli($L), fn($m) => !hr_modulo_file($m) && empty((json_decode((string)$m['contenuto'], true) ?: [])['file']))); }

/** Firma del datore di lavoro (immagine caricata dall'utente che ha autorizzato). */
function hr_firma(array $L): ?array
{
    if (!$L['autorizzata_da'] || !in_array($L['stato'], ['autorizzata', 'inviata', 'accettata', 'firmata', 'rifiutata'], true)) return null;
    $u = db()->prepare('SELECT id, nome FROM utenti WHERE username = ?'); $u->execute([$L['autorizzata_da']]); $u = $u->fetch();
    $f = null;
    if ($u) { $a = db()->query("SELECT file, mime FROM allegati WHERE tipo = 'str_hr_firma' AND ref_id = " . (int)$u['id'] . ' ORDER BY id DESC LIMIT 1')->fetch();
        if ($a && is_file(cartella_allegati() . '/' . $a['file'])) $f = ['path' => cartella_allegati() . '/' . $a['file'], 'mime' => $a['mime']]; }
    return ['nome' => $u['nome'] ?? $L['autorizzata_da'], 'quando' => $L['autorizzata_il'], 'file' => $f];
}

/* ---------------- HTML stampabile ---------------- */
function hr_html_riga(string $r): string
{
    $h = htmlspecialchars($r, ENT_QUOTES, 'UTF-8');
    return preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $h);
}
function hr_html(array $L, array $B, bool $bozza): string
{
    $out = '';
    foreach ($B as $b) {
        if ($b['t'] === 'pagina') { $out .= '<div class="pb"></div>'; continue; }
        if ($b['t'] === 'titolo') { $out .= '<p class="tit' . (!empty($b['grande']) ? ' g' : '') . (!empty($b['piccolo']) ? ' pic' : '') . '">' . hr_html_riga($b['x']) . '</p>'; continue; }
        if ($b['t'] === 'sez') { $out .= '<p class="sez">' . hr_html_riga($b['x']) . '</p>'; continue; }
        if ($b['t'] === 'testo') { foreach (preg_split('/\r?\n/', trim($b['x'])) as $r) { if (trim($r) === '') continue;
            if (preg_match('/^\s*[-•]\s+(.*)$/u', $r, $m)) $out .= '<p class="li">• ' . hr_html_riga($m[1]) . '</p>';
            elseif (preg_match('/^\s*::\s*(.*)$/u', $r, $m)) $out .= '<p class="c">' . hr_html_riga($m[1]) . '</p>';
            else $out .= '<p>' . hr_html_riga($r) . '</p>'; } continue; }
        if ($b['t'] === 'firme') {
            $sp = $b['sp']; $luogo = $sp['{{luogo}}'] . ', lì ' . $sp['{{data}}'];
            if ($b['tipo'] === 'ricevuta') { $out .= '<p style="margin-top:18px">' . hr_html_riga($luogo) . '</p><p style="margin-top:30px">Firma per ricevuta del lavoratore ________________________________</p>'; continue; }
            $f = $b['firma'] ?? null; $img = '';
            if ($f && $f['file']) $img = '<img src="data:' . $f['file']['mime'] . ';base64,' . base64_encode((string)file_get_contents($f['file']['path'])) . '" style="max-height:70px;max-width:220px;display:block;margin:4px 0">';
            $sx = $b['tipo'] === 'lavoratore' ? '' : '<b>' . hr_html_riga($sp['{{azienda}}']) . '</b>' . ($img ?: '<br><br><br>') . ($f ? '<small>Autorizzata da ' . hr_html_riga($f['nome']) . ($f['quando'] ? ' il ' . date('d/m/Y', strtotime($f['quando'] . ' UTC')) : '') . '</small>' : '<br>____________________________');
            $out .= '<p style="margin-top:16px">' . hr_html_riga($luogo) . '</p>' . (!empty($b['letto']) ? '<p>Letto, confermato e sottoscritto</p>' : '')
                . '<table class="fir"><tr><td>' . ($sx !== '' ? 'La Ditta<br>' . $sx : '') . '</td><td>' . ($b['tipo'] === 'ricevuta' ? '' : 'Il lavoratore<br><b>' . hr_html_riga($sp['{{lavoratore}}']) . '</b><br><br><br>____________________________') . '</td></tr></table>';
        }
    }
    $t = htmlspecialchars(($L['genere'] === 'proposta' ? 'Proposta' : 'Assunzione') . ' ' . strtr('{{numero}} {{lavoratore}}', hr_segnaposto($L)), ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $t . '</title><style>
      body{font:12.5pt/1.5 "Times New Roman",serif;max-width:800px;margin:20px auto;padding:0 18px;color:#000}p{margin:0 0 6px;text-align:justify}.tit{text-align:center;font-weight:bold;margin:2px 0}.tit.g{font-size:14pt;margin-top:10px}.tit.pic{font-weight:normal;font-style:italic}
      .sez{font-weight:bold;margin-top:12px}.li{padding-left:18px}.c{text-align:center}.fir{width:100%;margin:6px 0 18px;border-collapse:collapse}.fir td{width:50%;vertical-align:top;padding:4px}
      .pb{page-break-after:always;height:1px}.bozza{position:fixed;top:40%;left:0;right:0;text-align:center;font-size:90px;color:rgba(200,0,0,.12);transform:rotate(-25deg);pointer-events:none}
      .bar{position:sticky;top:0;background:#f3f5f6;padding:6px;border-bottom:1px solid #ccc;font:13px Arial,sans-serif;margin-bottom:10px}@media print{.bar{display:none}}</style></head><body>'
        . '<div class="bar"><button onclick="print()">Stampa / salva PDF</button></div>' . ($bozza ? '<div class="bozza">BOZZA</div>' : '') . $out . '</body></html>';
}

/* ---------------- Word ---------------- */
function hr_docx_p(string $t, array $o = []): string
{
    $pPr = '<w:spacing w:before="' . ($o['prima'] ?? 0) . '" w:after="' . ($o['dopo'] ?? 60) . '" w:line="300" w:lineRule="auto"/><w:jc w:val="' . ($o['jc'] ?? 'both') . '"/>' . (!empty($o['ind']) ? '<w:ind w:left="360"/>' : '');
    $runs = '';
    foreach (preg_split('/(\*\*.+?\*\*)/u', $t, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $pz) {
        $b = !empty($o['b']); if (preg_match('/^\*\*(.+)\*\*$/su', $pz, $m)) { $pz = $m[1]; $b = true; }
        $runs .= '<w:r><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>' . ($b ? '<w:b/><w:bCs/>' : '') . (!empty($o['i']) ? '<w:i/>' : '') . '<w:sz w:val="' . ($o['sz'] ?? 23) . '"/><w:szCs w:val="' . ($o['sz'] ?? 23) . '"/></w:rPr><w:t xml:space="preserve">' . htmlspecialchars($pz, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';
    }
    return '<w:p><w:pPr>' . $pPr . '</w:pPr>' . $runs . '</w:p>';
}
function hr_docx_img(string $rid, int $cx, int $cy): string
{
    return '<w:p><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="' . random_int(1000, 99999) . '" name="Firma"/>'
        . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:nvPicPr><pic:cNvPr id="0" name="firma"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}
/** Documento Word (modello lib/modelli/lettera_hr.docx con l'intestazione IGSA): percorso del file temporaneo. */
function hr_docx(array $B, array $intest = []): string
{
    if (!class_exists('ZipArchive')) errore("Sul server manca l'estensione PHP zip.", 500);
    $img = null; $x = '';
    foreach ($B as $b) {
        if ($b['t'] === 'pagina') { $x .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>'; continue; }
        if ($b['t'] === 'titolo') { $x .= hr_docx_p($b['x'], ['b' => empty($b['piccolo']), 'i' => !empty($b['piccolo']), 'jc' => 'center', 'sz' => !empty($b['grande']) ? 26 : 23, 'prima' => !empty($b['grande']) ? 120 : 60]); continue; }
        if ($b['t'] === 'sez') { $x .= hr_docx_p($b['x'], ['b' => true, 'prima' => 160]); continue; }
        if ($b['t'] === 'testo') { foreach (preg_split('/\r?\n/', trim($b['x'])) as $r) { if (trim($r) === '') continue;
            if (preg_match('/^\s*[-•]\s+(.*)$/u', $r, $m)) $x .= hr_docx_p('• ' . $m[1], ['ind' => true]);
            elseif (preg_match('/^\s*::\s*(.*)$/u', $r, $m)) $x .= hr_docx_p($m[1], ['jc' => 'center']);
            else $x .= hr_docx_p($r); } continue; }
        if ($b['t'] === 'firme') {
            $sp = $b['sp']; $luogo = $sp['{{luogo}}'] . ', lì ' . $sp['{{data}}'];
            if ($b['tipo'] === 'ricevuta') { $x .= hr_docx_p($luogo, ['prima' => 240]) . hr_docx_p('Firma per ricevuta del lavoratore ________________________________', ['prima' => 360]); continue; }
            $f = $b['firma'] ?? null; $sx = '';
            if ($b['tipo'] !== 'lavoratore') {
                $sx = hr_docx_p('La Ditta', ['jc' => 'left']) . hr_docx_p($sp['{{azienda}}'], ['b' => true, 'jc' => 'left']);
                if ($f && $f['file']) { $img = $f['file']; $dim = @getimagesize($f['file']['path']) ?: [400, 150]; $cx = 1900000; $cy = (int)round($cx * $dim[1] / max(1, $dim[0])); if ($cy > 900000) { $cx = (int)round($cx * 900000 / $cy); $cy = 900000; }
                    $sx .= hr_docx_img('rIdFirmaHR', $cx, $cy); }
                else $sx .= hr_docx_p('', ['dopo' => 400]) . hr_docx_p('____________________________', ['jc' => 'left']);
                if ($f) $sx .= hr_docx_p('Autorizzata da ' . $f['nome'] . ($f['quando'] ? ' il ' . date('d/m/Y', strtotime($f['quando'] . ' UTC')) : ''), ['jc' => 'left', 'sz' => 18, 'i' => true]);
            }
            $dx = hr_docx_p('Il lavoratore', ['jc' => 'left']) . hr_docx_p($sp['{{lavoratore}}'], ['b' => true, 'jc' => 'left']) . hr_docx_p('', ['dopo' => 400]) . hr_docx_p('____________________________', ['jc' => 'left']);
            $cella = fn(string $c) => '<w:tc><w:tcPr><w:tcW w:w="4800" w:type="dxa"/></w:tcPr>' . ($c !== '' ? $c : '<w:p/>') . '</w:tc>';
            $x .= hr_docx_p($luogo, ['prima' => 200]) . (!empty($b['letto']) ? hr_docx_p('Letto, confermato e sottoscritto') : '')
                . '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/><w:insideH w:val="nil"/><w:insideV w:val="nil"/></w:tblBorders></w:tblPr><w:tblGrid><w:gridCol w:w="4800"/><w:gridCol w:w="4800"/></w:tblGrid><w:tr>'
                . $cella($sx) . $cella($dx) . '</w:tr></w:tbl>' . hr_docx_p('');
        }
    }
    $mod = __DIR__ . '/modelli/lettera_hr.docx';
    if (!is_file($mod)) errore('Manca il modello Word lettera_hr.docx sul server.', 500);
    $tmp = tempnam(sys_get_temp_dir(), 'hr'); copy($mod, $tmp);
    $z = new ZipArchive(); if ($z->open($tmp) !== true) errore('Modello Word non leggibile.', 500);
    $z->addFromString('word/document.xml', str_replace('{{CORPO}}', $x, (string)$z->getFromName('word/document.xml')));
    $hx = fn(string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    foreach (['word/header1.xml'] as $hf) if (($hc = $z->getFromName($hf)) !== false)
        $z->addFromString($hf, strtr($hc, ['{{H1}}' => $hx($intest[0] ?? ''), '{{H2}}' => $hx($intest[1] ?? ''), '{{H3}}' => $hx($intest[2] ?? '')]));
    if ($img) {
        $ext = str_contains($img['mime'], 'png') ? 'png' : 'jpeg';
        $z->addFromString("word/media/firma_hr.$ext", (string)file_get_contents($img['path']));
        $rels = (string)$z->getFromName('word/_rels/document.xml.rels');
        $z->addFromString('word/_rels/document.xml.rels', str_replace('</Relationships>', '<Relationship Id="rIdFirmaHR" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/firma_hr.' . $ext . '"/></Relationships>', $rels));
        $ct = (string)$z->getFromName('[Content_Types].xml');
        if (!str_contains($ct, 'Extension="' . $ext . '"')) $z->addFromString('[Content_Types].xml', str_replace('<Default Extension="xml"', '<Default Extension="' . $ext . '" ContentType="image/' . $ext . '"/><Default Extension="xml"', $ct));
    }
    $z->close();
    return $tmp;
}
/** Intestazione del Word: titolo, azienda e numero della lettera. */
function hr_intest(array $L): array
{
    $sp = hr_segnaposto($L);
    return [$L['genere'] === 'proposta' ? 'PROPOSTA DI ASSUNZIONE' : 'LETTERA DI ASSUNZIONE', $sp['{{azienda}}'] . ' - ' . $sp['{{lavoratore}}'], 'N. ' . $sp['{{numero}}']];
}
/** Nome file della lettera. */
function hr_nome_file(array $L, string $ext): string
{
    $sp = hr_segnaposto($L);
    return ($L['genere'] === 'proposta' ? 'Proposta_assunzione_' : 'Lettera_assunzione_') . preg_replace('/[^A-Za-z0-9]+/', '_', $sp['{{lavoratore}}']) . '_' . $sp['{{numero}}'] . '.' . $ext;
}
