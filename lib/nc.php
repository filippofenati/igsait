<?php
/* ================= non conformità dei fornitori e valutazione (v304) — P05-I01 «anomalie» =================
 * - La NC nasce dal ricevimento (DDT registrato con riserva o respinto) o a mano (servizi, subappalti, ritardi, documenti, fatture).
 * - Gli acquisti scelgono il caso della P05: anomalia non sussiste (notifica a back office e amministrazione, si chiude), riconosciuta dal fornitore
 *   (PEC che formalizza l'accordo e le misure), non riconosciuta (PEC di contestazione con reso e nota di credito; notifica anche all'SGI; fattura da respingere).
 * - PEC dal modello o con la bozza dell'IA (punto «nc_pec», solo su pulsante); parte solo con «Invia» dalla casella PEC aziendale.
 * - Misure: nella tabella unica delle azioni correttive (origine «fornitore»); il reso crea il documento RF (reso a fornitore) con i movimenti.
 * - Valutazione: indicatori dai dati (consegne, NC, ritardi sulla data prevista dell'ordine, tracciabilità chiesta al fornitore), pesi e soglie nei
 *   parametri generali; la qualifica la decide l'ufficio acquisti (storico in forn_qualifiche). «Non qualificato»: avviso con motivo all'ordine.
 */
defined('PREVISTO') or exit;

const NC_TIPI = ['merce' => 'Merce non conforme', 'servizio' => 'Servizio o lavorazione non conforme', 'ritardo' => 'Ritardo di consegna', 'documenti' => 'Documenti mancanti o non conformi', 'fattura' => 'Fattura non conforme', 'altro' => 'Altro'];
const NC_CASI = ['non_sussiste' => 'L\'anomalia non sussiste', 'riconosciuta' => 'Riconosciuta dal fornitore', 'contestata' => 'Non riconosciuta: contestata'];
const NC_STATI = ['aperta' => 'aperta', 'comunicata' => 'comunicata al fornitore', 'chiusa' => 'chiusa'];
const NC_MISURE = ['reso' => 'Reso al fornitore', 'sostituzione' => 'Sostituzione della merce', 'nota_credito' => 'Nota di credito', 'sconto' => 'Sconto', 'altro' => 'Altra misura'];
const NC_QUALIFICHE = ['qualificato' => 'qualificato', 'osservazione' => 'sotto osservazione', 'non_qualificato' => 'non qualificato'];

function nc_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS nc_fornitori (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, anno SMALLINT NOT NULL, numero INT NOT NULL, fornitore_id INT NOT NULL,
        origine ENUM('ricevimento','manuale') NOT NULL DEFAULT 'manuale', arrivo_id INT NULL, md_id INT NULL, tipo ENUM('merce','servizio','ritardo','documenti','fattura','altro') NOT NULL DEFAULT 'merce',
        data DATE NOT NULL, descrizione TEXT NOT NULL, stato ENUM('aperta','comunicata','chiusa') NOT NULL DEFAULT 'aperta',
        caso ENUM('non_sussiste','riconosciuta','contestata') NULL, caso_nota TEXT NULL, caso_il DATETIME NULL, caso_da VARCHAR(60) NOT NULL DEFAULT '', pec_id INT NULL, comunicata_nota VARCHAR(1000) NOT NULL DEFAULT '',
        chiusa_il DATETIME NULL, chiusa_da VARCHAR(60) NOT NULL DEFAULT '', chiusa_nota VARCHAR(1000) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_nc_num (azienda_id, anno, numero), UNIQUE KEY uk_nc_arr (arrivo_id), KEY k_nc_forn (fornitore_id, data), KEY k_nc_stato (azienda_id, stato),
        CONSTRAINT fk_nc_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_nc_f FOREIGN KEY (fornitore_id) REFERENCES fornitori(id),
        CONSTRAINT fk_nc_arr FOREIGN KEY (arrivo_id) REFERENCES mag_arrivi(id), CONSTRAINT fk_nc_md FOREIGN KEY (md_id) REFERENCES md_teste(id) ON DELETE SET NULL) $T");
    if (!colonna_esiste('azioni_correttive', 'nc_id')) $pdo->exec('ALTER TABLE azioni_correttive ADD nc_id INT NULL, ADD md_id INT NULL, ADD KEY k_ac_nc (nc_id),
        ADD CONSTRAINT fk_ac_nc FOREIGN KEY (nc_id) REFERENCES nc_fornitori(id) ON DELETE CASCADE, ADD CONSTRAINT fk_ac_md FOREIGN KEY (md_id) REFERENCES md_teste(id) ON DELETE SET NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS forn_qualifiche (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, fornitore_id INT NOT NULL, qualifica ENUM('qualificato','osservazione','non_qualificato') NOT NULL,
        motivo VARCHAR(1000) NOT NULL DEFAULT '', punteggio DECIMAL(5,1) NULL, classe CHAR(1) NULL, periodo VARCHAR(40) NOT NULL DEFAULT '', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        KEY k_fq_f (fornitore_id, id), CONSTRAINT fk_fq_az FOREIGN KEY (azienda_id) REFERENCES aziende(id), CONSTRAINT fk_fq_f FOREIGN KEY (fornitore_id) REFERENCES fornitori(id)) $T");
}
function nc_attivo(): bool { static $x = null; return $x ??= tabella_esiste('nc_fornitori'); }
function nc_numero(array $n): string { return sprintf('NC %d/%d', $n['anno'], $n['numero']); }

