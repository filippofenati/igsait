<?php
/**
 * Documentazione aziendale per il sistema di gestione per la qualità (v201, rifatta in v202 secondo la UNI EN ISO 9001:2015 per processi),
 * costruita ogni volta dai dati, dalla configurazione e dal codice del programma, senza intelligenza artificiale.
 * - MQ Manuale: contesto, leadership e organizzazione, pianificazione, supporto, attività operative (mappa dei processi), valutazione, miglioramento.
 * - PR-01…PR-18 Procedure (lib/docaz_proc.php): scopo, campo di applicazione, riferimenti, responsabilità (matrice dai permessi dei ruoli),
 *   modalità operative, stati, autorizzazioni (flussi), registrazioni, modelli e moduli, indicatori calcolati, note.
 * - Allegati: A sistema informativo (hosting, linguaggi, moduli, database, rilasci e regole di sviluppo da GitHub), B registro dei trattamenti
 *   (art. 30 GDPR, lib/docaz_priv.php), C misure di sicurezza (art. 32), D bozza di informativa.
 * Le parti che non si ricavano dai dati (politica, contesto, obiettivi, eccezioni…) sono testi modificabili (tabella docaz_testi) con un testo proposto.
 * Ogni documento ha la sua revisione (tabella docaz_revisioni): quando il contenuto non variabile cambia (configurazione, testi) nasce una nuova revisione
 * con le sezioni cambiate; numeri, conteggi e versioni del programma sono «variabili» e non fanno cambiare revisione.
 */
declare(strict_types=1);

require_once __DIR__ . '/docaz_proc.php';
require_once __DIR__ . '/docaz_priv.php';
require_once __DIR__ . '/docaz_io.php';

/** v127: testi modificabili e revisioni dei documenti. */
function docaz_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS docaz_testi (azienda_id INT NOT NULL, chiave VARCHAR(60) NOT NULL, testo MEDIUMTEXT NOT NULL,
        creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '', aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        PRIMARY KEY (azienda_id, chiave), CONSTRAINT fk_dat_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS docaz_revisioni (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NOT NULL, documento VARCHAR(10) NOT NULL, numero SMALLINT NOT NULL,
        data DATETIME NOT NULL, impronta CHAR(40) NOT NULL, sezioni MEDIUMTEXT NOT NULL, descrizione VARCHAR(2000) NOT NULL DEFAULT '',
        creato DATETIME NULL DEFAULT CURRENT_TIMESTAMP, creato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_darev (azienda_id, documento, numero), CONSTRAINT fk_darev_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE) $T");
}

