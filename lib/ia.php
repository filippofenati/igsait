<?php
/**
 * v236 — Intelligenza artificiale (Claude, Anthropic): un solo punto di accesso per tutto il programma.
 * - Si usa SOLO dai punti elencati in IA_PUNTI, SOLO su pulsante premuto da un utente (richiesta POST con il token di sessione):
 *   nessuna chiamata automatica, pianificata o in background. Ogni punto si può spegnere in Amministrazione → Intelligenza artificiale.
 * - Chiave API cifrata nelle impostazioni (ia_chiave), mai nei file; modello e prezzi modificabili; ogni chiamata è registrata (ia_chiamate)
 *   con utente, punto, pratica, token, ricerche web, costo stimato, durata ed esito.
 */
if (!defined('PREVISTO')) exit;

/**
 * Punti in cui il programma usa l'IA. Un punto non elencato qui non può chiamarla.
 * nome, dove (pulsante), cosa fa, come funziona (riquadro accanto al pulsante), dati inviati, ricerca web, modello di base, costo indicativo.
 */
const IA_PUNTI = [
    'cd_contestazione' => ['nome' => 'Bozza della contestazione disciplinare', 'dove' => 'Personale → Contestazioni disciplinari → pratica → «Contestazione» → «🤖 Prepara la bozza con l\'IA»',
        'cosa' => 'Scrive la bozza dei fatti contestati e delle norme violate e, a parte, un parere sintetico con le fonti (norme, CCNL, giurisprudenza con il link).',
        'come' => 'Il programma prepara i dati della pratica senza nomi e li manda a Claude, che cerca norme e sentenze sul web e risponde con una bozza. La bozza compare nei campi del testo: la controlli, la correggi e solo tu decidi se comporre la lettera. Il programma toglie le fonti che non risultano dalle pagine trovate e segnala in rosso ogni data, ora o numero che non sta nei dati della pratica.',
        'dati' => 'Fatto, data, luogo, chat della pratica, infrazioni del CCNL scelto, precedenti degli ultimi 2 anni, due lettere aziendali come esempio di stile (solo il corpo). Il lavoratore diventa [LAVORATORE]; i nomi dei dipendenti e di chi ha fatto la richiesta sono sostituiti, dei testimoni si invia solo il numero. Nomi di persone esterne scritti nel fatto restano: meglio non scriverli.',
        'web' => 1, 'modello' => 'opus', 'costo' => '0,20–0,40 USD'],
    'cd_provvedimento' => ['nome' => 'Bozza del provvedimento disciplinare', 'dove' => 'Personale → Contestazioni disciplinari → pratica → «Provvedimento» → «🤖 Prepara la bozza con l\'IA»',
        'cosa' => 'Scrive la bozza della motivazione del provvedimento (valutazione delle giustificazioni, sanzione proporzionata) con il parere sintetico e le fonti.',
        'come' => 'Come per la contestazione, con in più il testo della contestazione inviata e le giustificazioni. Propone una sanzione ma non la salva: la sanzione la scegli tu, e la lettera la approva il legale rappresentante.',
        'dati' => 'Gli stessi della contestazione più il testo della contestazione inviata, le giustificazioni del lavoratore e la sanzione che l\'ufficio sta valutando. Dati personali sostituiti come sopra.',
        'web' => 1, 'modello' => 'opus', 'costo' => '0,20–0,40 USD'],
    'cd_ccnl' => ['nome' => 'Codice disciplinare dal testo del CCNL', 'dove' => 'Personale → Contestazioni disciplinari → Codici disciplinari dei CCNL → CCNL → «🤖 Proponi dal testo del CCNL»',
        'cosa' => 'Legge il PDF del CCNL e propone termini (giustificazioni, provvedimento), sanzioni massime e tabella delle infrazioni con gli articoli.',
        'come' => 'Il PDF del CCNL caricato in Tabelle → CCNL va a Claude, che estrae le regole disciplinari. Ogni valore e ogni infrazione devono avere le parole esatte del CCNL da cui vengono: quello che non le ha viene tolto. La proposta riempie i campi a video ma non si salva: la confronti con il testo del CCNL e premi «Salva» tu.',
        'dati' => 'Il PDF del CCNL (documento pubblico). Nessun dato di persone.', 'web' => 0, 'modello' => 'opus', 'costo' => '0,50–1,50 USD'],
    'prog_voci' => ['nome' => 'Voci a misura da programmare', 'dove' => 'Operativo → Programmazione → squadra → «🎯 Produzioni attese» → «🤖 Proponi le voci»',
        'cosa' => 'Guardando la descrizione del cantiere e dei lavori della squadra, il tipo di lavorazione, lo storico delle contabilità e le voci già contabilizzate sul cantiere, propone quali voci del listino la squadra produrrà, con il motivo.',
        'come' => 'Il programma manda a Claude solo le voci del listino collegato al cantiere (con quante volte compaiono nello storico): il programma scarta ogni voce che non è nel listino e i motivi che citano dati non presenti. L\'IA non propone quantità: l\'obiettivo lo decide il capo cantiere. Le voci scelte con un clic entrano nell\'elenco e vanno completate con la quantità obiettivo.',
        'dati' => 'Codice e descrizione del cantiere, tipo di lavorazione, descrizione dei lavori della squadra, turno, numero di persone e mezzi programmati, voci del listino con unità e frequenza nello storico, giornate storiche simili (rapportino, data, numero di persone, tipi di mezzo, voci contabilizzate quel giorno). Nessun nome di persone, nessun costo.',
        'web' => 0, 'modello' => 'opus', 'costo' => '0,05–0,15 USD'],
    'cont_voci' => ['nome' => 'Contabilità del giorno', 'dove' => 'Operativo → Contabilizzazione → cantiere e giorno → «🤖 Proponi con l\'IA»',
        'cosa' => 'Guardando persone, mezzi e attrezzature con le ore, materiali, lavori descritti nella prestazione, lavorazioni eseguite dichiarate dal caposquadra, produzioni attese e giornate storiche simili, propone le voci del listino del cantiere con la quantità quando si ricava dai dati del giorno.',
        'come' => 'Il programma manda a Claude solo le voci del listino del cantiere. Per ogni quantità l\'IA deve scrivere il calcolo con i numeri dei dati: il programma rifà il calcolo e controlla che ogni numero sia nei dati del giorno; se non torna la quantità si toglie e la voce resta «da misurare». Scarta le voci fuori listino e i motivi che citano dati assenti. Si aggiunge alla contabilità solo quello che spunti, e va salvata.',
        'dati' => 'Codice e descrizione del cantiere, tipo di lavorazione, giorno, numero di persone e ore, mezzi e attrezzature con le ore, materiali, descrizione dei lavori della prestazione, lavorazioni eseguite, produzioni attese, giornate storiche simili con le voci, voci del listino. Nessun nome di persone, nessun costo.',
        'web' => 0, 'modello' => 'opus', 'costo' => '0,05–0,20 USD'],
    'al_pernotti' => ['nome' => 'Altre strutture dove dormire', 'dove' => 'Pernotti → richiesta autorizzata → «🔎 Cerca dove dormire» → «🤖 Cerca altre strutture in zona»',
        'cosa' => 'Cerca sul web hotel, B&B e affittacamere vicini alla zona della richiesta, oltre a quelli che usiamo già, e mette prima i più economici tra quelli con un prezzo trovato.',
        'come' => 'Prima il programma mostra le nostre soluzioni (alloggi aziendali liberi, strutture già usate con il prezzo pagato) e i link a Booking e Google già impostati su zona, date, persone e camere, dove si vedono i prezzi veri del giorno. Il pulsante 🤖 aggiunge strutture trovate sul web: il programma tiene solo quelle che vengono da pagine trovate davvero, mostra un prezzo solo con la pagina da cui viene (indicativo: va confermato) e indirizzo e telefono solo se si leggono nelle pagine. Le proposte non si salvano; prenoti tu.',
        'dati' => 'Zona, coordinate, date, numero di persone e di camere, requisiti (parcheggio, arrivo tardi, colazione), distanza e prezzo massimi, nomi delle strutture che usiamo già. Nessun nome di persone.',
        'web' => 1, 'modello' => 'sonnet', 'costo' => '0,05–0,15 USD'],
    'art_trova' => ['nome' => 'Trovare l\'articolo giusto', 'dove' => 'Richiesta d\'acquisto (gestionale e app) → riga → «🤖 Aiutami a trovarlo»',
        'cosa' => 'Dalla descrizione scritta come la diresti in cantiere (e dalla foto dell\'etichetta o del pezzo, se la fai) propone gli articoli dell\'anagrafica più probabili, con il motivo, e fa al massimo due domande per capire quale serve.',
        'come' => 'Prima il programma cerca da solo nell\'anagrafica (descrizioni, codici, codici dei fornitori, parole già usate da voi). Poi manda a Claude solo i candidati più vicini, che li mette in ordine e spiega perché. Scegli tu l\'articolo con un clic; se nessuno va bene la riga resta con la tua descrizione e l\'articolo lo crea l\'ufficio acquisti. Quando scegli, il programma ricorda le parole che hai usato: la volta dopo lo trova da solo, senza IA.',
        'dati' => 'La descrizione scritta, le risposte alle domande, la foto se c\'è, e i candidati dell\'anagrafica (descrizione, unità di misura, tipo, codici). Nessun dato di persone.',
        'web' => 0, 'modello' => 'sonnet', 'costo' => '0,01–0,03 USD'],
    'art_doppioni' => ['nome' => 'Controllo dei doppioni negli articoli', 'dove' => 'Anagrafica articoli → nuovo articolo o modifica → «🤖 Controlla se esiste già»',
        'cosa' => 'Confronta l\'articolo che stai creando con quelli simili dell\'anagrafica e dice per ciascuno se è lo stesso, una variante o un articolo diverso; propone la descrizione scritta secondo la regola aziendale.',
        'come' => 'Il programma cerca da solo gli articoli simili (misure, codici del produttore e dei fornitori, parole); Claude li giudica uno per uno con il motivo. Non blocca il salvataggio e non cambia nulla: puoi aprire l\'articolo esistente, accettare la descrizione proposta campo per campo o salvare comunque.',
        'dati' => 'Descrizione, codice, unità di misura, tipo e codici dei fornitori dell\'articolo e degli articoli simili. Nessun dato di persone.',
        'web' => 0, 'modello' => 'sonnet', 'costo' => '0,01–0,03 USD'],
    'art_web' => ['nome' => 'Ricerca in rete degli articoli (marca, codice del produttore, foto)', 'dove' => 'Magazzino › Indizi sugli articoli → «🌐 Ricerca in rete» → «Avvia»',
        'cosa' => 'Per ogni articolo con il codice del costruttore nella descrizione cerca in rete la pagina del prodotto: marca, codice del produttore, descrizione e foto, per riconoscerlo in inventario.',
        'come' => 'Un articolo per volta, finché non si raggiunge il numero scelto. Il programma controlla che la pagina sia tra i risultati della ricerca, che contenga il codice, che la foto sia di quella pagina e che le descrizioni abbiano parole in comune: se tutto torna l\'indizio è validato subito, altrimenti va in coda all\'ufficio tecnico.',
        'dati' => 'Descrizione dell\'articolo e codice del costruttore. Nessun dato di persone né di prezzi.', 'web' => 1, 'modello' => 'sonnet', 'costo' => '0,05–0,15 USD per articolo'],
    'art_confronta' => ['nome' => 'Confronto delle foto degli articoli', 'dove' => 'Ricerca dell\'articolo con la foto (richiesta d\'acquisto, gestionale e app) → «🤖 Confronta le foto», solo se la ricerca a parole non ha trovato un articolo sicuro',
        'cosa' => 'Mette la foto che hai fatto accanto alle foto di riferimento (validate dall\'ufficio tecnico) dei candidati migliori, al massimo 5, e dice quale è lo stesso oggetto, con il motivo.',
        'come' => 'Il programma manda solo i candidati che hanno una foto di riferimento. Claude sceglie solo tra quelli o dice che nessuno è lo stesso oggetto. Scegli tu con un clic.',
        'dati' => 'La foto fatta e le foto di riferimento dei candidati, con descrizione, codice e unità di misura. Nessun dato di persone.',
        'web' => 0, 'modello' => 'sonnet', 'costo' => '0,05–0,10 USD'],
    'ddt_leggi' => ['nome' => 'Lettura dei DDT ricevuti', 'dove' => 'Magazzino → Ricevimento merce → DDT → «🤖 Leggi il DDT»',
        'cosa' => 'Legge la foto o il PDF del DDT del fornitore e propone fornitore, numero e data, riferimento al nostro ordine e righe (codice, descrizione, quantità, lotto o codice punzonato).',
        'come' => 'Il fornitore si propone solo se la partita IVA letta è in anagrafica; l\'ordine solo se il numero letto è un ordine aperto di quel fornitore; l\'articolo solo se il codice letto è il codice del fornitore o il nostro codice articolo. Tutto il resto compare come testo letto. Le proposte riempiono la scheda ma non si salvano: il magazziniere controlla con la merce e il DDT sotto gli occhi, corregge e registra.',
        'dati' => 'La foto o il PDF del DDT. Nessun altro dato del gestionale.', 'web' => 0, 'modello' => 'sonnet', 'costo' => '0,01–0,05 USD'],
    'nc_pec' => ['nome' => 'PEC per le non conformità dei fornitori', 'dove' => 'Acquisti → Non conformità fornitori → NC → «🤖 Prepara la bozza con l\'IA»',
        'cosa' => 'Scrive la bozza della PEC al fornitore secondo il caso della P05: formalizza quanto concordato (riconosciuta) oppure contesta la fornitura chiedendo reso e nota di credito (contestata).',
        'come' => 'Il programma manda a Claude solo i dati della NC. Il programma segnala numeri e date della bozza che non sono nei dati. La bozza va nel testo della PEC: la correggi e parte solo quando premi «Invia». In alternativa c\'è il modello fisso, senza IA.',
        'dati' => 'Numero e data della NC, nome del fornitore, DDT e ordine, righe del DDT (articoli, quantità, codici punzonati), anomalia, misure, note degli acquisti. Nessun dato di persone.', 'web' => 0, 'modello' => 'sonnet', 'costo' => '0,01–0,03 USD'],
    'doc_dati' => ['nome' => 'Dati dai documenti del contratto', 'dove' => 'Accordo quadro o attuativo → «Dati letti dai documenti» → file → «🤖 Proponi con l\'IA»',
        'cosa' => 'Legge il testo di un documento della cartella 150 (contratto, verbale, SAL, certificato, CEL, riserva) e propone date, numeri, importi, CIG e CUP, campi del contratto, righe del CEL e riserve, ognuno con la frase del documento.',
        'come' => 'Prima il programma estrae da solo, con regole fisse, quello che si riconosce con certezza. Il pulsante manda a Claude il testo di quel solo documento: ogni valore deve avere le parole esatte del documento, che il programma ritrova nel testo, altrimenti lo scarta. Le proposte compaiono accanto alle altre: niente si scrive finché non premi «Usa».',
        'dati' => 'Il testo del documento (letto dall\'agente della cartella 150, anche con il riconoscimento del testo di Windows) e il nome del file. Nessun altro dato del gestionale.',
        'web' => 0, 'modello' => 'sonnet', 'costo' => '0,01–0,10 USD'],
];
/** Regola che il programma mette in testa a OGNI richiesta all'IA, in ogni punto (politica PR-19: «non inventare nulla»). */
const IA_NON_INVENTARE = "REGOLA ASSOLUTA, PRIMA DI OGNI ALTRA: NON INVENTARE NULLA. Usa solo i dati che ti sono forniti in questo messaggio e, se hai la ricerca web, solo quello che trovi davvero nelle pagine che leggi. Non aggiungere fatti, persone, date, orari, luoghi, numeri, misure, prezzi, codici, marche, articoli di legge o di contratto, sentenze o fonti che non siano nei dati o nelle pagine trovate. Se un'informazione serve ma manca, non supporla: scrivi che manca (nel campo previsto per avvertenze o note). Se non sei sicuro, dillo. È meglio una risposta incompleta che una risposta inventata.";
/** Riferimenti di legge che il programma stesso usa nei modelli delle lettere (non contano come aggiunte dell'IA). */
const IA_RIF_NOTI = ['300/1970', '300', '1970', '7', '4', '2104', '2105', '2106', '2119', '604/1966', '604', '1966', '2016/679', '20'];
const IA_MODELLI = ['opus' => 'claude-opus-5-5', 'sonnet' => 'claude-sonnet-5-5', 'haiku' => 'claude-haiku-5-5'];
/** Prezzi di listino (USD per milione di token: ingresso, uscita) per famiglia di modello; ricerca web 10 USD ogni 1.000 ricerche. */
const IA_PREZZI_BASE = ['opus' => [4, 20], 'sonnet' => [2, 10], 'haiku' => [0.1, 0.5], 'ricerca' => 0.01];

