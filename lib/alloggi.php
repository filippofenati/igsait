<?php
/**
 * Alloggi e pernotti (v223, Strade).
 * - Alloggi aziendali (str_alloggi): di proprietà o in affitto (contratto passivo collegato), indirizzo, coordinate, posti letto, area.
 * - Assegnazioni (al_assegnazioni): chi dorme in un alloggio aziendale e per quale periodo (al = null: senza fine); sostituiscono il vecchio
 *   «alloggio» fisso del dipendente. Nascono anche dalle prenotazioni negli alloggi aziendali (prenotazione_riga_id).
 * - Strutture esterne (hotel, B&B…): fornitori con il tipo «Struttura ricettiva»; tariffe convenzionate nei listini dei fornitori.
 * - Richiesta di pernotto: documento RPN (md_teste: oggetto = zona, data = arrivo, data_fine = partenza, motivo = AQ/attuativo/ODL/cantiere o evento
 *   del calendario; righe = persone, md_righe.dipendente_id con data_inizio/data_fine e quantità = notti). Flusso «pernotti» (proposta, direzione);
 *   autorizzata = confermata, da evadere.
 * - Prenotazione: documento PRN che evade le righe della richiesta: in una struttura esterna (fornitore, prezzo per notte, ora entro cui confermare la presenza)
 *   o in un alloggio aziendale (md_teste.alloggio_id, senza prezzo: crea le assegnazioni). Le fatture del fornitore (FF) evadono le prenotazioni, per fornitore e mese.
 */
declare(strict_types=1);

const AL_TIPI = ['proprieta' => 'Di proprietà', 'affitto' => 'In affitto'];
const AL_TIPO_FORNITORE = 'Struttura ricettiva (hotel, B&B, affittacamere)';