/* ---------- blocchi ---------- */
function da_p(string $t): array { return ['t' => 'p', 'testo' => $t]; }
function da_ul(array $L): array { return ['t' => 'ul', 'voci' => array_values($L)]; }
function da_ol(array $L): array { return ['t' => 'ol', 'voci' => array_values($L)]; }
function da_tab(array $int, array $righe, bool $vol = false): array { return ['t' => 'tab', 'int' => $int, 'righe' => array_values($righe)] + ($vol ? ['vol' => 1] : []); }
function da_h(string $t): array { return ['t' => 'h', 'testo' => $t]; }
function da_v(array $b): array { return $b + ['vol' => 1]; }   // blocco variabile: non conta per la revisione
/** Testo modificabile: valore salvato o testo proposto. */
function da_txt(int $az, string $k): array
{
    static $T = [];
    if (!isset($T[$az])) { $T[$az] = []; foreach (db()->query("SELECT chiave, testo, aggiornato, aggiornato_da FROM docaz_testi WHERE azienda_id = $az") as $r) $T[$az][$r['chiave']] = $r; }
    $d = DOCAZ_TESTI[$k] ?? (str_starts_with($k, 'pr_') || str_starts_with($k, 'io_') ? ['Note ed eccezioni', 'Nessuna eccezione: la procedura si applica come descritta.']
        : (preg_match('/^tr_[a-z0-9]+_(finalita|destinatari|conservazione)$/', $k, $m) ? [['finalita' => 'Finalità', 'destinatari' => 'Destinatari', 'conservazione' => 'Tempi di conservazione'][$m[1]], ''] : [$k, '']));
    $s = $T[$az][$k] ?? null;
    return ['t' => 'txt', 'chiave' => $k, 'titolo' => $d[0], 'testo' => docaz_sost($az, $s ? (string)$s['testo'] : $d[1]), 'proposto' => $s ? 0 : 1,
        'aggiornato' => $s['aggiornato'] ?? '', 'aggiornato_da' => $s['aggiornato_da'] ?? ''];
}
/** Segnaposto nei testi: {azienda}. */
function docaz_sost(int $az, string $t): string { return str_replace('{azienda}', docaz_azienda($az), $t); }
function docaz_azienda(int $az): string { static $c = []; return $c[$az] ??= (string)db()->query("SELECT nome FROM aziende WHERE id = $az")->fetchColumn(); }
function docaz_d(?string $d): string { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function docaz_mese(int $m): string { return MESI_IT[$m] ?? (string)$m; }
/** Numero da una query (null se la query non è possibile su questo database). */
function docaz_n(string $q): ?float { try { $v = db()->query($q)->fetchColumn(); return $v === null || $v === false ? NAN : (float)$v; } catch (Throwable $e) { error_log('docaz: ' . $e->getMessage()); return null; } }
function docaz_righe(string $q): array { try { return db()->query($q)->fetchAll(); } catch (Throwable $e) { error_log('docaz: ' . $e->getMessage()); return []; } }
/** null = non calcolabile su questo database, NAN = nessun dato nel periodo. */
function docaz_fmt(?float $n, int $dec = 0, string $suf = ''): string { return $n === null ? 'non disponibile' : (is_nan($n) ? 'nessun dato' : number_format($n, $dec, ',', '.') . $suf); }
/** Divisioni attive dell'azienda. */
function docaz_divisioni(int $az): array { static $c = []; return $c[$az] ??= db()->query("SELECT id, nome, codice FROM divisioni WHERE azienda_id = $az AND attivo = 1 ORDER BY ordine, nome")->fetchAll(); }

/** Testi modificabili: chiave => [titolo, testo proposto]. Le procedure aggiungono «pr_XX_note». */
const DOCAZ_TESTI = [
    'mq_scopo' => ['Scopo e campo di applicazione del manuale', "Il presente manuale descrive il sistema di gestione per la qualità di {azienda}: l'organizzazione, i processi, le responsabilità e le modalità con cui l'azienda pianifica, esegue, controlla e migliora le proprie attività.\nSi applica a tutte le attività dell'azienda descritte nel capitolo «Contesto dell'organizzazione» e a tutte le sedi, aree e cantieri.\nIl manuale e le procedure sono generati dal programma gestionale aziendale a partire dalla configurazione in uso (ruoli, permessi, flussi autorizzativi, tipi di documento, modelli): ciò che è descritto corrisponde a come il programma fa lavorare l'azienda."],
    'mq_esclusioni' => ['Requisiti non applicabili', "Nessun requisito della norma è escluso, salvo quanto indicato qui.\n- Progettazione e sviluppo di prodotti (punto 8.3): da valutare; l'azienda progetta i servizi e i piani di lavoro dei cantieri (offerte, programmazione, schemi segnaletici) ma non progetta prodotti."],
    'mq_contesto' => ['Contesto dell\'organizzazione', "{azienda} opera nei servizi di facility management (pulizie civili e industriali, servizi integrati) e nei lavori e servizi su strade e autostrade (manutenzione, segnaletica e cantierizzazioni), per committenti pubblici e privati.\nFattori esterni rilevanti: normativa sugli appalti pubblici e privati, sicurezza nei cantieri stradali, disponibilità di personale qualificato, condizioni meteo, requisiti dei committenti (accordi quadro, ordini di lavoro).\nFattori interni rilevanti: competenze del personale, disponibilità di mezzi e attrezzature, sistema informativo unico per tutte le divisioni."],
    'mq_parti' => ['Parti interessate e loro requisiti', "- Committenti e clienti: rispetto dei contratti e degli ordini, qualità e puntualità del servizio, sicurezza, documentazione.\n- Dipendenti: sicurezza, formazione, rispetto del contratto di lavoro, comunicazione chiara.\n- Fornitori e subappaltatori: ordini chiari, pagamenti puntuali.\n- Enti di controllo (ispettorato del lavoro, ASL, Garante privacy, Agenzia delle Dogane per le accise sul gasolio): rispetto degli obblighi di legge.\n- Collettività e utenti della strada: sicurezza dei cantieri e riduzione dei disagi."],
    'mq_politica' => ['Politica per la qualità', "La direzione di {azienda} si impegna a:\n- soddisfare i requisiti dei clienti e quelli di legge;\n- garantire la sicurezza dei lavoratori e degli utenti della strada;\n- organizzare il lavoro con regole chiare, registrate e verificabili, sostenute dal sistema informativo aziendale;\n- formare e coinvolgere il personale;\n- misurare i risultati con indicatori e migliorare in modo continuo.\nLa politica è comunicata al personale, anche tramite l'app aziendale, e riesaminata almeno una volta l'anno nel riesame della direzione."],
    'mq_rischi' => ['Rischi e opportunità', "- Rischio: personale senza formazione o idoneità valida in cantiere. Azione: il programma blocca o segnala nella programmazione delle squadre chi ha documenti scaduti.\n- Rischio: mezzi non idonei. Azione: anomalie con mezzo fermo che bloccano la programmazione; scadenze dei documenti dei mezzi.\n- Rischio: acquisti non autorizzati. Azione: flusso autorizzativo delle RdA con soglie.\n- Rischio: perdita di dati. Azione: copie cifrate del database e controllo di integrità.\n- Opportunità: dati di cantiere completi (ore, GPS, prestazioni) per migliorare offerte e controllo dei costi."],
    'mq_obiettivi' => ['Obiettivi per la qualità', "Gli obiettivi dell'anno sono fissati nel riesame della direzione, con responsabile, scadenza e indicatore di riferimento (capitolo «Valutazione delle prestazioni»). Esempi:\n- ridurre il tempo medio di risoluzione delle segnalazioni dei clienti;\n- nessun dipendente in cantiere con formazione o idoneità scaduta;\n- ridurre il tempo medio di autorizzazione delle richieste d'acquisto."],
    'mq_riesame' => ['Riesame della direzione', "La direzione riesamina il sistema almeno una volta l'anno, sulla base degli indicatori di questo manuale, delle segnalazioni e dei reclami, degli esiti degli audit, delle nomine in scadenza e delle modifiche organizzative. Il verbale del riesame si archivia nella gestione documentale."],
    'mq_audit' => ['Audit interni', "Gli audit interni si pianificano ogni anno in modo da coprire tutti i processi. I rapporti di audit e le azioni conseguenti si archiviano nella gestione documentale; le non conformità rilevate si registrano come segnalazioni di tipo «Non conformità del servizio» (procedura PR-13)."],
    'mq_miglioramento' => ['Miglioramento', "Le non conformità, i reclami e le segnalazioni sono gestiti con la procedura PR-13: per ognuna si registrano causa e azione correttiva. Le azioni di miglioramento nascono dal riesame della direzione, dagli audit e dalle proposte del personale."],
    'all_dpo' => ['Contatti per la privacy', "Per esercitare i diritti o per informazioni sul trattamento dei dati personali: scrivere all'indirizzo email indicato dall'azienda per la privacy."],
    'priv_breach' => ['Gestione delle violazioni dei dati personali (data breach)', "1. Chi rileva una possibile violazione (perdita, accesso non autorizzato, furto di un telefono con l'app, invio di dati alla persona sbagliata) avvisa subito il titolare.\n2. Il titolare, con chi gestisce il sistema informativo, valuta natura, dati e persone coinvolte e adotta le misure per limitare i danni (revoca del telefono dall'ufficio, cambio delle password, disattivazione dell'utente).\n3. Se la violazione presenta un rischio per i diritti delle persone, il titolare la notifica al Garante entro 72 ore dalla conoscenza (art. 33 GDPR); se il rischio è elevato informa anche le persone interessate (art. 34).\n4. Ogni violazione, anche non notificata, si registra nel registro delle violazioni (gestione documentale) con fatti, effetti e misure adottate."],
    'ia_informativa' => ['Informativa ai lavoratori sull\'uso dell\'intelligenza artificiale (art. 11 L. 132/2025, art. 1-bis D.Lgs. 152/1997)', "Gentile lavoratrice, gentile lavoratore,\n{azienda} La informa che nel programma gestionale aziendale è disponibile un sistema di intelligenza artificiale (Claude, fornito da Anthropic) usato come strumento di supporto in alcuni punti elencati nella procedura PR-19, tra cui la preparazione delle bozze delle lettere dei procedimenti disciplinari e la ricerca degli articoli nelle richieste d'acquisto.\n1. Finalità: aiutare gli uffici a scrivere bozze e a trovare informazioni; il sistema non prende decisioni. Ogni contestazione, provvedimento o altra decisione che La riguarda è presa, verificata e firmata da persone dell'azienda (ufficio del personale e legale rappresentante), nel rispetto della Legge 300/1970 e del contratto collettivo.\n2. Funzionamento: il sistema si attiva solo quando un addetto preme l'apposito pulsante; riceve i fatti oggetto della pratica senza il Suo nome, codice fiscale e indirizzo (sostituiti da un segnaposto) e restituisce un testo che l'addetto controlla e corregge. Non esegue valutazioni automatiche della Sua prestazione né del Suo comportamento e non usa dati di geolocalizzazione o di videosorveglianza.\n3. Dati: i dati inviati sono ridotti al minimo; il fornitore li tratta come responsabile del trattamento e non li usa per addestrare i propri modelli. Ogni utilizzo è registrato (chi, quando, per quale pratica).\n4. Diritti: può chiedere informazioni sull'uso del sistema nella Sua pratica e far valere i diritti previsti dal Regolamento (UE) 2016/679 scrivendo ai contatti per la privacy. Le rappresentanze sindacali ricevono la stessa informativa.\nLa presente informativa è aggiornata quando cambiano i punti di utilizzo."],
    'priv_diritti' => ['Esercizio dei diritti degli interessati', "1. Le richieste di accesso, rettifica, cancellazione, limitazione, opposizione e portabilità arrivano al titolare per iscritto.\n2. Si identifica il richiedente e si individuano i suoi dati negli archivi del programma (anagrafiche, documenti, timbrature, posizioni).\n3. La risposta si dà entro un mese (prorogabile di due nei casi complessi), con l'estrazione dei dati quando richiesta.\n4. La cancellazione non si applica ai dati che la legge obbliga a conservare (contabili, fiscali, del rapporto di lavoro)."],
];

/* ================= documento ================= */
/** Documenti dell'azienda: manuale, procedure, allegati; con revisioni aggiornate. */
function docaz_dati(int $az): array
{
    $D = [docaz_manuale($az)];
    foreach (DOCAZ_PROCEDURE as $cod => $p) { $D[] = docaz_procedura($az, $cod, $p);
        foreach (DOCAZ_ISTRUZIONI as $ci => $io) if ($io['padre'] === $cod) $D[] = docaz_procedura($az, $ci, $io); }
    $D[] = ['codice' => 'ALL-A', 'titolo' => 'Allegato A · Sistema informativo', 'sezioni' => docaz_tecnica()];
    $D[] = ['codice' => 'ALL-B', 'titolo' => 'Allegato B · Registro delle attività di trattamento (art. 30 GDPR)', 'sezioni' => docaz_registro($az)];
    $D[] = ['codice' => 'ALL-C', 'titolo' => 'Allegato C · Misure di sicurezza dei dati (art. 32 GDPR)', 'sezioni' => docaz_misure($az)];
    $D[] = ['codice' => 'ALL-D', 'titolo' => 'Allegato D · Informativa per i dipendenti e i collaboratori (bozza)', 'sezioni' => docaz_informativa($az)];
    docaz_revisiona($az, $D);
    return ['azienda' => docaz_azienda($az), 'generato' => gmdate('Y-m-d H:i:s'), 'versione' => VERSIONE_WEB, 'schema' => SCHEMA_VERSIONE, 'documenti' => $D];
}

/** Confronta ogni documento con la sua ultima revisione e, se il contenuto non variabile è cambiato, registra la revisione nuova. */
function docaz_revisiona(int $az, array &$D): void
{
    $pdo = db(); $pdo->query("SELECT GET_LOCK('igsa_docaz_$az', 10)");
    try {
        $ult = []; foreach ($pdo->query("SELECT r.* FROM docaz_revisioni r JOIN (SELECT documento, MAX(numero) n FROM docaz_revisioni WHERE azienda_id = $az GROUP BY documento) x ON x.documento = r.documento AND x.n = r.numero WHERE r.azienda_id = $az") as $r) $ult[$r['documento']] = $r;
        $testi = []; foreach ($pdo->query("SELECT chiave, aggiornato, aggiornato_da FROM docaz_testi WHERE azienda_id = $az") as $r) $testi[$r['chiave']] = $r;
        $ins = $pdo->prepare('INSERT INTO docaz_revisioni (azienda_id, documento, numero, data, impronta, sezioni, descrizione, creato_da) VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, ?, ?, ?)');
        $chi = (string)(db()->query('SELECT @igsa_utente')->fetchColumn() ?: 'sistema');
        foreach ($D as &$d) {
            $imp = []; $txt = [];
            foreach ($d['sezioni'] as $s) {
                $stab = array_values(array_filter($s['blocchi'], fn($b) => empty($b['vol'])));
                $stab = array_map(fn($b) => $b['t'] === 'txt' ? ['t' => 'txt', 'k' => $b['chiave'], 'testo' => $b['testo']] : $b, $stab);
                $imp[$s['titolo']] = sha1(json_encode($stab, JSON_UNESCAPED_UNICODE));
                foreach ($s['blocchi'] as $b) if ($b['t'] === 'txt') $txt[$b['chiave']] = $b['titolo'];
            }
            $h = sha1(json_encode($imp, JSON_UNESCAPED_UNICODE)); $u = $ult[$d['codice']] ?? null;
            if (!$u || $u['impronta'] !== $h) {
                if (!$u) $desc = 'Prima emissione.';
                else { $prima = json_decode((string)$u['sezioni'], true) ?: [];
                    $cam = array_keys(array_filter($imp, fn($v, $k) => ($prima[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH)); $tolte = array_diff(array_keys($prima), array_keys($imp));
                    $mod = []; foreach ($txt as $k => $tit) if (isset($testi[$k]) && $testi[$k]['aggiornato'] >= $u['data']) $mod[] = "«{$tit}» modificato da " . $testi[$k]['aggiornato_da'];
                    $desc = 'Aggiornamento automatico dalla configurazione del programma.' . ($cam ? ' Sezioni cambiate: ' . implode('; ', $cam) . '.' : '') . ($tolte ? ' Sezioni tolte: ' . implode('; ', $tolte) . '.' : '') . ($mod ? ' Testi: ' . implode('; ', $mod) . '.' : ''); }
                $n = $u ? (int)$u['numero'] + 1 : 0;
                $ins->execute([$az, $d['codice'], $n, $h, json_encode($imp, JSON_UNESCAPED_UNICODE), mb_substr($desc, 0, 2000), $chi]);
            }
            $R = $pdo->query("SELECT numero, data, descrizione, creato_da FROM docaz_revisioni WHERE azienda_id = $az AND documento = " . $pdo->quote($d['codice']) . ' ORDER BY numero DESC LIMIT 15')->fetchAll();
            $d['revisione'] = ['numero' => (int)$R[0]['numero'], 'data' => $R[0]['data']];
            $d['revisioni'] = array_map(fn($r) => ['numero' => (int)$r['numero'], 'data' => $r['data'], 'descrizione' => $r['descrizione'], 'utente' => $r['creato_da']], $R);
        }
        unset($d);
    } finally { $pdo->query("SELECT RELEASE_LOCK('igsa_docaz_$az')"); }
}

/** Salva un testo modificabile (vuoto = torna al testo proposto). */
function docaz_testo_salva(int $az, string $k, string $testo, string $utente): void
{
    if (!isset(DOCAZ_TESTI[$k]) && !preg_match('/^(pr_\d\d_note|io_\d\d_\d_note|tr_[a-z0-9]+_(finalita|conservazione|destinatari))$/', $k)) errore('Testo non previsto.');
    if (trim($testo) === '') { db()->prepare('DELETE FROM docaz_testi WHERE azienda_id = ? AND chiave = ?')->execute([$az, $k]); return; }
    db()->prepare('INSERT INTO docaz_testi (azienda_id, chiave, testo, creato_da, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE testo = VALUES(testo), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)')
        ->execute([$az, $k, mb_substr($testo, 0, 20000), $utente, $utente]);
}

/* ================= MQ manuale ================= */
function docaz_manuale(int $az): array
{
    $S = []; $TUTTE = FUNZIONI + FUNZIONI_STRADE; $DV = docaz_divisioni($az);
    $S[] = ['titolo' => '1. Scopo e campo di applicazione', 'blocchi' => [da_txt($az, 'mq_scopo'), da_txt($az, 'mq_esclusioni')]];
    $S[] = ['titolo' => '2. Riferimenti normativi', 'blocchi' => [da_ul(DOCAZ_NORME)]];
    $G = DOCAZ_GLOSSARIO;
    foreach (docaz_righe("SELECT codice, nome FROM md_tipi WHERE azienda_id = $az AND attivo = 1 ORDER BY codice") as $t) $G[$t['codice']] ??= 'Tipo di documento del programma: ' . $t['nome'] . '.';
    ksort($G, SORT_NATURAL | SORT_FLAG_CASE);
    $S[] = ['titolo' => '3. Termini e definizioni', 'blocchi' => [da_tab(['Termine', 'Significato'], array_map(fn($k, $v) => [$k, $v], array_keys($G), $G))]];
    // 4 contesto
    $B = [da_txt($az, 'mq_contesto'), da_txt($az, 'mq_parti'), da_h('Struttura dell\'organizzazione')];
    $righe = []; foreach ($DV as $d) { $ar = db()->query('SELECT nome FROM aree WHERE divisione_id = ' . (int)$d['id'] . ' ORDER BY nome')->fetchAll(PDO::FETCH_COLUMN);
        $righe[] = [$d['nome'], TIPI_DIVISIONE[$d['codice']] ?? $d['codice'], $ar ? implode(', ', $ar) : '—']; }
    $B[] = da_tab(['Divisione', 'Tipo di attività', 'Aree (sedi operative, tronchi, gruppi di cantieri)'], $righe);
    $B[] = da_p('Ogni divisione ha propri ruoli, permessi, flussi autorizzativi e funzioni attive; anagrafiche, documenti e regole di base sono comuni all\'azienda. Le aree delimitano la visibilità dei dati: chi è assegnato a un\'area vede il personale, i cantieri e la programmazione della propria area.');
    $S[] = ['titolo' => '4. Contesto dell\'organizzazione', 'blocchi' => $B];
    // 5 leadership
    $B = [da_txt($az, 'mq_politica'), da_h('Organigramma')];
    $sc = docaz_righe("SELECT s.*, a.nome an FROM org_schemi s LEFT JOIN aree a ON a.id = s.area_id WHERE s.azienda_id = $az ORDER BY s.tipo, a.nome");
    if (!$sc) $B[] = da_p('Organigramma non ancora inserito nel programma (Personale → Organigramma e nomine).');
    foreach ($sc as $s) { $J = org_schema_json($s); $B[] = da_h($s['tipo'] === 'aziendale' ? 'Organigramma aziendale' : 'Organigramma della sicurezza · ' . $s['an']); $B[] = ['t' => 'albero', 'nodi' => $J['nodi']]; }
    $N = nomine_elenco($az, null, true);
    $B[] = da_h('Nomine e incarichi in vigore');
    $B[] = $N ? da_tab(['Incarico', 'Persona', 'Ambito', 'Dal', 'Scadenza', 'Lettera'], array_map(fn($n) => [$n['tipo'], $n['persona'] . ($n['esterno'] ? ' (esterno' . ($n['qualifica'] ? ', ' . $n['qualifica'] : '') . ')' : ''),
        $n['ambito'] === 'azienda' ? 'tutta l\'azienda' : implode(', ', array_column($n['aree'], 'nome')), docaz_d($n['dataNomina']), $n['scadenza'] ? docaz_d($n['scadenza']) : 'senza scadenza', $n['nAllegati'] ? 'archiviata' : 'da allegare'], $N)) : da_p('Nessuna nomina registrata.');
    $B[] = da_h('Ruoli, responsabilità e autorità');
    $B[] = da_p('Le responsabilità sono assegnate per ruolo. Per ogni divisione il ruolo stabilisce, funzione per funzione, se la persona esegue e registra (modifica), consulta (sola lettura) o non accede. Le autorizzazioni (approvazioni con soglie d\'importo, firma delle lettere di assunzione, fatturabilità) sono funzioni distinte o passi dei flussi autorizzativi. L\'amministratore generale configura il sistema e ha accesso a tutto. La matrice completa è qui sotto; nelle procedure è riportata la parte di ciascun processo.');
    foreach ($DV as $d) { $B[] = da_h('Matrice ruoli e funzioni · ' . $d['nome']); $B[] = docaz_matrice((int)$d['id'], $d['codice'], array_keys(funzioni_div_attive((int)$d['id'], $d['codice']))); }
    $S[] = ['titolo' => '5. Leadership e organizzazione', 'blocchi' => $B];
    $S[] = ['titolo' => '6. Pianificazione', 'blocchi' => [da_txt($az, 'mq_rischi'), da_txt($az, 'mq_obiettivi')]];
    // 7 supporto
    $B = [da_h('7.1 Risorse')];
    $B[] = da_v(da_tab(['Risorsa', 'Quantità'], [
        ['Dipendenti in forza', docaz_fmt(docaz_n("SELECT COUNT(*) FROM dipendenti WHERE azienda_id = $az AND stato = 'in_forza'"))],
        ['Mezzi in forza', docaz_fmt(docaz_n("SELECT COUNT(*) FROM mezzi WHERE azienda_id = $az AND stato = 'in_forza'"))],
        ['Attrezzature in forza', docaz_fmt(docaz_n("SELECT COUNT(*) FROM attrezzature WHERE azienda_id = $az AND stato = 'in_forza'"))],
        ['Magazzini', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_magazzini WHERE azienda_id = $az"))],
        ['Utenti del gestionale attivi', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT u.id) FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id JOIN divisioni d ON d.id = a.divisione_id WHERE u.attivo = 1 AND d.azienda_id = $az"))],
        ['Telefoni con l\'app attiva', docaz_fmt(docaz_n("SELECT COUNT(*) FROM app_dispositivi WHERE azienda_id = $az AND revocato IS NULL"))]], true));
    $B[] = da_p('Infrastruttura: sedi e magazzini, mezzi e attrezzature con documenti e scadenze (procedura PR-07), sistema informativo descritto nell\'allegato A.');
    $B[] = da_h('7.2 Competenza');
    $B[] = da_p('Le competenze richieste sono definite dai tipi di documento del personale (formazione, abilitazioni, idoneità) con validità e modalità di rinnovo; il programma calcola le scadenze, propone i partecipanti ai corsi e, nella programmazione delle squadre, verifica che ogni persona abbia formazione, idoneità e abilitazioni valide per il ruolo e per i mezzi assegnati (procedure PR-10 e PR-04).');
    $T = docaz_righe("SELECT nome, gruppo, validita_mesi, rinnovo, sensibile FROM str_doc_tipi WHERE azienda_id = $az AND attivo = 1 AND validita_mesi > 0 ORDER BY gruppo, ordine, nome");
    if ($T) $B[] = da_tab(['Documento', 'Gruppo', 'Validità', 'Al rinnovo'], array_map(fn($t) => [$t['nome'], (string)$t['gruppo'], $t['validita_mesi'] . ' mesi', $t['rinnovo'] === 'aggiorna' ? 'si aggiorna lo stesso documento' : 'nuovo documento (storico conservato)'], $T));
    $B[] = da_h('7.3 Consapevolezza e 7.4 Comunicazione');
    $B[] = da_ul(['Comunicazioni interne: notifiche nel programma (campanella), email e notifiche nell\'app ai passaggi dei flussi (richieste d\'acquisto, ferie, selezione, segnalazioni).',
        'Documenti importanti (ordini di servizio, circolari, manuali, politica): pubblicati nell\'app con conferma di lettura obbligatoria (procedura PR-12).',
        'Avvisi automatici: scadenze dei documenti del personale e dei mezzi, nomine in scadenza, eventi di formazione ai partecipanti.',
        'Comunicazioni con i clienti: preventivi, contratti, report dei contratti e segnalazioni registrati nel programma con i loro allegati.']);
    $B[] = da_h('7.5 Informazioni documentate');
    $B[] = da_p('Tutte le informazioni documentate sono gestite nel programma: documenti generati (preventivi, contratti, lettere, documenti di trasporto…) con numerazione per tipo e anno, revisioni e storico degli stati; gestione documentale con categorie a due livelli, date, scadenze e collegamenti a clienti, cantieri, dipendenti, mezzi, contratti; file archiviati con nomi casuali in cartelle non raggiungibili dal web. Ogni record registra chi l\'ha creato e quando, le anagrafiche hanno lo storico delle modifiche campo per campo, le operazioni rilevanti sono nel registro. I modelli (preventivo, contratto, lettere di assunzione) hanno versioni con data di validità. Questo manuale e le procedure hanno la loro revisione con l\'elenco delle modifiche.');
    $cat = docaz_righe("SELECT p.nome padre, GROUP_CONCAT(c.nome ORDER BY c.ordine, c.nome SEPARATOR ', ') figli FROM doc_categorie p LEFT JOIN doc_categorie c ON c.padre_id = p.id AND c.attivo = 1
        WHERE p.padre_id IS NULL AND p.attivo = 1 AND (p.divisione_id IS NULL OR p.divisione_id IN (SELECT id FROM divisioni WHERE azienda_id = $az)) GROUP BY p.id ORDER BY p.ordine, p.nome");
    if ($cat) $B[] = da_tab(['Categoria', 'Sottocategorie'], array_map(fn($c) => [$c['padre'], $c['figli'] ?: '—'], $cat));
    $S[] = ['titolo' => '7. Supporto', 'blocchi' => $B];
    // 8 mappa dei processi
    $righe = [];
    foreach (DOCAZ_PROCEDURE as $cod => $p) $righe[] = [$cod, $p['titolo'], docaz_responsabili($az, $p['funzioni']), $p['input'], $p['output']];
    $S[] = ['titolo' => '8. Attività operative: mappa dei processi', 'blocchi' => [da_p('Processi dell\'azienda, con i ruoli che li eseguono (in modifica sulla funzione principale, dalla configurazione dei permessi), gli elementi in ingresso e i risultati. Ogni processo è descritto nella procedura indicata.'),
        da_tab(['Procedura', 'Processo', 'Ruoli responsabili', 'Ingressi', 'Uscite'], $righe),
        da_p('Le procedure PR-03 e PR-04 sono dettagliate dalle istruzioni operative IO-03.1…IO-03.3 (Facility: contratti, canoni e budget ore; rilevazione delle ore; ore extra, rapportini e copertura dei costi) e IO-04.1…IO-04.4 (Strade: squadre tipo; programmazione; segnaletica e cantierizzazione; prestazioni, costi e contabilità).'),
        da_p('Sequenza e interazione: commerciale (PR-01, PR-02) → pianificazione ed esecuzione (PR-03, PR-04) con approvvigionamento (PR-05), magazzino (PR-06), mezzi (PR-07) e personale (PR-08, PR-09, PR-10, PR-11) → controllo, segnalazioni e miglioramento (PR-13) → fatturazione e analisi dei costi. Le richieste per email (PR-14) alimentano richieste extra e segnalazioni; le contestazioni disciplinari (PR-17) fanno parte della gestione del personale; i processi di supporto PR-12, PR-15, PR-16 e PR-18 servono tutti gli altri.')]];
    // 9 valutazione
    $B = [da_p('Indicatori calcolati dal programma al momento della generazione del documento (ultimi 12 mesi dove non indicato). Il dettaglio è nelle procedure.')];
    $I = []; foreach (DOCAZ_PROCEDURE as $cod => $p) if (!empty($p['indicatori'])) foreach (($p['indicatori'])($az) as $r) $I[] = [$cod, $r[0], $r[1]];
    $B[] = da_tab(['Procedura', 'Indicatore', 'Valore'], $I, true);
    $B[] = da_txt($az, 'mq_audit'); $B[] = da_txt($az, 'mq_riesame');
    $S[] = ['titolo' => '9. Valutazione delle prestazioni', 'blocchi' => $B];
    $S[] = ['titolo' => '10. Miglioramento', 'blocchi' => [da_txt($az, 'mq_miglioramento')]];
    $S[] = ['titolo' => 'Elenco dei documenti del sistema', 'blocchi' => [da_tab(['Codice', 'Titolo'], array_merge([['MQ', 'Manuale del sistema di gestione per la qualità']], docaz_elenco_proc(),
        [['ALL-A', 'Sistema informativo'], ['ALL-B', 'Registro delle attività di trattamento'], ['ALL-C', 'Misure di sicurezza dei dati'], ['ALL-D', 'Informativa per i dipendenti e i collaboratori (bozza)']]))]];
    return ['codice' => 'MQ', 'titolo' => 'Manuale del sistema di gestione per la qualità', 'sezioni' => $S];
}

const DOCAZ_NORME = ['UNI EN ISO 9001:2015 — Sistemi di gestione per la qualità. Requisiti.', 'UNI EN ISO 9000:2015 — Fondamenti e vocabolario.',
    'D.Lgs. 81/2008 — Tutela della salute e della sicurezza nei luoghi di lavoro.', 'Decreto interministeriale 22/01/2019 — Segnaletica stradale per i cantieri in presenza di traffico veicolare.',
    'Regolamento (UE) 2016/679 (GDPR) e D.Lgs. 196/2003 come modificato dal D.Lgs. 101/2018 — Protezione dei dati personali.',
    'Legge 300/1970, art. 4 — Impianti e strumenti di controllo a distanza.', 'D.Lgs. 104/2022 — Condizioni di lavoro trasparenti.',
    'D.Lgs. 36/2023 — Codice dei contratti pubblici (per gli appalti con committenti pubblici).', 'Contratti collettivi nazionali applicati al personale (registrati nel programma).'];
const DOCAZ_GLOSSARIO = [
    'Area' => 'Sede operativa, tronco o gruppo di cantieri di una divisione; delimita la visibilità dei dati del personale e dei cantieri.',
    'Divisione' => 'Ramo di attività dell\'azienda (Facility Management, Strade e autostrade) con ruoli, permessi e flussi propri.',
    'Ruolo' => 'Insieme dei permessi di una persona in una divisione (nessun accesso, sola lettura, modifica per ogni funzione).',
    'Flusso autorizzativo' => 'Sequenza dei passi di approvazione di un tipo di richiesta, con i ruoli che agiscono, le azioni e le soglie d\'importo.',
    'Accordo quadro (AQ)' => 'Contratto con il committente che fissa condizioni e importi; si esegue con attuativi e ordini di lavoro (ODL).',
    'Attuativo' => 'Contratto applicativo di un accordo quadro.', 'ODL' => 'Ordine di lavoro del committente che autorizza un intervento.',
    'Cantiere' => 'Luogo e lavoro da eseguire, collegato a cliente o committente e, nello stradale, ad AQ, attuativo e ODL.',
    'Squadra' => 'Persone, mezzi e attrezzature assegnati a un cantiere in un turno, con i ruoli di sicurezza.',
    'Preposto' => 'Persona della squadra che sovrintende al lavoro ai sensi del D.Lgs. 81/2008; prende in carico la squadra.',
    'Prestazione' => 'Documento del lavoro eseguito in cantiere: persone e ore, mezzi, attrezzature, materiali, meteo, foto.',
    'Presa in carico' => 'Conferma del preposto di aver letto i documenti obbligatori e di aver preso in carico la squadra del giorno.',
    '3 minuti per la sicurezza' => 'Scheda di autovalutazione dei rischi compilata dall\'app all\'inizio del lavoro, con la checklist.',
    'RdA' => 'Richiesta d\'acquisto interna, autorizzata con il flusso degli acquisti.',
    'Evasione' => 'Collegamento tra un documento e quello che lo esegue (per esempio il DDT che evade l\'ordine), anche parziale.',
    'Causale di magazzino' => 'Regola che stabilisce da dove esce e dove va il materiale (magazzino, mezzo, cantiere, esterno).',
    'Rapportino' => 'Documento del lavoro eseguito su un cantiere della Facility, con il PDF firmato; passa da eseguito a fatturabile e fatturato.',
    'Richiesta extra' => 'Lavoro non compreso nel canone del contratto, da eseguire e fatturare a parte.',
    'Segnalazione' => 'Reclamo, non conformità, guasto o richiesta di intervento, gestito fino alla chiusura con causa e azione correttiva.',
    'Nomina' => 'Incarico formale (RSPP, medico competente, RLS, preposto, addetti alle emergenze…) con data, ambito, scadenza e lettera firmata.',
    'Dati sensibili' => 'Documenti e campi del personale visibili solo con il permesso specifico (salute, provvedimenti disciplinari, dati economici e altri indicati).',
    'Control room' => 'Funzione di verifica delle ore che confronta prestazioni, timbrature e GPS dei mezzi.',
];

/** Procedure con le loro istruzioni operative, in ordine. */
function docaz_elenco_proc(): array
{
    $o = []; foreach (DOCAZ_PROCEDURE as $c => $p) { $o[] = [$c, $p['titolo']]; foreach (DOCAZ_ISTRUZIONI as $ci => $io) if ($io['padre'] === $c) $o[] = [$ci, 'Istruzione operativa · ' . $io['titolo']]; }
    return $o;
}
/** Matrice ruoli × funzioni di una divisione: M esegue e registra, L consulta. */
function docaz_matrice(int $div, string $cod, array $funz): array
{
    $R = ruoli_div($div); $P = permessi_div($div); $TUTTE = FUNZIONI + FUNZIONI_STRADE; $SA = colonna_esiste('ruoli_div', 'solo_app') ? ruoli_solo_app($div) : [];
    $funz = array_values(array_filter($funz, fn($k) => isset($TUTTE[$k]) && funzione_attiva($div, $cod, $k)));
    $R = array_filter($R, fn($c) => array_filter($funz, fn($k) => ($P[$c][$k] ?? 'N') !== 'N'), ARRAY_FILTER_USE_KEY);
    if (!$funz || !$R) return da_p('Nessun ruolo ha accesso a queste funzioni in questa divisione.');
    $righe = array_map(fn($k) => array_merge([$TUTTE[$k][0]], array_map(fn($c) => ['M' => 'M', 'L' => 'L'][$P[$c][$k] ?? 'N'] ?? '', array_keys($R))), $funz);
    return ['t' => 'tab', 'int' => array_merge(['Funzione'], array_map(fn($c, $n) => $n . (in_array($c, $SA, true) ? ' (app)' : ''), array_keys($R), $R)), 'righe' => $righe, 'matrice' => 1];
}
/** Ruoli con la prima funzione del processo in modifica, per divisione. */
function docaz_responsabili(int $az, array $funz): string
{
    $out = [];
    foreach (docaz_divisioni($az) as $d) { $f = null; foreach ($funz as $k) if (funzione_attiva((int)$d['id'], $d['codice'], $k)) { $f = $k; break; }
        if (!$f) continue; $P = permessi_div((int)$d['id']); $R = ruoli_div((int)$d['id']);
        $r = array_values(array_filter(array_keys($R), fn($c) => ($P[$c][$f] ?? 'N') === 'M'));
        $out[] = $d['nome'] . ': ' . ($r ? implode(', ', array_map(fn($c) => $R[$c], $r)) : 'amministratore'); }
    return $out ? implode(' · ', $out) : 'non attivo in questa azienda';
}
/** Flussi dell'azienda: quelli salvati e, per le divisioni con le ferie, quello delle ferie (anche se proposto dal programma). */
function docaz_flussi(int $az, ?string $tipo = null): array
{
    $out = [];
    foreach (db()->query("SELECT f.*, d.nome dn FROM flussi f JOIN divisioni d ON d.id = f.divisione_id WHERE d.azienda_id = $az AND d.attivo = 1 ORDER BY d.ordine, f.tipo")->fetchAll() as $f)
        $out[$f['divisione_id'] . '|' . $f['tipo']] = ['tipo' => $f['tipo'], 'div' => (int)$f['divisione_id'], 'dn' => $f['dn'], 'passi' => json_decode((string)$f['passi'], true) ?: [], 'agg' => $f['aggiornato'], 'da' => $f['aggiornato_da']];
    if (function_exists('ferie_flusso')) foreach (docaz_divisioni($az) as $d)
        if (!isset($out[$d['id'] . '|ferie']) && funzione_attiva((int)$d['id'], $d['codice'], 'str_ferie'))
            $out[$d['id'] . '|ferie'] = ['tipo' => 'ferie', 'div' => (int)$d['id'], 'dn' => $d['nome'] . ' (proposto dal programma, non personalizzato)', 'passi' => ferie_flusso((int)$d['id']), 'agg' => '', 'da' => ''];
    return array_values(array_filter($out, fn($f) => $tipo === null || $f['tipo'] === $tipo));
}
const DOCAZ_AZIONI = ['invia' => 'invia', 'approva' => 'approva', 'rimanda' => 'rimanda indietro', 'rifiuta' => 'rifiuta', 'chiudi' => 'chiude'];
function docaz_passi(array $P, int $div): array
{
    $R = ruoli_div($div);
    return da_tab(['Passo', 'Chi agisce', 'Approvazione', 'Soglia d\'importo', 'Azioni', 'Se il passo non serve', 'Descrizione'], array_map(function ($p, $i) use ($R) {
        $mn = $p['sogliaMin'] ?? null; $mx = $p['sogliaMax'] ?? null;
        $sog = $mn === null && $mx === null ? 'sempre' : trim(($mn !== null ? 'da ' . number_format((float)$mn, 2, ',', '.') . ' € ' : '') . ($mx !== null ? 'fino a ' . number_format((float)$mx, 2, ',', '.') . ' €' : ''));
        return [($i + 1) . '. ' . ($p['nome'] ?? ''), implode(', ', array_map(fn($r) => $R[$r] ?? $r, (array)($p['ruoli'] ?? []))) ?: '—',
            ($p['approvatori'] ?? 'uno') === 'tutti' ? 'tutti i ruoli indicati' : 'uno dei ruoli indicati', $sog,
            implode(', ', array_map(fn($a) => DOCAZ_AZIONI[$a] ?? $a, (array)($p['azioni'] ?? []))) ?: '—',
            !empty($p['saltabile']) ? (($p['seSalta'] ?? '') === 'chiudi' ? 'la richiesta si chiude qui' : 'si passa al passo successivo') : 'obbligatorio', (string)($p['note'] ?? '')];
    }, $P, array_keys($P)));
}
function docaz_tipo_flusso(string $t): string { return ['acquisti' => 'Richieste d\'acquisto', 'officina_esterna' => 'Officina esterna (preventivi)', 'ferie' => 'Ferie e permessi', 'hr' => 'Selezione e assunzioni'][$t] ?? ucfirst($t); }

/* ================= ALL-A sistema informativo ================= */
function docaz_rilasci(): array { $j = json_decode((string)@file_get_contents(__DIR__ . '/modelli/rilasci.json'), true); return is_array($j) ? $j : []; }
function docaz_tecnica(): array
{
    $S = []; $pdo = db(); $root = dirname(__DIR__); $J = docaz_rilasci();
    $db = $pdo->query('SELECT VERSION() v, @@character_set_database cs, @@collation_database co')->fetch();
    $S[] = ['titolo' => '1. Hosting e infrastruttura', 'blocchi' => [
        da_p('Il programma gestionale è un\'applicazione web sviluppata per l\'azienda, ospitata presso un fornitore di hosting e raggiungibile solo con collegamento cifrato. Non ci sono server in azienda: per usarlo serve un browser o l\'app «IGSA lavoro».'),
        da_tab(['Voce', 'Valore'], [
        ['Indirizzo', 'igsait.com'],
        ['Hosting', 'Hostinger (hosting condiviso), gestito dal pannello di controllo del fornitore'],
        ['Linguaggio lato server', 'PHP 8 con tipi stretti'], ['Database', 'MariaDB, caratteri utf8mb4, ordinamento utf8mb4_unicode_ci, orari salvati in UTC'],
        ['Collegamento', 'solo HTTPS con HSTS; politica di sicurezza dei contenuti (CSP) che ammette script solo dal proprio server'],
        ['Posta elettronica', 'invio dal server (SMTP); lettura di una casella dedicata per le richieste da email'],
        ['Copie del database', 'cifrate, conservate sul server; chiave privata conservata fuori dal server']]),
        da_v(da_tab(['Versioni attuali', ''], [['Programma', VERSIONE_WEB . ' (schema del database ' . SCHEMA_VERSIONE . ')'], ['PHP', PHP_VERSION], ['Database', preg_replace('/-.*/', '', (string)$db['v'])], ['Server web', ($_SERVER['SERVER_SOFTWARE'] ?? '') ?: 'n.d.']], true))]];
    $mod = [];
    foreach (glob("$root/lib/*.php") ?: [] as $f) { $t = (string)file_get_contents($f);
        $d = preg_match('#/\*\*(.*?)\*/#s', $t, $m) ? trim(preg_replace('/\s*\n\s*\*\s?/', ' ', "\n" . $m[1])) : '';
        $d = preg_replace('/\s+/', ' ', strtok(preg_replace('/ - /', "\n", $d), "\n") ?: ''); $mod[] = [basename($f), mb_substr($d, 0, 240)]; }
    $cont = fn(array $F) => array_sum(array_map(fn($f) => is_file($f) ? substr_count((string)file_get_contents($f), "\n") : 0, $F));
    $rS = $cont(array_merge(["$root/api.php", "$root/aggiorna.php"], glob("$root/lib/*.php") ?: [])); $rC = $cont(["$root/assets/app.js", "$root/assets/app.css", "$root/index.html"]); $rA = $cont(glob("$root/app/*.js") ?: []);
    $va = preg_match('/const VERSIONE = "([\d.]+)"/', (string)@file_get_contents("$root/app/app.js"), $m) ? $m[1] : '';
    $S[] = ['titolo' => '2. Architettura e linguaggi', 'blocchi' => [
        da_ul(['Applicazione web a pagina unica: una pagina (HTML, CSS e JavaScript senza framework) che dialoga in JSON con un\'unica interfaccia sul server (api.php).',
            'Logica del server in PHP divisa in moduli (cartella lib), accesso al database solo con istruzioni preparate, regole dei dati anche nel database (chiavi esterne e controlli).',
            'App per il telefono «IGSA lavoro»: pagina web per smartphone impacchettata come app Android con Capacitor; funziona senza rete e invia i dati appena c\'è campo; il file di installazione (APK) è compilato da GitHub Actions a ogni versione dell\'app.',
            'Librerie esterne salvate sul server (nessun caricamento da siti terzi): SheetJS xlsx (Excel), pdf-lib (PDF), Leaflet (mappe con OpenStreetMap).',
            'Lingue dell\'app: italiano e le lingue delle nazionalità dei dipendenti.']),
        da_v(da_p("Dimensioni attuali: server $rS righe, pagina $rC righe, app $rA righe; app versione $va.")),
        da_h('Moduli del server (descrizione presa dal codice)'), da_v(da_tab(['File', 'Descrizione'], $mod, true))]];
    $n = $pdo->query("SELECT SUM(TABLE_TYPE = 'BASE TABLE') t, SUM(TABLE_TYPE = 'VIEW') v, SUM(DATA_LENGTH + INDEX_LENGTH) b FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetch();
    $fk = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn();
    $ck = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn();
    $S[] = ['titolo' => '3. Database', 'blocchi' => [
        da_ul(['Un solo database per tutte le aziende e divisioni; ogni dato appartiene a un\'azienda e, dove serve, a una divisione e a un\'area.',
            'Le regole dei dati sono anche nel database: chiavi esterne (cosa succede alla cancellazione), controlli sui valori, unicità; il programma traduce i blocchi del database in messaggi chiari.',
            'Ogni record principale registra chi l\'ha creato e quando; le anagrafiche hanno lo storico delle modifiche campo per campo; le operazioni rilevanti sono nel registro.',
            'Le modifiche alla struttura sono migrazioni numerate eseguite automaticamente una sola volta, con un blocco contro le esecuzioni parallele e una copia del database prima; non distruggono dati (ciò che si toglie viene archiviato).',
            'Un controllo di integrità verifica doppioni, collegamenti rotti, dati non validi e date incoerenti.',
            'La struttura completa è documentata in docs/DATABASE.md su GitHub e si consulta in Amministrazione → Database (sola lettura).']),
        da_v(da_tab(['Voce', 'Valore'], [['Tabelle', (int)$n['t']], ['Viste', (int)$n['v']], ['Chiavi esterne', $fk], ['Controlli sui valori', $ck], ['Dimensione', number_format((float)$n['b'] / 1048576, 1, ',', '.') . ' MB']], true))]];
    $B = [da_p('Il codice sorgente è conservato su GitHub (repository privato ' . ($J['repo'] ?? 'filippofenati/igsait') . '). Ogni versione pubblicata è un commit con l\'etichetta «vNNN»; il resoconto di ogni versione è in docs/RESOCONTI.md, i dettagli tecnici in docs/SVILUPPI.md, la storia dello schema in docs/RIORGANIZZAZIONE_DB.md, le versioni dell\'app in docs/APP_VERSIONI.md.')];
    if ($J) { $B[] = da_v(da_p('Stato del repository: ' . ($J['commit'] ?? '') . '.'));
        if (!empty($J['rilasci'])) $B[] = da_v(da_tab(['Versione', 'Data', 'Contenuto'], array_map(fn($r) => [$r['versione'], $r['data'], $r['titolo']], array_slice($J['rilasci'], 0, 60)), true));
        if (!empty($J['app'])) { $B[] = da_h('Versioni dell\'app'); $B[] = da_v(da_tab(['App', 'Rilascio', 'Data', 'Novità'], array_slice($J['app'], 0, 30), true)); } }
    else $B[] = da_p('Elenco dei rilasci non ancora disponibile sul server.');
    $S[] = ['titolo' => '4. Versioni e rilasci', 'blocchi' => $B];
    $B = [da_ol(['Richiesta: lo sviluppo nasce da una richiesta della direzione, che stabilisce le scelte quando ci sono alternative (le domande sono registrate nella conversazione di sviluppo).',
        'Sviluppo su una copia di lavoro del programma, mai direttamente sul server.',
        'Prova su una copia del database di produzione con prove automatiche nel browser che usano tutte le funzioni toccate; i dati di prova si ripristinano dopo.',
        'Prima della pubblicazione: copia cifrata del database di produzione.',
        'Pubblicazione dei file con l\'aggiornamento remoto: chiave generata in Amministrazione (scade dopo 14 giorni senza uso, avviso agli amministratori a ogni uso, blocco dopo 10 chiavi errate in un\'ora), verifica dell\'impronta di ogni file, copia dei file sostituiti.',
        'Migrazione automatica dello schema al primo accesso, con blocco contro le esecuzioni parallele.',
        'Verifica dopo la pubblicazione: versione dello schema, controllo di integrità, registro degli errori dell\'app e del gestionale.',
        'Documentazione: resoconto della versione, dettagli tecnici, struttura del database; commit ed etichetta su GitHub. Questo allegato si aggiorna da solo dai documenti di GitHub.',
        'App: nuova versione compilata da GitHub Actions; i telefoni ricevono l\'avviso di aggiornamento.'])];
    if (!empty($J['regole'])) { $B[] = da_h('Regole di sviluppo e stile (da GitHub)'); foreach ($J['regole'] as $sez) { $B[] = da_p($sez['titolo'] . ':'); $B[] = da_ul($sez['voci']); } }
    $S[] = ['titolo' => '5. Processo di sviluppo e rilascio', 'blocchi' => $B];
    $dir = cartella_allegati() . '/backup_db'; $L = glob("$dir/db_*.sql.gz*") ?: []; rsort($L);
    $S[] = ['titolo' => '6. Backup e continuità', 'blocchi' => [da_ul([
        'Copia completa del database prima di ogni modifica della struttura, prima di ogni azzeramento di dati e su richiesta; si conservano le ultime 10 (oltre ai backup giornalieri dell\'hosting).',
        'Le copie sono cifrate (standard CMS, AES-256) con un certificato: sul server c\'è solo la parte pubblica, la chiave privata per leggerle è conservata fuori dal server.',
        'Prima di ogni sostituzione dei file del programma si conserva una copia dei file sostituiti; il codice è anche su GitHub.',
        'Ripristino: da una copia del database (azione di ripristino dell\'aggiornamento remoto) e dai file su GitHub.']),
        da_v(da_p('Copie presenti: ' . count($L) . ($L ? ', l\'ultima del ' . date('d/m/Y H:i', filemtime($L[0])) . ' UTC' : '') . '.'))]];
    $I = [];
    if (impostazione('prj_sync_token', '') !== '' || tabella_esiste('prj_rec')) $I[] = ['Project (gestionale contabile)', 'lettura delle tabelle di Project con un programma installato sul server dell\'ufficio; importazione di anagrafiche, articoli, analitica'];
    if (impostazione('str_record_1', '') !== '' || tabella_esiste('str_gps')) $I[] = ['Record (GPS dei mezzi)', 'posizioni, km, autisti e presenza dei mezzi sul cantiere; allarmi del localizzatore'];
    $I[] = ['Open-Meteo', 'meteo del giorno e del luogo del cantiere nelle prestazioni']; $I[] = ['OpenStreetMap', 'mappe dei cantieri e dei punti della segnaletica'];
    if (impostazione('age_utente', '') !== '') $I[] = ['Portale AGE di Autostrade per l\'Italia', 'dati del tratto (curve, gallerie, corsie) per il posizionamento della segnaletica'];
    $I[] = ['Casella email', 'lettura delle richieste dei clienti che arrivano per email (PR-14)'];
    $I[] = ['GitHub', 'conservazione del codice sorgente e compilazione dell\'app; nessun dato aziendale'];
    $S[] = ['titolo' => '7. Integrazioni con altri sistemi', 'blocchi' => [da_p('Le credenziali dei servizi esterni sono salvate cifrate nelle impostazioni del programma, mai nel codice né su GitHub.'), da_tab(['Sistema', 'Uso'], $I)]];
    return $S;
}