function ia_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS ia_chiamate (id INT AUTO_INCREMENT PRIMARY KEY, azienda_id INT NULL, punto VARCHAR(20) NOT NULL, rif VARCHAR(40) NOT NULL DEFAULT '', utente VARCHAR(60) NOT NULL,
        modello VARCHAR(40) NOT NULL DEFAULT '', token_in INT NOT NULL DEFAULT 0, token_out INT NOT NULL DEFAULT 0, ricerche SMALLINT NOT NULL DEFAULT 0, costo DECIMAL(8,4) NOT NULL DEFAULT 0,
        durata_ms INT NOT NULL DEFAULT 0, esito VARCHAR(10) NOT NULL DEFAULT 'ok', errore VARCHAR(255) NOT NULL DEFAULT '', creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_ia_az (azienda_id, creato), KEY k_ia_punto (punto, creato), CONSTRAINT fk_ia_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE SET NULL,
        CONSTRAINT ck_ia_esito CHECK (esito IN ('ok', 'errore'))) $T");
    if (!colonna_esiste('ia_chiamate', 'scelta')) $pdo->exec("ALTER TABLE ia_chiamate ADD scelta VARCHAR(160) NOT NULL DEFAULT '' AFTER errore");   // v237: cosa ha scelto l'utente dopo la proposta
}
function ia_cfg(): array
{
    $p = json_decode(impostazione('ia_punti', ''), true); $pr = json_decode(impostazione('ia_prezzi', ''), true); $mo = json_decode(impostazione('ia_modelli', ''), true);
    $att = []; $mod = [];
    foreach (IA_PUNTI as $k => $x) { $att[$k] = is_array($p) && isset($p[$k]) ? (int)$p[$k] : 1; $mod[$k] = is_array($mo) && !empty($mo[$k]) ? (string)$mo[$k] : IA_MODELLI[$x['modello']]; }
    return ['chiave' => impostazione('ia_chiave', '') !== '', 'modelli' => $mod, 'punti' => $att,
        'prezzi' => is_array($pr) ? array_replace(IA_PREZZI_BASE, $pr) : IA_PREZZI_BASE, 'limiteMese' => (float)(impostazione('ia_limite_mese', '') ?: 50)];
}
/** Per i riquadri accanto ai pulsanti: punti, cosa fanno, come funzionano, dati inviati, se sono attivi (nessun dato riservato). */
function ia_info(): array
{
    $C = ia_cfg(); $o = [];
    foreach (IA_PUNTI as $k => $x) $o[$k] = ['nome' => $x['nome'], 'cosa' => $x['cosa'], 'come' => $x['come'], 'dati' => $x['dati'], 'web' => $x['web'], 'costo' => $x['costo'],
        'modello' => ia_modello_nome($C['modelli'][$k]), 'attivo' => $C['chiave'] && !empty($C['punti'][$k]) ? 1 : 0];
    return $o;
}
function ia_modello_nome(string $m): string { return preg_match('/^claude-([a-z]+)-(\d+)-(\d+)/', $m, $x) ? 'Claude ' . ucfirst($x[1]) . ' ' . $x[2] . '.' . $x[3] : $m; }
/** Scelta finale dell'utente dopo la proposta (si registra accanto alla chiamata). */
function ia_scelta(int $id, array $u, string $scelta): void
{
    if ($id) db()->prepare('UPDATE ia_chiamate SET scelta = ? WHERE id = ? AND utente = ?')->execute([mb_substr($scelta, 0, 160), $id, mb_substr($u['username'], 0, 60)]);
}
/** v279: intestazioni delle richieste ad Anthropic; con una chiave non legata a un workspace serve l'ID del workspace (impostazione ia_workspace, non segreto). */
function ia_intestazioni(string $k, bool $json = false, ?string $ws = null): array
{
    $h = ['x-api-key: ' . $k, 'anthropic-version: 2023-06-01']; if ($json) $h[] = 'content-type: application/json';
    $w = trim($ws ?? impostazione('ia_workspace', '')); if ($w !== '') $h[] = 'anthropic-workspace-id: ' . $w; return $h;
}
/** v279: «Prova il collegamento»: elenco dei modelli che la chiave può usare (richiesta gratuita), confrontato con i modelli impostati. */
function ia_prova(?string $ws = null): array
{
    if ($ws !== null) { $ws = trim($ws); if ($ws !== '' && !preg_match('/^wrkspc_[A-Za-z0-9]{6,60}$/', $ws)) return ['ok' => false, 'messaggio' => 'L\'ID del workspace inizia con «wrkspc_».']; }
    if (impostazione('ia_chiave', '') === '') return ['ok' => false, 'messaggio' => 'Nessuna chiave inserita.'];
    $ch = curl_init('https://api.anthropic.com/v1/models?limit=100'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => ia_intestazioni(posta_decifra(impostazione('ia_chiave', '')), false, $ws)]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_error($ch); curl_close($ch); $j = is_string($r) ? json_decode($r, true) : null;
    if ($r === false || $code !== 200) { $m = $ce ?: (string)($j['error']['message'] ?? ('HTTP ' . $code));
        $spiega = str_contains($m, 'workspace') ? 'La chiave non è legata a un workspace: inserite l\'ID del workspace qui sotto (Console di Anthropic → Settings → Workspaces, inizia con «wrkspc_»), oppure create una chiave dentro un workspace.'
            : ($code === 401 ? 'Chiave non valida o revocata: inseritene una nuova.' : ($code === 403 ? 'La chiave non ha il permesso: controllate il workspace e i limiti nella Console di Anthropic.' : 'Il server non raggiunge Anthropic o la richiesta è stata rifiutata.'));
        registra('ia_prova', "errore $code: " . mb_substr($m, 0, 200)); return ['ok' => false, 'messaggio' => $spiega, 'dettaglio' => mb_substr($m, 0, 300)]; }
    $ids = array_column($j['data'] ?? [], 'id'); $C = ia_cfg(); $mancano = array_values(array_unique(array_filter($C['modelli'], fn($m) => !in_array($m, $ids, true))));
    registra('ia_prova', 'ok, ' . count($ids) . ' modelli'); return ['ok' => true, 'messaggio' => 'Collegamento riuscito: la chiave funziona.' . ($ws !== null && $ws !== impostazione('ia_workspace', '') ? ' Ora premete «Salva» per usare questo workspace.' : '') . ($mancano ? ' Attenzione: questi modelli impostati non sono disponibili per la chiave: ' . implode(', ', $mancano) . '.' : ''), 'modelli' => $ids, 'mancano' => $mancano];
}
function ia_attivo(string $punto): bool { $c = ia_cfg(); return $c['chiave'] && !empty($c['punti'][$punto]); }
function ia_costo(string $modello, int $in, int $out, int $ric, array $P): float
{
    $f = str_contains($modello, 'haiku') ? 'haiku' : (str_contains($modello, 'sonnet') ? 'sonnet' : 'opus');
    return round($in / 1e6 * $P[$f][0] + $out / 1e6 * $P[$f][1] + $ric * $P['ricerca'], 4);
}
/** Speso nel mese corrente (USD stimati). */
function ia_speso_mese(): float { return (float)db()->query("SELECT COALESCE(SUM(costo), 0) FROM ia_chiamate WHERE creato >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')")->fetchColumn(); }
/**
 * Chiamata all'IA da un punto previsto, su richiesta dell'utente. $contenuto: blocchi del messaggio (testo, documenti PDF).
 * Ritorna ['testo', 'fonti' => [[titolo, url]], 'uso' => [...]]. Errore leggibile se il punto è spento, manca la chiave o si supera il limite di spesa del mese.
 */