/** Nuova NC (dal ricevimento o a mano). */
function nc_crea(int $az, string $chi, array $c): int
{
    $anno = (int)substr($c['data'], 0, 4);
    $num = (int)db()->query("SELECT COALESCE(MAX(numero), 0) + 1 FROM nc_fornitori WHERE azienda_id = $az AND anno = $anno FOR UPDATE")->fetchColumn();
    db()->prepare('INSERT INTO nc_fornitori (azienda_id, anno, numero, fornitore_id, origine, arrivo_id, md_id, tipo, data, descrizione, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
        ->execute([$az, $anno, $num, $c['fornitore_id'], $c['origine'], $c['arrivo_id'] ?? null, $c['md_id'] ?? null, $c['tipo'], $c['data'], $c['descrizione'], $chi]);
    return (int)db()->lastInsertId();
}
function nc_get(int $id): array { $n = db()->query("SELECT * FROM nc_fornitori WHERE id = $id AND azienda_id = " . AZ())->fetch(); if (!$n) errore('Non conformità non trovata.', 404); return $n; }
function nc_puo(array $u): bool { return puo($u, 'acq_ricevimento', 'M'); }
function nc_vede(array $u): bool { return puo($u, 'acq_ricevimento') || puo($u, 'str_magazzino') || puo($u, 'str_documenti') || puo($u, 'sgi_nc') || puo($u, 'amm_nc'); }

/** Testo della NC per PEC e IA: fornitore, documenti, righe, anomalia, misure. */
function nc_dati_testo(array $n): array
{
    $az = (int)$n['azienda_id']; $f = db()->query('SELECT * FROM fornitori WHERE id = ' . (int)$n['fornitore_id'])->fetch();
    $a = $n['arrivo_id'] ? db()->query('SELECT * FROM mag_arrivi WHERE id = ' . (int)$n['arrivo_id'])->fetch() : null;
    $mdId = $a && $a['md_id'] ? (int)$a['md_id'] : (int)($n['md_id'] ?? 0); $D = $mdId ? md_json($mdId) : null;
    $of = $a && $a['of_id'] ? (string)db()->query("SELECT CONCAT(anno, '/', numero, ' del ', DATE_FORMAT(data, '%d/%m/%Y')) FROM md_teste WHERE id = " . (int)$a['of_id'])->fetchColumn() : '';
    $righe = $D ? array_map(fn($r) => '- ' . ($r['articolo'] ?: $r['descrizione']) . ': ' . rtrim(rtrim(number_format($r['quantita'], 3, ',', ''), '0'), ',') . ' ' . $r['um'] . ($r['lottoCodice'] ? ' (codice ' . $r['lottoCodice'] . ')' : ''), $D['righe']) : [];
    $M = array_map(fn($m) => '- ' . (NC_MISURE[$m['tipo']] ?? $m['tipo']) . ($m['descrizione'] !== '' ? ': ' . $m['descrizione'] : ''), db()->query("SELECT tipo, descrizione FROM azioni_correttive WHERE nc_id = " . (int)$n['id'] . ' ORDER BY id')->fetchAll());
    $doc = $D ? ($D['tipo'] === 'DF' ? "DDT n. {$D['riferimento']}" . ($D['dataRif'] ? ' del ' . date('d/m/Y', strtotime($D['dataRif'])) : '') : $D['numero']) : '';
    return ['fornitore' => (string)$f['ragione_sociale'], 'pec' => (string)$f['pec'], 'documento' => $doc, 'ordine' => $of, 'righe' => $righe, 'misure' => $M,
        'anomalia' => $n['descrizione'], 'caso' => $n['caso'], 'casoNota' => (string)$n['caso_nota'], 'nc' => nc_numero($n), 'data' => date('d/m/Y', strtotime($n['data'])), 'azienda' => nome_azienda($az)];
}
/** PEC dal modello (P05): riconosciuta = formalizza l'accordo; contestata = contesta, chiede reso e nota di credito. */
function nc_pec_modello(array $n): array
{
    $d = nc_dati_testo($n); $rif = trim(($d['documento'] ? $d['documento'] : 'fornitura') . ($d['ordine'] ? ", nostro ordine n. {$d['ordine']}" : ''));
    $righe = $d['righe'] ? "\n\nMateriale interessato:\n" . implode("\n", $d['righe']) : ''; $mis = $d['misure'] ? "\n\n" . implode("\n", $d['misure']) : '';
    if ($n['caso'] === 'contestata') return ['oggetto' => "Contestazione fornitura — $rif — {$d['nc']}",
        'testo' => "Spett.le {$d['fornitore']},\n\ncon la presente contestiamo formalmente la fornitura di cui in oggetto ($rif) per la seguente non conformità rilevata al ricevimento il {$d['data']}:\n\n{$d['anomalia']}{$righe}\n\nVi chiediamo pertanto il ritiro della merce non conforme (reso) e l'emissione della relativa nota di credito." . ($mis ? "\n\nMisure richieste:$mis" : '') . "\n\nIn assenza di riscontro, eventuali fatture relative alla fornitura contestata non saranno accettate.\n\nDistinti saluti\n\n{$d['azienda']}\nUfficio acquisti"];
    return ['oggetto' => "Non conformità fornitura — $rif — {$d['nc']}",
        'testo' => "Spett.le {$d['fornitore']},\n\nfacendo seguito agli accordi intercorsi, formalizziamo con la presente quanto concordato in merito alla non conformità rilevata il {$d['data']} sulla fornitura di cui in oggetto ($rif):\n\n{$d['anomalia']}{$righe}" . ($mis ? "\n\nMisure correttive concordate:$mis" : '') . ($d['casoNota'] !== '' ? "\n\nNote: {$d['casoNota']}" : '') . "\n\nVi chiediamo di riportare il riferimento {$d['nc']} nei documenti relativi (reso, nota di credito).\n\nDistinti saluti\n\n{$d['azienda']}\nUfficio acquisti"];
}
const NC_IA_SYSTEM = "Scrivi una PEC formale in italiano dell'ufficio acquisti di un'impresa stradale a un fornitore, per una non conformità di fornitura, secondo il caso indicato: "
    . "«riconosciuta» = formalizza quanto concordato con il fornitore e le misure correttive (reso, nota di credito, ecc.); «contestata» = contesta la fornitura, chiede il reso e la nota di credito e avvisa che le fatture relative non saranno accettate. "
    . "Usa SOLO i fatti, i numeri, le date e i nomi dei DATI: non aggiungere quantità, date, importi, norme o accordi che non ci sono. Tono cortese e fermo, frasi brevi. "
    . 'Rispondi SOLO con JSON: {"oggetto":"","testo":""}';
function nc_ia(array $u, array $n): array
{
    $d = nc_dati_testo($n); $dati = "CASO: " . (NC_CASI[$n['caso']] ?? '') . "\nNC: {$d['nc']} del {$d['data']}\nFORNITORE: {$d['fornitore']}\nDOCUMENTO: {$d['documento']}\nORDINE: {$d['ordine']}\nANOMALIA: {$d['anomalia']}\n"
        . ($d['righe'] ? "MATERIALE:\n" . implode("\n", $d['righe']) . "\n" : '') . ($d['misure'] ? "MISURE:\n" . implode("\n", $d['misure']) . "\n" : '') . ($d['casoNota'] !== '' ? "NOTE DEGLI ACQUISTI: {$d['casoNota']}\n" : '') . "MITTENTE: {$d['azienda']}, ufficio acquisti";
    $r = ia_chiama($u, (int)$n['azienda_id'], 'nc_pec', nc_numero($n), NC_IA_SYSTEM, [['type' => 'text', 'text' => "DATI:\n$dati"]], false, 2500);
    $j = ia_json($r['testo']); if (!$j || trim((string)($j['testo'] ?? '')) === '') errore('La risposta dell\'IA non si legge: usa il modello.');
    return ['oggetto' => mb_substr(trim((string)($j['oggetto'] ?? '')), 0, 300), 'testo' => trim((string)$j['testo']), 'nonNeiDati' => ia_non_nei_dati((string)$j['testo'], $dati), 'uso' => $r['uso']];
}
/** Avvisi del caso scelto (P05): back office e amministrazione sempre; SGI per la contestata. */
function nc_avvisa(array $n, string $testo): int
{
    $az = (int)$n['azienda_id']; $l = '#strnc/' . $n['id']; $k = 0;
    $k += ric_notifica($az, 'str_documenti', $testo, $l); $k += ric_notifica($az, 'amm_nc', $testo, $l);
    if ($n['caso'] === 'contestata') $k += ric_notifica($az, 'sgi_nc', $testo, $l);
    return $k;
}
/** Reso al fornitore (documento RF) dalle righe del DDT ricevuto: scarica il magazzino (o il cantiere) verso il fornitore. */
function nc_reso(array $u, array $n, array $righe): int
{
    $az = (int)$n['azienda_id']; md_inizializza($az, $u['username']);
    $a = $n['arrivo_id'] ? db()->query('SELECT * FROM mag_arrivi WHERE id = ' . (int)$n['arrivo_id'])->fetch() : null;
    if (!$a || !$a['md_id']) errore('Il reso si crea dalla NC di un DDT ricevuto e caricato.');
    $D = md_json((int)$a['md_id']); $X = [];
    foreach ($D['righe'] as $r) { $q = (float)($righe[(string)$r['id']] ?? 0); if ($q <= 0) continue; if ($q > $r['quantita'] + 0.0005) errore('Il reso non può superare la quantità ricevuta (' . ($r['articolo'] ?: $r['descrizione']) . ').');
        $X[] = ['articolo_id' => $r['articoloId'] ?: null, 'descrizione' => $r['articoloId'] ? '' : $r['descrizione'], 'um' => $r['um'], 'quantita' => $q, 'note' => nc_numero($n), 'lotto_codice' => $r['lottoCodice'] ?? ''] + ($a['luogo_tipo'] === 'cantiere' ? ['cantiere_id' => (int)$a['cantiere_id']] : []); }
    if (!$X) errore('Indica le quantità da rendere.');
    $cant = $a['luogo_tipo'] === 'cantiere'; $cc = md_causale_cod($az, $cant ? 'RESO_FORN_K' : 'RESO_FORN') ?: errore('Manca la causale del reso al fornitore.');
    $h = ['data' => pr_oggi(), 'causale_id' => (int)$cc['id'], 'fornitore_id' => (int)$n['fornitore_id'], 'riferimento' => nc_numero($n), 'stato' => 'bozza', 'note' => nc_numero($n) . ': ' . mb_substr($n['descrizione'], 0, 300)]
        + ($cant ? ['orig_tipo' => 'cantiere', 'orig_id' => (int)$a['cantiere_id'], 'cantiere_id' => (int)$a['cantiere_id']] : ['orig_tipo' => 'magazzino', 'orig_id' => (int)$a['magazzino_id']]);
    bar_righe_lotti($az, $X, (int)$cc['id'], (int)$n['fornitore_id'], true, $u['username']);
    $id = md_crea($az, 'RF', $h, $X, $u['username']); md_conferma($id, $u['username']);
    return $id;
}
/** Avviso per le fatture del fornitore collegate a DDT con NC non chiusa. */
function nc_avviso_fattura(array $origini): string
{
    if (!nc_attivo() || !$origini) return '';
    $ids = implode(',', array_map('intval', $origini));
    $L = db()->query("SELECT n.* FROM nc_fornitori n LEFT JOIN mag_arrivi a ON a.id = n.arrivo_id WHERE n.stato <> 'chiusa' AND (a.md_id IN ($ids) OR n.md_id IN ($ids))")->fetchAll();
    return implode(' ', array_map(fn($n) => nc_numero($n) . ($n['caso'] === 'contestata' ? ' contestata: la fattura relativa va respinta.' : ($n['caso'] === 'riconosciuta' ? ' riconosciuta dal fornitore: attendere reso o nota di credito.' : ' in verifica dagli acquisti.')), $L));
}

/** Valutazione dei fornitori nel periodo (parametri generali). */
function forn_valutazione(int $az): array
{
    $P = fn($k) => (int)param_strade($az, $k); $mesi = $P('val_mesi'); $dal = date('Y-m-d', strtotime("-$mesi months")); $tol = $P('val_tolleranza');
    $C = []; $Q = fn($sql) => db()->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    $cons = $Q("SELECT h.fornitore_id, COUNT(*) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = $az AND t.codice = 'DF' AND h.stato <> 'annullato' AND h.data >= '$dal' AND h.fornitore_id IS NOT NULL GROUP BY h.fornitore_id");
    $nc = nc_attivo() ? $Q("SELECT fornitore_id, COUNT(*) FROM nc_fornitori WHERE azienda_id = $az AND data >= '$dal' AND COALESCE(caso, '') <> 'non_sussiste' GROUP BY fornitore_id") : [];
    $rit = $Q("SELECT h.fornitore_id, COUNT(DISTINCT h.id) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id JOIN md_righe r ON r.testa_id = h.id JOIN md_righe o ON o.id = r.origine_riga_id JOIN md_teste ho ON ho.id = o.testa_id
        WHERE h.azienda_id = $az AND t.codice = 'DF' AND h.stato <> 'annullato' AND h.data >= '$dal' AND ho.data_consegna IS NOT NULL AND COALESCE(h.data_rif, h.data) > DATE_ADD(ho.data_consegna, INTERVAL $tol DAY) GROUP BY h.fornitore_id");
    $tr = bar_attivo() ? $Q("SELECT h.fornitore_id, COUNT(DISTINCT h.id) FROM mag_lotti l JOIN md_righe r ON r.id = l.md_riga_id JOIN md_teste h ON h.id = r.testa_id WHERE h.azienda_id = $az AND h.data >= '$dal' AND l.richiesta_doc_il IS NOT NULL GROUP BY h.fornitore_id") : [];
    $QL = []; foreach (db()->query("SELECT q.* FROM forn_qualifiche q JOIN (SELECT fornitore_id, MAX(id) m FROM forn_qualifiche WHERE azienda_id = $az GROUP BY fornitore_id) x ON x.m = q.id") as $q) $QL[(int)$q['fornitore_id']] = $q;
    $ids = array_unique(array_merge(array_keys($cons), array_keys($nc), array_keys($QL))); if (!$ids) return ['periodo' => $dal, 'mesi' => $mesi, 'fornitori' => []];
    $N = db()->query('SELECT id, ragione_sociale FROM fornitori WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(PDO::FETCH_KEY_PAIR);
    $o = [];
    foreach ($ids as $f) { $f = (int)$f; $c = (int)($cons[$f] ?? 0); $q = fn($x) => $c ? min(1, $x / $c) : 0;
        $p = $c >= $P('val_min_consegne') ? max(0, min(100, round(100 - $P('val_peso_nc') * $q((int)($nc[$f] ?? 0)) - $P('val_peso_ritardi') * $q((int)($rit[$f] ?? 0)) - $P('val_peso_tracc') * $q((int)($tr[$f] ?? 0)), 1))) : null;
        $cl = $p === null ? null : ($p >= $P('val_soglia_a') ? 'A' : ($p >= $P('val_soglia_b') ? 'B' : 'C')); $ql = $QL[$f] ?? null;
        $o[] = ['id' => $f, 'nome' => (string)($N[$f] ?? ''), 'consegne' => $c, 'nc' => (int)($nc[$f] ?? 0), 'ritardi' => (int)($rit[$f] ?? 0), 'tracciabilita' => (int)($tr[$f] ?? 0), 'punteggio' => $p, 'classe' => $cl,
            'qualifica' => $ql ? $ql['qualifica'] : '', 'qualificaIl' => $ql['creato'] ?? null, 'qualificaDa' => $ql['creato_da'] ?? '', 'motivo' => $ql['motivo'] ?? ''];
    }
    usort($o, fn($a, $b) => [$a['punteggio'] === null, $a['punteggio'] ?? 0, $a['nome']] <=> [$b['punteggio'] === null, $b['punteggio'] ?? 0, $b['nome']]);
    return ['periodo' => $dal, 'mesi' => $mesi, 'fornitori' => $o];
}
/** Qualifica attuale del fornitore ('' se mai decisa). */
function forn_qualifica(int $f): string { return nc_attivo() ? (string)db()->query("SELECT qualifica FROM forn_qualifiche WHERE fornitore_id = $f ORDER BY id DESC LIMIT 1")->fetchColumn() : ''; }

function nc_json(array $u, array $n): array
{
    $az = (int)$n['azienda_id']; $a = $n['arrivo_id'] ? db()->query('SELECT a.*, CONCAT(t.codice, \' \', h.anno, \'/\', h.numero) md FROM mag_arrivi a LEFT JOIN md_teste h ON h.id = a.md_id LEFT JOIN md_tipi t ON t.id = h.tipo_id WHERE a.id = ' . (int)$n['arrivo_id'])->fetch() : null;
    $md = $n['md_id'] ? db()->query("SELECT CONCAT(t.codice, ' ', h.anno, '/', h.numero) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.id = " . (int)$n['md_id'])->fetchColumn() : '';
    $M = array_map(fn($m) => ['id' => (int)$m['id'], 'tipo' => $m['tipo'], 'tipoNome' => NC_MISURE[$m['tipo']] ?? $m['tipo'], 'descrizione' => $m['descrizione'], 'scadenza' => $m['scadenza'], 'stato' => $m['stato'], 'esito' => (string)$m['esito'],
        'mdId' => (int)($m['md_id'] ?? 0), 'md' => (string)($m['mdn'] ?? ''), 'chiuso' => $m['chiuso'], 'chiusoDa' => $m['chiuso_da']],
        db()->query("SELECT c.*, CONCAT(t.codice, ' ', h.anno, '/', h.numero) mdn FROM azioni_correttive c LEFT JOIN md_teste h ON h.id = c.md_id LEFT JOIN md_tipi t ON t.id = h.tipo_id WHERE c.nc_id = " . (int)$n['id'] . ' ORDER BY c.id')->fetchAll());
    $pec = $n['pec_id'] ? db()->query('SELECT id, anno, numero, consegna, data FROM pec_messaggi WHERE id = ' . (int)$n['pec_id'])->fetch() : null;
    $f = db()->query('SELECT ragione_sociale, pec FROM fornitori WHERE id = ' . (int)$n['fornitore_id'])->fetch();
    $righeArr = $a && $a['md_id'] ? array_map(fn($r) => ['id' => $r['id'], 'nome' => $r['articolo'] ?: $r['descrizione'], 'quantita' => $r['quantita'], 'um' => $r['um'], 'lotto' => $r['lottoCodice'] ?? ''], md_json((int)$a['md_id'])['righe']) : [];
    return ['id' => (int)$n['id'], 'numero' => nc_numero($n), 'fornitoreId' => (int)$n['fornitore_id'], 'fornitore' => (string)$f['ragione_sociale'], 'fornitorePec' => (string)$f['pec'], 'qualifica' => forn_qualifica((int)$n['fornitore_id']),
        'origine' => $n['origine'], 'arrivoId' => (int)($n['arrivo_id'] ?? 0), 'arrivoMdId' => (int)($a['md_id'] ?? 0), 'arrivoMd' => (string)($a['md'] ?? ''), 'arrivoEsito' => $a['esito'] ?? null, 'mdId' => (int)($n['md_id'] ?? 0), 'md' => (string)$md,
        'tipo' => $n['tipo'], 'data' => $n['data'], 'descrizione' => $n['descrizione'], 'stato' => $n['stato'], 'caso' => $n['caso'], 'casoNota' => (string)$n['caso_nota'], 'casoIl' => $n['caso_il'], 'casoDa' => $n['caso_da'],
        'pec' => $pec ? ['id' => (int)$pec['id'], 'numero' => 'U ' . $pec['anno'] . '/' . $pec['numero'], 'consegna' => $pec['consegna'], 'data' => $pec['data']] : null, 'comunicataNota' => $n['comunicata_nota'],
        'chiusaIl' => $n['chiusa_il'], 'chiusaDa' => $n['chiusa_da'], 'chiusaNota' => $n['chiusa_nota'], 'creato' => $n['creato'], 'creatoDa' => $n['creato_da'], 'misure' => $M, 'righeDdt' => $righeArr,
        'fatturaDaRespingere' => $n['caso'] === 'contestata' && $n['stato'] !== 'chiusa' ? 1 : 0, 'modifica' => nc_puo($u) && $n['stato'] !== 'chiusa' ? 1 : 0, 'iaAttiva' => ia_attivo('nc_pec') ? 1 : 0];
}

function nc_api(string $a): void
{
    $az = AZ();
    switch ($a) {
        case 'nc_elenco':
            $u = str_richiedi(); if (!nc_vede($u)) errore('Non hai accesso alle non conformità.', 403); $f = (string)($_GET['filtro'] ?? 'aperte');
            $W = ["n.azienda_id = $az"]; $W[] = match ($f) { 'aperte' => "n.stato <> 'chiusa'", 'chiuse' => "n.stato = 'chiusa'", default => '1' };
            if ($fo = (int)($_GET['fornitore'] ?? 0)) $W[] = "n.fornitore_id = $fo";
            $L = db()->query('SELECT n.*, f.ragione_sociale fn, (SELECT COUNT(*) FROM azioni_correttive c WHERE c.nc_id = n.id AND c.stato = \'aperta\') ma FROM nc_fornitori n JOIN fornitori f ON f.id = n.fornitore_id WHERE ' . implode(' AND ', $W) . ' ORDER BY n.anno DESC, n.numero DESC LIMIT 500')->fetchAll();
            $org = db()->query("SELECT n.id, n.nome FROM org_nodi n JOIN org_schemi s ON s.id = n.schema_id WHERE s.azienda_id = $az AND n.tipo = 'ufficio' ORDER BY n.nome")->fetchAll();
            json_out(['nc' => array_map(fn($n) => ['id' => (int)$n['id'], 'numero' => nc_numero($n), 'data' => $n['data'], 'fornitore' => $n['fn'], 'fornitoreId' => (int)$n['fornitore_id'], 'tipo' => NC_TIPI[$n['tipo']] ?? $n['tipo'],
                'descrizione' => mb_substr($n['descrizione'], 0, 160), 'stato' => $n['stato'], 'caso' => $n['caso'], 'origine' => $n['origine'], 'misureAperte' => (int)$n['ma']], $L),
                'tipi' => NC_TIPI, 'casi' => NC_CASI, 'stati' => NC_STATI, 'misure' => NC_MISURE, 'qualifiche' => NC_QUALIFICHE, 'modifica' => nc_puo($u) ? 1 : 0, 'uffici' => $org,
                'fornitori' => db()->query("SELECT id, ragione_sociale nome FROM fornitori WHERE azienda_id = $az AND attivo = 1 ORDER BY ragione_sociale")->fetchAll()]);
        case 'nc_dati':
            $u = str_richiedi(); if (!nc_vede($u)) errore('Non hai accesso.', 403); json_out(['nc' => nc_json($u, nc_get((int)($_GET['id'] ?? 0)))]);
        case 'nc_documenti':   // documenti del fornitore da collegare a una NC a mano
            $u = str_richiedi(); $fo = (int)($_GET['fornitore'] ?? 0); della_azienda('fornitori', $fo, 'Fornitore');
            json_out(['documenti' => db()->query("SELECT h.id, CONCAT(t.codice, ' ', h.anno, '/', h.numero, IF(h.riferimento <> '', CONCAT(' (rif. ', h.riferimento, ')'), ''), ' del ', DATE_FORMAT(h.data, '%d/%m/%Y')) nome FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id
                WHERE h.azienda_id = $az AND h.fornitore_id = $fo AND (t.codice IN ('OF', 'DF', 'FF', 'CP') OR (t.fiscale <> '' AND t.ciclo = 'passivo')) AND h.stato <> 'annullato' ORDER BY h.data DESC, h.id DESC LIMIT 80")->fetchAll()]);
        case 'nc_nuova':
            $u = str_richiedi(); if (!nc_puo($u) && !puo($u, 'str_magazzino', 'M')) errore('Non hai i permessi.', 403); $in = input();
            $f = (int)($in['fornitoreId'] ?? 0); della_azienda('fornitori', $f, 'Fornitore'); $md = (int)($in['mdId'] ?? 0) ?: null; if ($md) della_azienda('md_teste', $md, 'Documento');
            $tp = array_key_exists($in['tipo'] ?? '', NC_TIPI) ? $in['tipo'] : errore('Scegli il tipo.');
            $pdo = db(); $pdo->beginTransaction(); $id = nc_crea($az, $u['username'], ['fornitore_id' => $f, 'origine' => 'manuale', 'md_id' => $md, 'tipo' => $tp, 'data' => data_iso($in['data'] ?? '', 'data') ?: pr_oggi(), 'descrizione' => testo($in['descrizione'] ?? '', 4000, true, 'Descrizione')]);
            $n = nc_get($id); ric_notifica($az, 'acq_ricevimento', 'Nuova ' . nc_numero($n) . ' del fornitore ' . db()->query("SELECT ragione_sociale FROM fornitori WHERE id = $f")->fetchColumn() . ': ' . mb_substr($n['descrizione'], 0, 200), "#strnc/$id");
            $pdo->commit(); registra('nc_nuova', nc_numero($n)); json_out(['id' => $id]);
        case 'nc_caso':   // il caso della P05 deciso dagli acquisti
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $n = nc_get((int)($in['id'] ?? 0)); if ($n['stato'] === 'chiusa') errore('La NC è chiusa.');
            $c = array_key_exists($in['caso'] ?? '', NC_CASI) ? $in['caso'] : errore('Scegli il caso.'); $nota = testo($in['nota'] ?? '', 4000, $c === 'non_sussiste', 'Nota');
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('UPDATE nc_fornitori SET caso = ?, caso_nota = ?, caso_il = UTC_TIMESTAMP(), caso_da = ? WHERE id = ?')->execute([$c, $nota, $u['username'], $n['id']]); $n = nc_get((int)$n['id']); $k = 0;
            if ($c === 'non_sussiste') {   // P05: comunicazione a BOC e amministrazione, DDT e fattura accettabili; la NC si chiude
                $pdo->prepare("UPDATE nc_fornitori SET stato = 'chiusa', chiusa_il = UTC_TIMESTAMP(), chiusa_da = ?, chiusa_nota = ? WHERE id = ?")->execute([$u['username'], 'L\'anomalia non sussiste: ' . $nota, $n['id']]);
                if ($n['arrivo_id']) $pdo->prepare('UPDATE mag_arrivi SET riserva_chiusa_il = UTC_TIMESTAMP(), riserva_chiusa_da = ?, riserva_nota = ? WHERE id = ? AND riserva_chiusa_il IS NULL')->execute([$u['username'], nc_numero($n) . ': l\'anomalia non sussiste', $n['arrivo_id']]);
                $d = nc_dati_testo($n); $k = nc_avvisa($n, nc_numero($n) . " ({$d['fornitore']}" . ($d['documento'] ? ", {$d['documento']}" : '') . "): l'anomalia non sussiste, il DDT e la fattura sono accettabili. $nota"); }
            $pdo->commit(); registra('nc_caso', nc_numero($n) . " $c"); json_out(['ok' => true, 'notifiche' => $k, 'nc' => nc_json($u, nc_get((int)$n['id']))]);
        case 'nc_pec_bozza':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $n = nc_get((int)($in['id'] ?? 0)); if (!in_array($n['caso'], ['riconosciuta', 'contestata'], true)) errore('Scegli prima il caso (riconosciuta o contestata).');
            json_out(!empty($in['ia']) ? nc_ia($u, $n) : nc_pec_modello($n));
        case 'nc_pec_invia': case 'nc_comunicata':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $n = nc_get((int)($in['id'] ?? 0)); if (!in_array($n['caso'], ['riconosciuta', 'contestata'], true) || $n['stato'] !== 'aperta') errore('La NC non è da comunicare.');
            $pid = null; $nota = '';
            if ($a === 'nc_pec_invia') {
                $coll = [['tipo' => 'fornitore', 'id' => (int)$n['fornitore_id']]]; $ar = $n['arrivo_id'] ? db()->query('SELECT md_id FROM mag_arrivi WHERE id = ' . (int)$n['arrivo_id'])->fetchColumn() : null;
                foreach (array_filter([$ar, $n['md_id']]) as $m) $coll[] = ['tipo' => 'documento', 'id' => (int)$m];
                $pid = pec_invia($az, $u, ['a' => $in['a'] ?? '', 'cc' => $in['cc'] ?? '', 'oggetto' => $in['oggetto'] ?? '', 'testo' => $in['testo'] ?? '', 'ufficioId' => (int)($in['ufficioId'] ?? 0), 'collegamenti' => $coll, 'note' => nc_numero($n)], []);
            } else $nota = testo($in['nota'] ?? '', 1000, true, 'Come è stata comunicata');
            db()->prepare("UPDATE nc_fornitori SET stato = 'comunicata', pec_id = ?, comunicata_nota = ? WHERE id = ?")->execute([$pid, $nota, $n['id']]); $n = nc_get((int)$n['id']); $d = nc_dati_testo($n);
            $k = nc_avvisa($n, nc_numero($n) . " ({$d['fornitore']}" . ($d['documento'] ? ", {$d['documento']}" : '') . '): ' . ($n['caso'] === 'contestata' ? 'fornitura CONTESTATA, eventuali fatture relative vanno respinte e contestate.' : 'anomalia riconosciuta dal fornitore, misure: ' . (implode('; ', array_map(fn($x) => ltrim($x, '- '), $d['misure'])) ?: 'vedi la NC') . '.'));
            registra($a, nc_numero($n) . ($pid ? " PEC $pid" : '')); json_out(['ok' => true, 'notifiche' => $k, 'nc' => nc_json($u, $n)]);
        case 'nc_misura_salva':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $n = nc_get((int)($in['ncId'] ?? 0)); if ($n['stato'] === 'chiusa') errore('La NC è chiusa.');
            $tp = array_key_exists($in['tipo'] ?? '', NC_MISURE) ? $in['tipo'] : errore('Scegli la misura.'); $id = (int)($in['id'] ?? 0);
            $v = [$tp, testo($in['descrizione'] ?? '', 2000, false, 'Descrizione'), data_iso($in['scadenza'] ?? '', 'scadenza')];
            if ($id) { $st = db()->prepare("UPDATE azioni_correttive SET tipo = ?, descrizione = ?, scadenza = ? WHERE id = ? AND nc_id = ? AND stato = 'aperta'"); $st->execute(array_merge($v, [$id, $n['id']])); }
            else db()->prepare("INSERT INTO azioni_correttive (azienda_id, origine, nc_id, tipo, descrizione, scadenza, stato, creato, creato_da) VALUES (?, 'fornitore', ?, ?, ?, ?, 'aperta', UTC_TIMESTAMP(), ?)")->execute(array_merge([$az, $n['id']], $v, [$u['username']]));
            json_out(['ok' => true, 'nc' => nc_json($u, $n)]);
        case 'nc_misura_chiudi':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $m = db()->query('SELECT * FROM azioni_correttive WHERE id = ' . (int)($in['id'] ?? 0) . " AND origine = 'fornitore'")->fetch(); if (!$m) errore('Misura non trovata.');
            $n = nc_get((int)$m['nc_id']); if ($m['stato'] !== 'aperta') errore('La misura è già chiusa.');
            db()->prepare("UPDATE azioni_correttive SET stato = 'chiusa', esito = ?, chiuso = UTC_TIMESTAMP(), chiuso_da = ? WHERE id = ?")->execute([testo($in['esito'] ?? '', 2000, true, 'Riscontro'), $u['username'], $m['id']]);
            json_out(['ok' => true, 'nc' => nc_json($u, $n)]);
        case 'nc_misura_elimina':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $m = db()->query('SELECT * FROM azioni_correttive WHERE id = ' . (int)($in['id'] ?? 0) . " AND origine = 'fornitore' AND stato = 'aperta' AND md_id IS NULL")->fetch(); if (!$m) errore('Si toglie solo una misura aperta senza documento.');
            $n = nc_get((int)$m['nc_id']); db()->exec('DELETE FROM azioni_correttive WHERE id = ' . (int)$m['id']); json_out(['ok' => true, 'nc' => nc_json($u, $n)]);
        case 'nc_reso':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $m = db()->query('SELECT * FROM azioni_correttive WHERE id = ' . (int)($in['misuraId'] ?? 0) . " AND origine = 'fornitore' AND tipo = 'reso'")->fetch(); if (!$m) errore('Misura di reso non trovata.');
            if ($m['md_id']) errore('Il documento di reso è già stato creato.'); $n = nc_get((int)$m['nc_id']);
            $pdo = db(); $pdo->beginTransaction(); $rf = nc_reso($u, $n, (array)($in['righe'] ?? [])); $pdo->prepare('UPDATE azioni_correttive SET md_id = ? WHERE id = ?')->execute([$rf, $m['id']]); $pdo->commit();
            registra('nc_reso', nc_numero($n) . " RF $rf"); json_out(['ok' => true, 'mdId' => $rf, 'nc' => nc_json($u, $n)]);
        case 'nc_chiudi':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $n = nc_get((int)($in['id'] ?? 0)); if ($n['stato'] === 'chiusa') errore('La NC è già chiusa.');
            if (!$n['caso']) errore('Scegli prima il caso della P05.'); if ($n['stato'] !== 'comunicata') errore('Prima comunica la NC al fornitore (PEC).');
            if ((int)db()->query("SELECT COUNT(*) FROM azioni_correttive WHERE nc_id = {$n['id']} AND stato = 'aperta'")->fetchColumn()) errore('Ci sono misure ancora aperte: chiudile con il riscontro.');
            $nota = testo($in['nota'] ?? '', 1000, true, 'Nota di chiusura'); $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare("UPDATE nc_fornitori SET stato = 'chiusa', chiusa_il = UTC_TIMESTAMP(), chiusa_da = ?, chiusa_nota = ? WHERE id = ?")->execute([$u['username'], $nota, $n['id']]);
            if ($n['arrivo_id']) $pdo->prepare('UPDATE mag_arrivi SET riserva_chiusa_il = UTC_TIMESTAMP(), riserva_chiusa_da = ?, riserva_nota = ? WHERE id = ? AND riserva_chiusa_il IS NULL')->execute([$u['username'], nc_numero($n) . ' chiusa: ' . $nota, $n['arrivo_id']]);
            $k = nc_avvisa(nc_get((int)$n['id']), nc_numero($n) . ' chiusa: ' . $nota); $pdo->commit();
            registra('nc_chiudi', nc_numero($n)); json_out(['ok' => true, 'notifiche' => $k, 'nc' => nc_json($u, nc_get((int)$n['id']))]);
        case 'forn_valutazione':
            $u = str_richiedi(); if (!nc_vede($u)) errore('Non hai accesso.', 403); json_out(forn_valutazione($az) + ['qualifiche' => NC_QUALIFICHE, 'modifica' => nc_puo($u) ? 1 : 0]);
        case 'forn_qualifica':
            $u = str_richiedi('acq_ricevimento', 'M'); $in = input(); $f = (int)($in['fornitoreId'] ?? 0); della_azienda('fornitori', $f, 'Fornitore');
            $q = array_key_exists($in['qualifica'] ?? '', NC_QUALIFICHE) ? $in['qualifica'] : errore('Scegli la qualifica.'); $V = forn_valutazione($az); $x = array_values(array_filter($V['fornitori'], fn($r) => $r['id'] === $f))[0] ?? null;
            db()->prepare('INSERT INTO forn_qualifiche (azienda_id, fornitore_id, qualifica, motivo, punteggio, classe, periodo, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)')
                ->execute([$az, $f, $q, testo($in['motivo'] ?? '', 1000, $q !== 'qualificato', 'Motivo'), $x['punteggio'] ?? null, $x['classe'] ?? null, 'dal ' . date('d/m/Y', strtotime($V['periodo'])), $u['username']]);
            registra('forn_qualifica', "fornitore $f $q"); json_out(['ok' => true]);
    }
}