/** v223 (schema 142): alloggi aziendali completi, assegnazioni con periodo (via dipendenti.alloggio_id), tipi RPN e PRN, campi dei documenti, fornitori con coordinate. */
function alloggi_tabelle(PDO $pdo, string $T): void
{
    if (!colonna_esiste('str_alloggi', 'tipo')) $pdo->exec("ALTER TABLE str_alloggi ADD tipo ENUM('proprieta','affitto') NOT NULL DEFAULT 'proprieta' AFTER nome, ADD contratto_id INT NULL AFTER tipo,
        ADD comune VARCHAR(100) NOT NULL DEFAULT '' AFTER indirizzo, ADD provincia CHAR(2) NOT NULL DEFAULT '' AFTER comune, ADD lat DECIMAL(10,7) NULL AFTER provincia, ADD lon DECIMAL(10,7) NULL AFTER lat, ADD area_id INT NULL AFTER posti,
        ADD KEY k_all_ctr (contratto_id), ADD KEY k_all_area (area_id), ADD CONSTRAINT fk_all_ctr FOREIGN KEY (contratto_id) REFERENCES md_teste(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_all_area FOREIGN KEY (area_id) REFERENCES aree(id) ON DELETE SET NULL, ADD CONSTRAINT ck_all_posti CHECK (posti IS NULL OR posti >= 0)");
    if (!colonna_esiste('fornitori', 'lat')) $pdo->exec('ALTER TABLE fornitori ADD lat DECIMAL(10,7) NULL AFTER provincia, ADD lon DECIMAL(10,7) NULL AFTER lat');
    $pdo->prepare('INSERT INTO tipi_fornitore (nome, ordine, attivo) SELECT ?, 70, 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tipi_fornitore WHERE nome = ?)')->execute([AL_TIPO_FORNITORE, AL_TIPO_FORNITORE]);
    $pdo->exec("CREATE TABLE IF NOT EXISTS al_assegnazioni (id INT AUTO_INCREMENT PRIMARY KEY, alloggio_id INT NOT NULL, dipendente_id INT NOT NULL, dal DATE NOT NULL, al DATE NULL,
        prenotazione_riga_id INT NULL, note VARCHAR(255) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_ala_all (alloggio_id, dal), KEY k_ala_dip (dipendente_id, dal), KEY k_ala_riga (prenotazione_riga_id),
        CONSTRAINT fk_ala_all FOREIGN KEY (alloggio_id) REFERENCES str_alloggi(id), CONSTRAINT fk_ala_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id) ON DELETE CASCADE,
        CONSTRAINT fk_ala_riga FOREIGN KEY (prenotazione_riga_id) REFERENCES md_righe(id) ON DELETE CASCADE, CONSTRAINT ck_ala_per CHECK (al IS NULL OR al >= dal)) $T");
    // il vecchio alloggio fisso del dipendente diventa un'assegnazione da oggi, senza fine; poi via la colonna (e la vista)
    if (colonna_esiste('dipendenti', 'alloggio_id')) {
        $pdo->exec("INSERT INTO al_assegnazioni (alloggio_id, dipendente_id, dal, note, creato_da) SELECT alloggio_id, id, CURDATE(), 'dall\\'anagrafica del dipendente', 'aggiornamento' FROM dipendenti WHERE alloggio_id IS NOT NULL");
        foreach ($pdo->query("SELECT constraint_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND table_name = 'dipendenti' AND column_name = 'alloggio_id' AND referenced_table_name IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $fk) $pdo->exec("ALTER TABLE dipendenti DROP FOREIGN KEY `$fk`");
        $pdo->exec('ALTER TABLE dipendenti DROP COLUMN alloggio_id');
        riorg_viste_dipendenti($pdo);
    }
    if (!colonna_esiste('md_teste', 'alloggio_id')) $pdo->exec('ALTER TABLE md_teste ADD alloggio_id INT NULL, ADD odl_id INT NULL, ADD evento_id INT NULL, ADD ora_conferma TIME NULL,
        ADD KEY fk_mdh_all (alloggio_id), ADD KEY fk_mdh_odl (odl_id), ADD KEY fk_mdh_ev (evento_id),
        ADD CONSTRAINT fk_mdh_all FOREIGN KEY (alloggio_id) REFERENCES str_alloggi(id), ADD CONSTRAINT fk_mdh_odl FOREIGN KEY (odl_id) REFERENCES str_odl(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_mdh_ev FOREIGN KEY (evento_id) REFERENCES str_eventi(id) ON DELETE SET NULL');
    if (!colonna_esiste('md_righe', 'dipendente_id')) $pdo->exec('ALTER TABLE md_righe ADD dipendente_id INT NULL, ADD KEY fk_mdr_dip (dipendente_id), ADD CONSTRAINT fk_mdr_dip FOREIGN KEY (dipendente_id) REFERENCES dipendenti(id)');
    foreach ($pdo->query('SELECT DISTINCT azienda_id FROM md_tipi')->fetchAll(PDO::FETCH_COLUMN) as $az) { rpn_tipo((int)$az); prn_tipo((int)$az); }
    $pdo->exec("UPDATE md_tipi SET evadibile_da = CONCAT(evadibile_da, IF(evadibile_da = '', '', ','), 'PRN') WHERE codice = 'FF' AND FIND_IN_SET('PRN', evadibile_da) = 0");
}
function rpn_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'RPN', 'Richiesta di pernotto', 'interno', '', '', 0, '', 41, '')")->execute([$az]);
    return md_tipo($az, 'RPN');
}
function prn_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'PRN', 'Prenotazione di alloggio', 'passivo', 'fornitore', '', 1, 'RPN', 42, '')")->execute([$az]);
    return md_tipo($az, 'PRN');
}
/** Id del tipo di fornitore «Struttura ricettiva». */
function al_tipo_fornitore(): int { return (int)db()->query('SELECT id FROM tipi_fornitore WHERE nome = ' . db()->quote(AL_TIPO_FORNITORE))->fetchColumn(); }
/** Notti tra arrivo e partenza (almeno 1). */
function al_notti(string $dal, string $al): int { return max(1, (int)(new DateTime($dal))->diff(new DateTime($al))->days); }

/**
 * Occupazione degli alloggi aziendali notte per notte (dal .. al-1): [alloggio_id => ['posti', 'notti' => [Y-m-d => [dipendenti]]]].
 * Una persona occupa un posto le notti da «dal» fino al giorno prima di «al» (al = giorno in cui lascia l'alloggio; null = senza fine).
 */
function al_occupazione(int $az, string $dal, string $al, int $escludiRiga = 0): array
{
    $o = [];
    foreach (db()->query("SELECT id, posti FROM str_alloggi WHERE azienda_id = $az") as $a) $o[(int)$a['id']] = ['posti' => $a['posti'] === null ? null : (int)$a['posti'], 'notti' => []];
    $st = db()->prepare("SELECT s.* FROM al_assegnazioni s JOIN str_alloggi a ON a.id = s.alloggio_id WHERE a.azienda_id = ? AND s.dal < ? AND (s.al IS NULL OR s.al > ?) AND (s.prenotazione_riga_id IS NULL OR s.prenotazione_riga_id <> ?)");
    $st->execute([$az, $al, $dal, $escludiRiga]);
    foreach ($st as $s) { $d = new DateTime(max($s['dal'], $dal)); $f = new DateTime($s['al'] ? min($s['al'], $al) : $al);
        for (; $d < $f; $d->modify('+1 day')) $o[(int)$s['alloggio_id']]['notti'][$d->format('Y-m-d')][] = (int)$s['dipendente_id']; }
    return $o;
}
/** Assegnazioni delle righe di una prenotazione in un alloggio aziendale (ricreate a ogni conferma; via se la prenotazione è annullata). */
function al_prenotazione_assegna(int $prn, string $chi): void
{
    $h = db()->query("SELECT * FROM md_teste WHERE id = $prn")->fetch(); if (!$h) return;
    db()->exec("DELETE s FROM al_assegnazioni s JOIN md_righe r ON r.id = s.prenotazione_riga_id WHERE r.testa_id = $prn");
    if (!$h['alloggio_id'] || in_array($h['stato'], ['bozza', 'annullato'], true)) return;
    $ins = db()->prepare("INSERT INTO al_assegnazioni (alloggio_id, dipendente_id, dal, al, prenotazione_riga_id, note, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach (db()->query("SELECT * FROM md_righe WHERE testa_id = $prn AND dipendente_id IS NOT NULL") as $r)
        $ins->execute([$h['alloggio_id'], $r['dipendente_id'], $r['data_inizio'], $r['data_fine'], $r['id'], 'PRN ' . $h['anno'] . '/' . $h['numero'], $chi]);
}
/** Alloggio aziendale attuale (oggi) di ogni dipendente: [dipendente_id => nome]. */
function al_alloggi_oggi(int $az): array
{
    return db()->query("SELECT s.dipendente_id, a.nome FROM al_assegnazioni s JOIN str_alloggi a ON a.id = s.alloggio_id WHERE a.azienda_id = $az AND s.dal <= CURDATE() AND (s.al IS NULL OR s.al > CURDATE()) ORDER BY s.dal")->fetchAll(PDO::FETCH_KEY_PAIR);
}
/** Motivo della richiesta per le stampe e gli elenchi: livello di lavoro o evento del calendario. */
function al_motivo_txt(array $h): string
{
    if ($h['evento_id']) { $e = db()->query('SELECT titolo, data FROM str_eventi WHERE id = ' . (int)$h['evento_id'])->fetch(); return $e ? 'Evento: ' . $e['titolo'] . ' del ' . date('d/m/Y', strtotime($e['data'])) : ''; }
    if ($h['cantiere_id']) return 'Cantiere ' . (string)db()->query('SELECT CONCAT(codice, \' · \', descrizione) FROM cantieri WHERE id = ' . (int)$h['cantiere_id'])->fetchColumn();
    if ($h['odl_id']) return 'ODL ' . (string)db()->query('SELECT CONCAT(codice, \' · \', descrizione) FROM str_odl WHERE id = ' . (int)$h['odl_id'])->fetchColumn();
    if ($h['att_id']) return 'Attuativo ' . (string)db()->query('SELECT CONCAT(codice, \' · \', descrizione) FROM str_attuativi WHERE id = ' . (int)$h['att_id'])->fetchColumn();
    if ($h['aq_id']) return 'Accordo quadro ' . (string)db()->query('SELECT CONCAT(codice, \' · \', descrizione) FROM str_accordi_quadro WHERE id = ' . (int)$h['aq_id'])->fetchColumn();
    return '';
}
/** Alloggio aziendale di oggi del dipendente: [id, testo con il periodo] (mappa caricata una volta per richiesta). */
function al_dip_alloggio(int $dip): array
{
    static $M = null;
    if ($M === null) { $M = []; if (tabella_esiste('al_assegnazioni')) foreach (db()->query("SELECT s.dipendente_id, a.id, a.nome, s.dal, s.al FROM al_assegnazioni s JOIN str_alloggi a ON a.id = s.alloggio_id WHERE s.dal <= CURDATE() AND (s.al IS NULL OR s.al > CURDATE()) ORDER BY s.dal") as $x)
        $M[(int)$x['dipendente_id']] = [(int)$x['id'], $x['nome'] . ' (dal ' . date('d/m/Y', strtotime($x['dal'])) . ($x['al'] ? ' al ' . date('d/m/Y', strtotime($x['al'])) : '') . ')']; }
    return $M[$dip] ?? [0, ''];
}

/* ---------------- richieste di pernotto (RPN) e prenotazioni (PRN) ---------------- */
/** Flusso «pernotti» della divisione Strade dell'azienda. */
function rpn_flusso(int $az): array { $d = divisione_di($az, 'strade'); return $d ? flusso_doc($d, 'pernotti') : []; }
/** Utente per i flussi: dal gestionale l'utente della sessione; dall'app l'utente del dipendente con il suo ruolo nello stradale. */
function al_utente_app(array $d): array
{
    if (empty($d['utente_id'])) errore('Per i pernotti dall\'app il tuo profilo deve essere collegato a un utente del gestionale: chiedi all\'amministratore.', 403);
    $div = (int)divisione_di((int)$d['azienda_id'], 'strade');
    $x = db()->query('SELECT u.id, u.username, u.ruolo g, a.ruolo FROM utenti u LEFT JOIN utenti_accessi a ON a.utente_id = u.id AND a.divisione_id = ' . $div . ' WHERE u.id = ' . (int)$d['utente_id'])->fetch();
    if (!$x) errore('Utente non trovato.', 403);
    return ['id' => (int)$x['id'], 'username' => $x['username'], 'ruolo' => $x['g'] === 'admin' ? 'admin' : (string)($x['ruolo'] ?? ''), 'sola_lettura' => 0];
}
/** Richieste di pernotto che l'utente dell'app può autorizzare adesso (per il riquadro della home). */
function al_da_autorizzare(array $d): int
{
    $az = (int)$d['azienda_id']; $t = rpn_tipo($az); $F = rpn_flusso($az); $u = al_utente_app($d); $n = 0;
    foreach (db()->query("SELECT * FROM md_teste WHERE tipo_id = {$t['id']} AND azienda_id = $az AND stato = 'in_autorizzazione'") as $h) if (flusso_doc_puo_decidere($u, $h, $F, null)) $n++;
    return $n;
}
/** Richiesta di pernotto nuova o modificata (finché è in bozza, rifiutata o in autorizzazione) e proposta al flusso. Ritorna id e stato. */
function rpn_salva(int $az, array $u, array $in): array
{
    $F = rpn_flusso($az); if (!flusso_doc_puo_proporre($u, $F)) errore('Il tuo ruolo non può chiedere pernotti (Amministrazione → Flussi autorizzativi, «Richieste di pernotto»).', 403);
    $id = (int)($in['id'] ?? 0); $t = rpn_tipo($az);
    if ($id) { $h = db()->query("SELECT * FROM md_teste WHERE id = $id AND tipo_id = {$t['id']} AND azienda_id = $az")->fetch() ?: errore('Richiesta non trovata.', 404);
        if (!in_array($h['stato'], ['bozza', 'in_autorizzazione', 'rifiutato'], true)) errore('La richiesta è già autorizzata: non si modifica.'); }
    $dal = data_iso($in['dal'] ?? '', 'arrivo') ?: errore('Indica il giorno di arrivo.'); $al = data_iso($in['al'] ?? '', 'partenza') ?: errore('Indica il giorno di partenza.');
    if ($al <= $dal) errore('La partenza deve essere dopo l\'arrivo (almeno una notte).');
    $zona = testo($in['zona'] ?? '', 300, true, 'Zona');
    $M = ['aq_id' => null, 'att_id' => null, 'odl_id' => null, 'cantiere_id' => null, 'evento_id' => null];
    foreach (['aqId' => ['aq_id', 'str_accordi_quadro'], 'attId' => ['att_id', 'str_attuativi'], 'odlId' => ['odl_id', 'str_odl'], 'cantiereId' => ['cantiere_id', 'cantieri'], 'eventoId' => ['evento_id', 'str_eventi']] as $k => [$c, $tab])
        if ($v = (int)($in[$k] ?? 0)) { if (!db()->query("SELECT 1 FROM $tab WHERE id = $v AND azienda_id = $az")->fetchColumn()) errore('Motivo della richiesta non valido.'); $M[$c] = $v; }
    if (!array_filter($M)) errore('Indica per cosa serve il pernotto: accordo quadro, attuativo, ODL o cantiere, oppure il corso o la visita del calendario.');
    $R = []; $visti = [];
    foreach ((array)($in['persone'] ?? []) as $i => $p) { $dp = (int)($p['dipendenteId'] ?? 0); if (!$dp) continue; if (isset($visti[$dp])) errore('La stessa persona è indicata due volte.'); $visti[$dp] = 1;
        $x = db()->query("SELECT CONCAT(cognome, ' ', nome) FROM dipendenti WHERE id = $dp AND azienda_id = $az")->fetchColumn(); if (!$x) errore('Persona non valida.');
        $d1 = data_iso($p['dal'] ?? '', 'arrivo') ?: $dal; $d2 = data_iso($p['al'] ?? '', 'partenza') ?: $al; if ($d2 <= $d1) errore("$x: la partenza deve essere dopo l'arrivo.");
        $R[] = ['dipendente_id' => $dp, 'descrizione' => $x, 'um' => 'notti', 'quantita' => al_notti($d1, $d2), 'data_inizio' => $d1, 'data_fine' => $d2, 'note' => testo($p['note'] ?? '', 255, false, 'Note')]; }
    if (!$R) errore('Indica le persone che devono dormire fuori.');
    $h = ['data' => $dal, 'data_fine' => $al, 'oggetto' => $zona, 'note' => testo($in['note'] ?? '', 2000, false, 'Note')] + $M;
    $la = trim(str_replace(',', '.', (string)($in['lat'] ?? ''))); $lo = trim(str_replace(',', '.', (string)($in['lon'] ?? '')));   // v238: punto della zona scritto dall'utente
    if (($la === '') !== ($lo === '')) errore('Scrivi sia la latitudine sia la longitudine (o nessuna delle due).');
    if ($la !== '' && (!is_numeric($la) || !is_numeric($lo) || abs((float)$la) > 90 || abs((float)$lo) > 180)) errore('Coordinate non valide: per esempio 44.4183 e 12.2035.');
    $h['lat'] = $la === '' ? null : round((float)$la, 7); $h['lon'] = $lo === '' ? null : round((float)$lo, 7);
    if ($id) { db()->prepare('UPDATE md_teste SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($h))) . ", stato = 'bozza', aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE id = ?")->execute(array_merge(array_values($h), [$u['username'], $id]));
        md_righe_scrivi($id, $R); }
    else $id = md_crea($az, 'RPN', $h + ['stato' => 'bozza'], $R, $u['username']);
    $n = count($R); $stato = flusso_doc_proponi($id, 'pernotti', $u, null, "richiesta di pernotto «{$zona}» ($n " . ($n === 1 ? 'persona' : 'persone') . ', dal ' . date('d/m', strtotime($dal)) . ' al ' . date('d/m', strtotime($al)) . ')');
    if ($stato === 'autorizzato') rpn_autorizzata($id, $u['username']);
    return ['id' => $id, 'stato' => db()->query("SELECT stato FROM md_teste WHERE id = $id")->fetchColumn()];
}
/** Autorizzata: diventa «confermata» (da evadere con le prenotazioni) e la control room riceve l'avviso. */
function rpn_autorizzata(int $id, string $chi): void
{
    db()->exec("UPDATE md_teste SET stato = 'bozza' WHERE id = $id"); md_conferma($id, $chi, true);
    $h = db()->query("SELECT * FROM md_teste WHERE id = $id")->fetch(); $div = (int)divisione_di((int)$h['azienda_id'], 'strade');
    $P = permessi_div($div); $dest = [];
    foreach (db()->query("SELECT a.utente_id, a.ruolo FROM utenti_accessi a JOIN utenti u ON u.id = a.utente_id WHERE a.divisione_id = $div AND u.attivo = 1") as $x) if (($P[$x['ruolo']]['alloggi'] ?? 'N') === 'M') $dest[] = (int)$x['utente_id'];
    $ins = db()->prepare('INSERT INTO notifiche (utente_id, ts, azienda_id, divisione_id, link, testo) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
    foreach (array_unique($dest) as $x) $ins->execute([$x, $h['azienda_id'], $div, '#stralloggi/' . $id, mb_substr("Richiesta di pernotto autorizzata, da prenotare: «{$h['oggetto']}» dal " . date('d/m', strtotime($h['data'])) . ' al ' . date('d/m', strtotime($h['data_fine'])) . '.', 0, 500)]);
}
/** Decisione della direzione sulla richiesta. */
function rpn_decidi(int $az, array $u, int $id, string $azione, string $nota): string
{
    $t = rpn_tipo($az); $h = db()->query("SELECT * FROM md_teste WHERE id = $id AND tipo_id = {$t['id']} AND azienda_id = $az")->fetch() ?: errore('Richiesta non trovata.', 404);
    if (!in_array($azione, ['approva', 'rifiuta'], true)) errore('Azione non valida.');
    $st = flusso_doc_decidi($id, 'pernotti', $u, $azione, $nota, null, "richiesta di pernotto «{$h['oggetto']}»");
    if ($st === 'autorizzato') rpn_autorizzata($id, $u['username']);
    return $st;
}
/** Richiesta per il browser e l'app: testata, motivo, persone con quanto già prenotato, prenotazioni che la evadono, chi può decidere. */
function rpn_json(int $id, array $u): array
{
    $h = db()->query("SELECT h.*, (SELECT utente FROM md_approvazioni a WHERE a.testa_id = h.id AND a.azione = 'proponi' ORDER BY a.id DESC LIMIT 1) prop FROM md_teste h WHERE h.id = $id")->fetch();
    $F = rpn_flusso((int)$h['azienda_id']); $p = flusso_doc_passo($h, $F, null);
    $R = db()->query("SELECT r.*, (SELECT COALESCE(SUM(f.quantita), 0) FROM md_righe f JOIN md_teste x ON x.id = f.testa_id WHERE f.origine_riga_id = r.id AND x.stato NOT IN ('bozza', 'annullato')) pren FROM md_righe r WHERE r.testa_id = $id ORDER BY r.ordine")->fetchAll();
    $P = db()->query("SELECT DISTINCT x.id FROM md_righe r JOIN md_righe f ON f.origine_riga_id = r.id JOIN md_teste x ON x.id = f.testa_id WHERE r.testa_id = $id AND x.stato <> 'annullato'")->fetchAll(PDO::FETCH_COLUMN);
    $S = flusso_doc_storico([$id]);
    return ['id' => $id, 'numero' => 'RPN ' . $h['anno'] . '/' . $h['numero'], 'stato' => $h['stato'], 'zona' => $h['oggetto'], 'dal' => $h['data'], 'al' => $h['data_fine'], 'note' => $h['note'] ?? '',
        'lat' => $h['lat'] === null ? null : (float)$h['lat'], 'lon' => $h['lon'] === null ? null : (float)$h['lon'],
        'aqId' => (int)($h['aq_id'] ?? 0), 'attId' => (int)($h['att_id'] ?? 0), 'odlId' => (int)($h['odl_id'] ?? 0), 'cantiereId' => (int)($h['cantiere_id'] ?? 0), 'eventoId' => (int)($h['evento_id'] ?? 0), 'motivo' => al_motivo_txt($h),
        'propostaDa' => $h['prop'] ?? $h['creato_da'], 'creato' => $h['creato'], 'passo' => $p['nome'] ?? '', 'puoDecidere' => $p && flusso_doc_puo_decidere($u, $h, $F, null) ? 1 : 0,
        'storico' => $S[$id]['eventi'] ?? [],
        'persone' => array_map(fn($r) => ['rigaId' => (int)$r['id'], 'dipendenteId' => (int)$r['dipendente_id'], 'nome' => $r['descrizione'], 'dal' => $r['data_inizio'], 'al' => $r['data_fine'], 'notti' => (int)$r['quantita'],
            'prenotate' => (int)$r['pren'], 'note' => $r['note']], $R),
        'prenotazioni' => array_map('prn_json', array_map('intval', $P))];
}
/** Prenotazione per il browser e l'app. */
function prn_json(int $id): array
{
    $h = db()->query("SELECT h.*, f.ragione_sociale fn, f.indirizzo fi, f.citta fc, f.telefono ft, f.lat flat, f.lon flon, a.nome an, a.indirizzo ai, a.comune ac, a.lat alat, a.lon alon FROM md_teste h LEFT JOIN fornitori f ON f.id = h.fornitore_id LEFT JOIN str_alloggi a ON a.id = h.alloggio_id WHERE h.id = $id")->fetch();
    $R = db()->query("SELECT r.*, (SELECT CONCAT(t.codice, ' ', x.anno, '/', x.numero) FROM md_righe f JOIN md_teste x ON x.id = f.testa_id JOIN md_tipi t ON t.id = x.tipo_id WHERE f.origine_riga_id = r.id AND x.stato <> 'annullato' LIMIT 1) ff FROM md_righe r WHERE r.testa_id = $id ORDER BY r.ordine")->fetchAll();
    $ali = (bool)$h['alloggio_id'];
    return ['id' => $id, 'numero' => 'PRN ' . $h['anno'] . '/' . $h['numero'], 'stato' => $h['stato'], 'aziendale' => $ali ? 1 : 0, 'fornitoreId' => (int)($h['fornitore_id'] ?? 0), 'alloggioId' => (int)($h['alloggio_id'] ?? 0),
        'struttura' => $ali ? $h['an'] : ($h['fn'] ?? ''), 'indirizzo' => $ali ? trim($h['ai'] . ' ' . $h['ac']) : trim(($h['fi'] ?? '') . ' ' . ($h['fc'] ?? '')), 'telefono' => $ali ? '' : ($h['ft'] ?? ''),
        'lat' => $ali ? ($h['alat'] === null ? null : (float)$h['alat']) : ($h['flat'] === null ? null : (float)$h['flat']), 'lon' => $ali ? ($h['alon'] === null ? null : (float)$h['alon']) : ($h['flon'] === null ? null : (float)$h['flon']),
        'riferimento' => $h['riferimento'], 'oraConferma' => $h['ora_conferma'] ? substr($h['ora_conferma'], 0, 5) : '', 'note' => $h['note'] ?? '', 'totale' => (float)$h['totale'], 'creato' => $h['creato'], 'creatoDa' => $h['creato_da'],
        'righe' => array_map(fn($r) => ['id' => (int)$r['id'], 'dipendenteId' => (int)$r['dipendente_id'], 'nome' => $r['descrizione'], 'dal' => $r['data_inizio'], 'al' => $r['data_fine'], 'notti' => (int)$r['quantita'],
            'prezzo' => $r['prezzo'] === null ? null : (float)$r['prezzo'], 'iva' => $r['iva'] === null ? null : (float)$r['iva'], 'importo' => $r['importo'] === null ? null : (float)$r['importo'], 'fattura' => $r['ff'] ?? ''], $R)];
}
/**
 * Prenotazione che evade righe della richiesta: struttura esterna (fornitore, prezzo a notte IVA esclusa, IVA, ora entro cui confermare la presenza) o alloggio aziendale
 * (controllo dei posti notte per notte, assegnazioni). Voci di spesa e centri di costo: Project (VdS, centro di costo, conto) e analitica (voce; centro = la persona).
 */
function prn_crea(int $az, array $u, array $in): int
{
    $rpn = (int)($in['richiestaId'] ?? 0); $t = rpn_tipo($az); $h = db()->query("SELECT * FROM md_teste WHERE id = $rpn AND tipo_id = {$t['id']} AND azienda_id = $az")->fetch() ?: errore('Richiesta non trovata.', 404);
    if (!in_array($h['stato'], ['confermato', 'parziale'], true)) errore('La richiesta non è autorizzata o è già tutta prenotata.');
    $for = (int)($in['fornitoreId'] ?? 0) ?: null; $all = (int)($in['alloggioId'] ?? 0) ?: null; if (!$for === !$all) errore('Scegli la struttura: un hotel (fornitore) oppure un alloggio aziendale.');
    if ($for) della_azienda('fornitori', $for, 'Struttura'); if ($all) { $a = db()->query("SELECT * FROM str_alloggi WHERE id = $all AND azienda_id = $az")->fetch() ?: errore('Alloggio non valido.'); }
    $chk = fn($tab, $v, $lab) => ($v = (int)$v) ? (db()->query("SELECT 1 FROM $tab WHERE id = $v AND azienda_id = $az")->fetchColumn() ? $v : errore("$lab non valido.")) : null;
    $vdsP = $chk('voci_spesa', $in['voceSpesaId'] ?? 0, 'VdS di Project'); $cdcP = $chk('centri_costo', $in['centroCostoId'] ?? 0, 'Centro di costo di Project'); $pdc = $chk('pdc', $in['pdcId'] ?? 0, 'Conto');
    $adiv = an_div_doc($az, null); $anv = (int)($in['anVdsId'] ?? 0) ?: null; if ($anv && !db()->query("SELECT 1 FROM an_vds WHERE id = $anv AND divisione_id = " . (int)$adiv)->fetchColumn()) errore('Voce dell\'analitica non valida.');
    $RR = db()->query("SELECT * FROM md_righe WHERE testa_id = $rpn")->fetchAll(PDO::FETCH_UNIQUE); $R = [];
    foreach ((array)($in['righe'] ?? []) as $x) { $rid = (int)($x['rigaId'] ?? 0); $r = $RR[$rid] ?? errore('Persona non della richiesta.');
        $d1 = data_iso($x['dal'] ?? '', 'arrivo') ?: $r['data_inizio']; $d2 = data_iso($x['al'] ?? '', 'partenza') ?: $r['data_fine']; if ($d2 <= $d1) errore("{$r['descrizione']}: la partenza deve essere dopo l'arrivo.");
        $gia = (float)db()->query("SELECT COALESCE(SUM(f.quantita), 0) FROM md_righe f JOIN md_teste z ON z.id = f.testa_id WHERE f.origine_riga_id = $rid AND z.stato NOT IN ('bozza', 'annullato')")->fetchColumn();
        $n = al_notti($d1, $d2); if ($gia + $n > (float)$r['quantita'] + 0.001 && empty($in['oltre'])) errore("{$r['descrizione']}: le notti prenotate superano quelle richieste (" . (int)$r['quantita'] . ').');
        $pz = $all ? null : ns_num($x['prezzo'] ?? null, 'Prezzo a notte', 10000, 2); if (!$all && $pz === null) errore("{$r['descrizione']}: indica il prezzo a notte.");
        $R[] = ['dipendente_id' => (int)$r['dipendente_id'], 'descrizione' => $r['descrizione'], 'um' => 'notti', 'quantita' => $n, 'prezzo' => $pz, 'iva' => $all ? null : (float)($x['iva'] ?? 10), 'data_inizio' => $d1, 'data_fine' => $d2,
            'origine_riga_id' => $rid, 'cantiere_id' => $h['cantiere_id'], 'voce_spesa_id' => $vdsP, 'centro_costo_id' => $cdcP, 'pdc_id' => $pdc, 'an_vds_id' => $anv,
            'an_cdc_id' => $adiv ? an_cdc_fonte($az, $adiv, 'dipendente', (int)$r['dipendente_id'], $u['username']) : null, 'note' => testo($x['note'] ?? '', 255, false, 'Note')]; }
    if (!$R) errore('Scegli le persone da prenotare.');
    if ($all && $a['posti'] !== null) {   // posti liberi notte per notte
        $min = min(array_column($R, 'data_inizio')); $max = max(array_column($R, 'data_fine')); $O = al_occupazione($az, $min, $max)[$all]['notti'] ?? [];
        for ($d = new DateTime($min); $d < new DateTime($max); $d->modify('+1 day')) { $k = $d->format('Y-m-d'); $n = count($O[$k] ?? []) + count(array_filter($R, fn($r) => $r['data_inizio'] <= $k && $r['data_fine'] > $k));
            if ($n > (int)$a['posti']) errore("{$a['nome']}: la notte del " . $d->format('d/m') . " servono $n posti ma ce ne sono " . (int)$a['posti'] . '.'); }
    }
    $ora = trim((string)($in['oraConferma'] ?? '')); if ($for && !preg_match('/^\d{1,2}:\d{2}$/', $ora)) errore('Indica l\'ora entro cui gli ospiti confermano la presenza in hotel.');
    $id = md_crea($az, 'PRN', ['data' => pr_oggi(), 'fornitore_id' => $for, 'riferimento' => testo($in['riferimento'] ?? '', 80, false, 'Codice di prenotazione'), 'oggetto' => $h['oggetto'], 'cantiere_id' => $h['cantiere_id'],
        'aq_id' => $h['aq_id'], 'att_id' => $h['att_id'], 'odl_id' => $h['odl_id'], 'evento_id' => $h['evento_id'], 'alloggio_id' => $all, 'ora_conferma' => $for ? $ora . ':00' : null,
        'note' => testo($in['note'] ?? '', 2000, false, 'Note'), 'stato' => 'confermato'], $R, $u['username']);
    al_prenotazione_assegna($id, $u['username']);
    return $id;
}
/** Ricerca per i campi delle richieste (gestionale e app): [id, nome]. */
function al_cerca(int $az, string $cosa, string $q): array
{
    if (mb_strlen($q) < 2 && $cosa !== 'eventi') return [];
    $l = "%$q%"; $o = [];
    $sql = ['persone' => ["SELECT id, CONCAT(cognome, ' ', nome) n FROM v_dipendenti_strade WHERE azienda_id = ? AND stato = 'in_forza' AND CONCAT(cognome, ' ', nome) LIKE ? ORDER BY cognome, nome LIMIT 20", 1],
        'aq' => ["SELECT id, CONCAT(codice, ' · ', descrizione) n FROM str_accordi_quadro WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'att' => ["SELECT id, CONCAT(codice, ' · ', descrizione) n FROM str_attuativi WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'odl' => ["SELECT id, CONCAT(codice, ' · ', descrizione) n FROM str_odl WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY codice DESC LIMIT 15", 3],
        'cantieri' => ["SELECT id, CONCAT(codice, ' · ', descrizione) n FROM v_cantieri_strade WHERE azienda_id = ? AND (codice LIKE ? OR descrizione LIKE ? OR codice_committente LIKE ?) ORDER BY attivo DESC, codice DESC LIMIT 15", 3],
        'eventi' => ["SELECT id, CONCAT(DATE_FORMAT(data, '%d/%m/%Y'), ' · ', titolo, IF(luogo <> '', CONCAT(' · ', luogo), '')) n FROM str_eventi WHERE azienda_id = ? AND ambito = 'personale' AND stato <> 'annullato' AND data >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND (titolo LIKE ? OR luogo LIKE ?) ORDER BY data LIMIT 20", 2]][$cosa] ?? null;
    if (!$sql) return [];
    $st = db()->prepare($sql[0]); $st->execute(array_merge([$az], array_fill(0, $sql[1], $l)));
    foreach ($st as $x) $o[] = ['id' => (int)$x['id'], 'nome' => $x['n']];
    return $o;
}