function ia_chiama(array $u, ?int $az, string $punto, string $rif, string $system, array $contenuto, bool $web, int $maxTok = 6000): array
{
    if (!isset(IA_PUNTI[$punto])) errore('Questo punto del programma non usa l\'intelligenza artificiale.', 403);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') errore('L\'intelligenza artificiale si usa solo premendo il pulsante.', 405);
    $C = ia_cfg(); if (!$C['chiave']) errore('Intelligenza artificiale non configurata: l\'amministratore inserisce la chiave in Amministrazione → Intelligenza artificiale.');
    if (empty($C['punti'][$punto])) errore('L\'intelligenza artificiale è spenta per «' . IA_PUNTI[$punto]['nome'] . '» (Amministrazione → Intelligenza artificiale).');
    if (ia_speso_mese() >= $C['limiteMese']) errore('Raggiunto il limite di spesa del mese per l\'intelligenza artificiale (' . $C['limiteMese'] . ' USD): l\'amministratore può alzarlo.');
    if (come_sola_visione()) errore('Stai guardando il programma come un altro utente: in sola visione l\'intelligenza artificiale non si usa.');   // v308: costa e scrive il consumo
    $k = posta_decifra(impostazione('ia_chiave', ''));
    $modello = $C['modelli'][$punto];
    $body = ['model' => $modello, 'max_tokens' => $maxTok, 'system' => IA_NON_INVENTARE . "\n\n" . $system, 'messages' => [['role' => 'user', 'content' => $contenuto]]];
    if ($web) $body['tools'] = [['type' => 'web_search_20250305', 'name' => 'web_search', 'max_uses' => 6, 'user_location' => ['type' => 'approximate', 'country' => 'IT', 'timezone' => 'Europe/Rome']]];
    @set_time_limit(300); $t0 = microtime(true); $in = 0; $out = 0; $ric = 0; $testo = ''; $fonti = []; $citati = ''; $err = '';
    for ($giro = 0; $giro < 4; $giro++) {   // con la ricerca web la risposta può arrivare a pezzi (pause_turn): si continua
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 240, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ia_intestazioni($k, true), CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
        $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ce = curl_error($ch); curl_close($ch);
        $j = is_string($r) ? json_decode($r, true) : null;
        if ($r === false || $code !== 200 || !is_array($j)) { $err = $ce ?: ('HTTP ' . $code . ': ' . mb_substr((string)($j['error']['message'] ?? $r), 0, 180)); break; }
        $in += (int)($j['usage']['input_tokens'] ?? 0); $out += (int)($j['usage']['output_tokens'] ?? 0); $ric += (int)($j['usage']['server_tool_use']['web_search_requests'] ?? 0);
        foreach ($j['content'] ?? [] as $b) {
            if (($b['type'] ?? '') === 'text') { $testo .= $b['text']; foreach ($b['citations'] ?? [] as $c) if (!empty($c['url'])) { $fonti[$c['url']] = (string)($c['title'] ?? $c['url']); $citati .= ' ' . ($c['cited_text'] ?? ''); } }
            if (($b['type'] ?? '') === 'web_search_tool_result' && is_array($b['content'] ?? null)) foreach ($b['content'] as $w) if (!empty($w['url'])) $fonti[$w['url']] = $fonti[$w['url']] ?? (string)($w['title'] ?? $w['url']);
        }
        if (($j['stop_reason'] ?? '') !== 'pause_turn') break;
        $body['messages'][] = ['role' => 'assistant', 'content' => $j['content']];
    }
    $costo = ia_costo($modello, $in, $out, $ric, $C['prezzi']);
    db()->prepare('INSERT INTO ia_chiamate (azienda_id, punto, rif, utente, modello, token_in, token_out, ricerche, costo, durata_ms, esito, errore) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$az, $punto, mb_substr($rif, 0, 40), mb_substr($u['username'], 0, 60), $modello, $in, $out, $ric, $costo, (int)((microtime(true) - $t0) * 1000), $err === '' ? 'ok' : 'errore', mb_substr($err, 0, 255)]);
    $cid = (int)db()->lastInsertId();
    if ($err !== '' && in_array($code ?? 0, [401, 403, 404], true))   // v251: chiave revocata, modello ritirato o richiesta non più accettata
        coll_avviso('ia', in_array($code, [401, 403], true) ? 'Chiave non accettata' : 'Modello non disponibile', "Punto «" . (IA_PUNTI[$punto]['nome'] ?? $punto) . "», modello $modello: $err", 'http' . $code . $modello . gmdate('Ymd'));
    if ($err !== '' && str_contains($err, 'workspace')) errore('L\'intelligenza artificiale non risponde: la chiave API non è legata a un workspace. L\'amministratore inserisce l\'ID del workspace in Amministrazione → Intelligenza artificiale (o usa una chiave creata dentro un workspace) e preme «Prova il collegamento».');
    if ($err !== '') errore('L\'intelligenza artificiale non ha risposto: ' . $err);
    return ['testo' => $testo, 'citati' => $citati, 'fonti' => array_map(fn($u, $t) => ['url' => $u, 'titolo' => $t], array_keys($fonti), $fonti), 'uso' => ['id' => $cid, 'in' => $in, 'out' => $out, 'ricerche' => $ric, 'costo' => $costo, 'modello' => $modello]];
}
/**
 * Controllo del programma contro le invenzioni: numeri, date e orari presenti nella proposta dell'IA ma non nei dati che le sono stati dati.
 * Ritorna l'elenco di quello che non si trova (da mostrare all'utente come avviso).
 */
function ia_non_nei_dati(string $proposta, string $dati, array $noti = IA_RIF_NOTI): array
{
    $mesi = ['gennaio' => 1, 'febbraio' => 2, 'marzo' => 3, 'aprile' => 4, 'maggio' => 5, 'giugno' => 6, 'luglio' => 7, 'agosto' => 8, 'settembre' => 9, 'ottobre' => 10, 'novembre' => 11, 'dicembre' => 12];
    $norm = function (string $t) use ($mesi): array {
        $t = mb_strtolower($t); $o = [];
        $t = preg_replace_callback('/\b(\d{1,2})\s+(' . implode('|', array_keys($mesi)) . ')\s+(\d{4})\b/u', fn($m) => (int)$m[1] . '/' . $mesi[$m[2]] . '/' . $m[3], $t);
        $t = preg_replace_callback('/\b(\d{4})-(\d{2})-(\d{2})\b/', fn($m) => (int)$m[3] . '/' . (int)$m[2] . '/' . $m[1], $t);
        $t = preg_replace_callback('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/', fn($m) => (int)$m[1] . '/' . (int)$m[2] . '/' . (strlen($m[3]) === 2 ? '20' . $m[3] : $m[3]), $t);
        $t = preg_replace_callback('/\b(?:ore\s+)?(\d{1,2})[:.](\d{2})\b(?!\/)/', fn($m) => ((int)$m[1] <= 24 && (int)$m[2] < 60) ? (int)$m[1] . ':' . $m[2] : $m[0], $t);
        preg_match_all('/\d+(?:[\/:,+]\d+)*/', $t, $x); foreach ($x[0] as $n) $o[$n] = 1;
        return $o;
    };
    $P = $norm($proposta); $D = $norm($dati); foreach ($noti as $n) $D[$n] = 1;
    $parti = []; foreach (array_keys($D) as $n) foreach (preg_split('/[\/:,+]/', (string)$n) as $p) $parti[$p] = 1;
    $fuori = [];
    foreach (array_keys($P) as $n) { $n = (string)$n; if (isset($D[$n])) continue; if (preg_match('/^\d+$/', $n) && (isset($parti[$n]) || (int)$n <= 3)) continue; $fuori[] = $n; }
    return array_values(array_unique($fuori));
}
/** Parole della proposta che non stanno nei dati (per le descrizioni degli articoli: niente marche, misure o caratteristiche aggiunte). */
function ia_parole_aggiunte(string $proposta, string $dati): array
{
    $tok = function (string $t): array { $t = mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t); $t = preg_replace('/(\d),(\d)/', '$1.$2', $t); $t = preg_replace('/(\d)x(?=\d)/', '$1 ', $t);
        $o = []; foreach (preg_split('/[^a-z0-9.]+/', $t) as $w) { $w = trim($w, '.'); if (strlen($w) >= 2) $o[strlen($w) >= 5 ? substr($w, 0, 4) : $w] = $w; } return $o; };
    $P = $tok($proposta); $D = $tok($dati); $ok = ['cod' => 1, 'conf' => 1, 'tg' => 1, 'mm' => 1, 'cm' => 1, 'kg' => 1, 'pz' => 1, 'per' => 1, 'con' => 1, 'da' => 1, 'di' => 1, 'in' => 1];
    return array_values(array_filter($P, fn($w, $k) => !isset($D[$k]) && !isset($ok[$w]), ARRAY_FILTER_USE_BOTH));
}
function testo_ia(string $t, int $max): string { $t = trim(str_replace("\r", '', $t)); if (mb_strlen($t) > $max) errore("Testo troppo lungo (massimo $max caratteri)."); return $t; }
/** JSON dalla risposta (anche dentro un blocco di codice o con testo attorno). */
function ia_json(string $t): ?array
{
    if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $t, $m)) $t = $m[1]; elseif (preg_match('/\{.*\}/s', $t, $m)) $t = $m[0];
    $j = json_decode($t, true); return is_array($j) ? $j : null;
}

/* ---------------- Amministrazione → Intelligenza artificiale ---------------- */
function ia_api(string $a): void
{
    $u = richiedi_amministratore();
    switch ($a) {
        case 'ia_dati':
            $C = ia_cfg();
            json_out(['cfg' => $C, 'workspace' => impostazione('ia_workspace', ''), 'modelli' => IA_MODELLI, 'regola' => art_regola(), 'punti' => array_map(fn($k, $p) => ['codice' => $k, 'nome' => $p['nome'], 'dove' => $p['dove'], 'cosa' => $p['cosa'], 'come' => $p['come'], 'dati' => $p['dati'], 'web' => $p['web'], 'costo' => $p['costo'], 'attivo' => $C['punti'][$k], 'modello' => $C['modelli'][$k]], array_keys(IA_PUNTI), IA_PUNTI),
                'spesoMese' => ia_speso_mese(),
                'mesi' => db()->query("SELECT DATE_FORMAT(creato, '%Y-%m') mese, COUNT(*) n, SUM(costo) costo, SUM(ricerche) ricerche FROM ia_chiamate GROUP BY mese ORDER BY mese DESC LIMIT 12")->fetchAll(),
                'ultime' => db()->query('SELECT creato, punto, rif, utente, modello, token_in, token_out, ricerche, costo, durata_ms, esito, errore, scelta FROM ia_chiamate ORDER BY id DESC LIMIT 100')->fetchAll()]);
        case 'ia_prova':
            json_out(ia_prova(isset(input()['workspace']) ? (string)input()['workspace'] : null));
        case 'ia_salva':
            $in = input();
            if (array_key_exists('chiave', $in) && trim((string)$in['chiave']) !== '') {
                $k = trim((string)$in['chiave']); if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $k)) errore('La chiave non sembra una chiave API di Anthropic (inizia con «sk-ant-»).');
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_chiave', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([posta_cifra($k)]); registra('ia_chiave', 'impostata');
            }
            if (array_key_exists('workspace', $in)) { $w = trim((string)$in['workspace']); if ($w !== '' && !preg_match('/^wrkspc_[A-Za-z0-9]{6,60}$/', $w)) errore('L\'ID del workspace inizia con «wrkspc_».');
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_workspace', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([$w]); }
            if (!empty($in['togliChiave'])) { db()->exec("UPDATE impostazioni SET valore = '' WHERE chiave = 'ia_chiave'"); registra('ia_chiave', 'tolta'); }
            if (isset($in['modelli']) && is_array($in['modelli'])) { $m = [];
                foreach (IA_PUNTI as $k => $x) { $v = trim((string)($in['modelli'][$k] ?? '')); if ($v === '') continue; if (!preg_match('/^claude-[a-z0-9.\-]{3,40}$/', $v)) errore('Modello non valido.'); $m[$k] = $v; }
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_modelli', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($m)]); }
            if (isset($in['regola'])) db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('art_regola', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([testo_ia((string)$in['regola'], 6000)]);
            if (isset($in['limiteMese'])) db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_limite_mese', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([(string)max(0, min(10000, (float)$in['limiteMese']))]);
            if (isset($in['punti']) && is_array($in['punti'])) { $p = []; foreach (IA_PUNTI as $k => $x) $p[$k] = empty($in['punti'][$k]) ? 0 : 1;
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_punti', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($p)]); }
            if (isset($in['prezzi']) && is_array($in['prezzi'])) { $p = IA_PREZZI_BASE; foreach (['opus', 'sonnet', 'haiku'] as $f) if (isset($in['prezzi'][$f])) $p[$f] = [max(0, (float)$in['prezzi'][$f][0]), max(0, (float)$in['prezzi'][$f][1])];
                if (isset($in['prezzi']['ricerca'])) $p['ricerca'] = max(0, (float)$in['prezzi']['ricerca']);
                db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('ia_prezzi', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($p)]); }
            registra('ia_cfg', 'impostazioni dell\'intelligenza artificiale'); json_out(['ok' => true]);
    }
}
