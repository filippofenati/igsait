<?php
/**
 * Istruzioni operative della Documentazione aziendale (v203): dettaglio dei moduli principali sotto le procedure PR-03 (Facility: contratti, canoni
 * e budget ore, rilevazione mensile delle ore, ore extra con richieste e rapportini e copertura dei costi) e PR-04 (Strade: squadre tipo,
 * programmazione, segnaletica e cantierizzazione, prestazioni, costi e contabilità del cantiere). Stessa struttura delle procedure (docaz_procedura).
 */
declare(strict_types=1);

const DOCAZ_ISTRUZIONI = [
// v270: contratti della divisione Strade (archivio della cartella 150, dati del contratto, SOA e CPV, dati ANAC, flusso esecutivo)
'IO-02.1' => ['padre' => 'PR-02', 'titolo' => 'Strade: archivio della cartella 150, dati del contratto, SOA, CPV e dati ANAC', 'funzioni' => ['str_contratti', 'str_importi'],
    'input' => 'Cartella 150_Cantieri sul server dell\'ufficio, contratti e bandi, dati aperti di ANAC (categorie delle opere, CIG, aggiudicatari)', 'output' => 'Indice dei documenti per contratto, documenti mancanti, dati del contratto d\'appalto, categorie SOA e CPV di accordi quadro e attuativi',
    'scopo' => 'Avere per ogni accordo quadro e attuativo i dati che servono a controlli, termini e qualificazione (SOA, CPV, importi, pagamenti, tempi, garanzie, figure) e sapere dove sono i suoi documenti, senza ricopiare i file nel gestionale.',
    'campo' => 'Accordi quadro e attuativi della divisione Strade e autostrade.',
    'rif' => ['PR-02', 'IO-02.2 Eventi, scadenze e solleciti dei contratti', 'D.Lgs. 36/2023 allegato II.12 (categorie e classifiche SOA)', 'Regolamento CE 213/2008 (vocabolario CPV)'],
    'modalita' => [
        ['Archivio della cartella 150', ['L\'agente dedicato sul PC della control room legge la cartella 150_Cantieri in sola lettura e manda al gestionale solo l\'indice (cartelle, nomi, date, impronte): i file restano sul server. Prima lettura di continuo, poi di notte per i file nuovi o cambiati (Strade e autostrade → Anagrafiche → Archivio cartella 150).',
            'Le cartelle con il codice del contratto nel nome (es. 063.001_…) si collegano da sole; le altre si collegano a mano in «Cartelle da collegare», con le proposte da CIG o codice del committente.',
            '«Cerca» trova i file per parole, sezione, contratto, tipo e periodo; «Copia percorso» apre il file in ufficio da Esplora risorse. «Documenti mancanti» elenca per contratto le sezioni attese senza file; le sezioni attese le sceglie l\'amministratore in «Scansione». «Doppioni» mostra i file identici: la pulizia sul server si decide a parte, il gestionale non cancella nulla.']],
        ['Dati del contratto d\'appalto', ['Nella scheda dell\'accordo quadro e dell\'attuativo (Accordi quadro, attuativi e ODL) il riquadro «Dati del contratto d\'appalto, SOA e CPV» raccoglie identificazione, importi, pagamenti (anche l\'autorizzazione a fatturare, per esempio Autostrade per l\'Italia), tempi e penali, garanzie, revisione prezzi, chiusura, figure della stazione appaltante (RUP, direttore dei lavori, coordinatore della sicurezza, collaudatore) e il nostro capo cantiere.',
            'L\'attuativo non ricopia l\'accordo quadro: un campo vuoto vale quello dell\'accordo quadro (scritto in grigio); categorie, CPV e figure valgono quelle dell\'accordo quadro finché l\'attuativo non ne ha di proprie.',
            'Categorie SOA: una sola prevalente, le altre scorporabili o subappaltabili, con classifica richiesta e importo. CPV: uno principale, gli altri secondari, cercati nel vocabolario ufficiale.']],
        ['Dati di ANAC', ['Il sito di ANAC non accetta letture automatiche: i file pubblici si scaricano dal browser da dati.anticorruzione.it/opendata e si caricano in Strade e autostrade → Anagrafiche → Dati ANAC dei contratti → «Carica file di ANAC» (anche zip, anche più file insieme). Il file si legge nel browser; al gestionale arrivano solo le righe dei nostri CIG.',
            'File: «categorie-opera» completo (categorie SOA per CIG: il più importante); CIG mensili degli anni dei contratti (CPV, oggetto, importo, CIG dell\'accordo quadro); «aggiudicatari» (per riconoscere i subappalti). Poi, quando ci sono contratti nuovi, gli aggiornamenti mensili.',
            'Con la spunta «solo da applicare, diversi o da verificare» si vedono i contratti che richiedono attenzione. «Applica» o «Applica tutte le proposte» aggiungono categorie e CPV solo dove il contratto non ne ha: quello scritto a mano non si tocca. Classifica e importo per categoria si completano a mano dal bando.',
            'Da verificare a mano: contratti in cui IGSA non risulta aggiudicataria (subappalti: le categorie sono dell\'appalto principale), attuativi per cui ANAC indica un accordo quadro diverso, righe «diverso da quello scritto», contratti senza CIG valido.']]],
    'registrazioni' => [['Indice della cartella 150 e scansioni', 'Archivio cartella 150', 'Sistema (agente)', 'Finché il file esiste'], ['Dati del contratto, SOA, CPV, figure', 'Scheda del contratto', 'Ufficio contratti', 'Permanente'],
        ['Dati ANAC dei nostri CIG e file caricati', 'Dati ANAC dei contratti', 'Ufficio contratti', 'Fino al caricamento successivo']],
    'indicatori' => 'docaz_ind_io021'],
'IO-02.2' => ['padre' => 'PR-02', 'titolo' => 'Strade: eventi, scadenze e solleciti dei contratti', 'funzioni' => ['str_contratti', 'pec'],
    'input' => 'Eventi del contratto (consegna, SAL, certificati, ultimazione, collaudo o CRE, CEL…) con i documenti, dati del contratto d\'appalto', 'output' => 'Scadenze calcolate, promemoria interni, solleciti formali e messe in mora inviati per PEC',
    'scopo' => 'Non perdere nessun termine del contratto: ogni passo dal contratto al CEL ha la sua scadenza, un promemoria interno e, se serve, il sollecito alla stazione appaltante preparato da un modello approvato.',
    'campo' => 'Accordi quadro e attuativi non conclusi della divisione Strade e autostrade.',
    'rif' => ['PR-02', 'IO-02.1', 'D.Lgs. 36/2023 artt. 115, 116, 117, 125, 126 e allegato II.14 (da verificare sul testo vigente)', 'Modulo PEC'],
    'modalita' => [
        ['Eventi', ['Nella scheda del contratto, riquadro «Eventi del contratto e scadenze» → «+ Evento»: tipo, data, numero, importo e, per certificato, autorizzazione a fatturare, fattura e incasso, il SAL a cui si riferiscono; il documento si collega cercandolo per nome tra i file della cartella 150 del contratto.',
            'Per i contratti già in corso si registrano subito gli ultimi eventi (consegna, SAL non ancora pagati, ultimazione), così i termini partono.']],
        ['Scadenze', ['Strade e autostrade → Anagrafiche → Scadenze dei contratti: ogni passo aperto con la scadenza (giorni del contratto, altrimenti quelli di base), i giorni mancanti o di ritardo e lo stato dei solleciti. Quando arriva il documento atteso, «Registra la chiusura».',
            'Giorni e regole dei solleciti si cambiano in «Giorni e solleciti» (amministratore), senza toccare il programma.']],
        ['Promemoria e solleciti', ['Livello 1, promemoria interno: parte da solo una volta al giorno come notifica al capo cantiere (dai dati del contratto, se ha un utente), all\'ufficio contratti e all\'amministrazione scelti in «Destinatari interni».',
            'Livelli 2 e 3, sollecito formale e messa in mora: «Prepara» compila il modello approvato con i dati del contratto e lo apre nel modulo PEC, già collegato al contratto; si controlla, si completa e si invia. Il sollecito risulta inviato quando parte la PEC. Nessun invio automatico verso la stazione appaltante.']],
        ['Modelli di lettera', ['In «Modelli di lettera» le bozze con i segnaposto; chi gestisce i contratti le modifica, l\'amministratore delegato (utente amministratore) le approva. Ogni modifica toglie l\'approvazione; un modello non approvato non si usa.']]],
    'registrazioni' => [['Eventi del contratto con i documenti', 'Scheda del contratto', 'Ufficio contratti', 'Permanente'], ['Promemoria e solleciti (preparati e inviati)', 'Scadenze dei contratti', 'Sistema / ufficio contratti', 'Permanente'],
        ['PEC inviate', 'Modulo PEC', 'Ufficio contratti', 'Conservazione PEC'], ['Modelli con approvazione', 'Modelli di lettera', 'Amministratore delegato', 'Permanente']],
    'indicatori' => 'docaz_ind_io022'],
'IO-03.1' => ['padre' => 'PR-03', 'titolo' => 'Facility: contratti, canoni, budget ore e rate', 'funzioni' => ['contratti', 'anagrafiche', 'canoni_importi', 'rate'],
    'input' => 'Contratto firmato con il cliente', 'output' => 'Cantieri con canoni, budget ore, personale previsto e rate da fatturare',
    'scopo' => 'Descrivere come si traduce un contratto della Facility in dati che governano il lavoro e la fatturazione: cantieri, canoni, budget ore, personale previsto, budget dei materiali e rate. Sono il «previsto» con cui si confrontano ore e costi effettivi.',
    'campo' => 'Tutti i cantieri della divisione Facility Management.',
    'rif' => ['PR-02 Contratti', 'PR-03 Erogazione dei servizi Facility', 'IO-03.2 Rilevazione mensile delle ore', 'IO-03.3 Ore extra e copertura dei costi'],
    'modalita' => [
        ['Cantieri e tipologie', ['Ogni cantiere ha cliente, cliente di fatturazione, destinazione (sede o reparto del cliente), servizio, area, periodo di attività, regola dei festivi e uno o più centri di costo di Project.',
            'La tipologia stabilisce come il cantiere entra nei conteggi:',
            '«ordinario» e «periodico»: hanno canoni e budget ore e compaiono nella rilevazione con il previsto;',
            '«extra»: raccoglie le ore dei lavori non compresi nei canoni; non ha previsto e compare nella rilevazione solo quando gli si aggiungono persone o ore (IO-03.3);',
            '«generale»: raccoglie solo costi e ricavi comuni di un centro di costo di livello superiore di Project (spese generali del ramo); non ha canoni né budget né persone e non compare nella rilevazione.']],
        ['Canoni', ['Sotto il contratto si registra un canone per ogni cantiere e servizio: descrizione, importo mensile, frequenza, modalità di fatturazione, conto di ricavo dell\'analitica (obbligatorio), inizio e fine.',
            'Un contratto può avere più cantieri e un cantiere più canoni; il cliente di fatturazione del contratto prevale su quello dei cantieri e tutti i cantieri di un contratto devono avere lo stesso cliente di fatturazione.']],
        ['Budget ore', ['Ogni canone ha uno o più budget ore, con periodo e ore di ogni giorno su un mese teorico di 28 giorni (4 settimane), che si ripete nel calendario reale: così si descrivono servizi con frequenze diverse per settimana.',
            'Le domeniche non sono lavorative. Nei festivi (nazionali e locali, compresi i patroni indicati per cantiere) si applica la regola del cantiere: «Previsto» (le ore restano), «No previsto» (le ore non si fanno), «Recupero giorno precedente» o «Recupero giorno successivo» (le ore si spostano al primo giorno lavorativo prima o dopo).',
            'Più budget dello stesso cantiere si rilevano «separati» (ognuno con la sua riga e i suoi dipendenti) oppure «insieme a» un altro budget (una sola riga con il totale e il dettaglio richiudibile).']],
        ['Personale previsto', ['Le persone previste sul cantiere (assunzioni) hanno periodo, ore per giorno sul mese teorico e il budget su cui contano; una persona può contare su più budget sommati. È la base delle righe della rilevazione mensile.']],
        ['Budget dei materiali', ['Per cantiere e anno si indica il budget mensile di materiali e prodotti per articolo (con la voce di spesa dell\'articolo): serve al confronto con i costi reali.']],
        ['Rate e report', ['Le rate da fatturare si generano dai canoni: canone mensile pieno, oppure, nei mesi non interi, quota parte = canone ÷ ore di budget del mese × ore di budget dei giorni coperti (senza budget sui giorni di calendario), più la maggiorazione percentuale per i costi non frazionabili del contratto (base dell\'azienda modificabile), mai oltre il canone. Il calcolo è salvato con la rata.',
            'Una rata fatturata registra numero e data della fattura; una fattura non può comprendere clienti di fatturazione diversi.',
            'Il report del contratto (solo ore oppure ore e canone, con la resa oraria = canone ÷ ore medie mensili di budget) e l\'Excel di canoni, budget e assunzioni si inviano al cliente; il ruolo «gestore» non vede mai i dati economici.']]],
    'registrazioni' => [['Cantieri con tipologia, regola dei festivi e centri di costo', 'Anagrafiche → Cantieri', 'Gestore / direzione', 'Permanente, con storico delle modifiche'], ['Canoni, budget ore, personale previsto', 'Contratto', 'Commerciale / gestore', 'Permanente'],
        ['Budget dei materiali', 'Operativo → Budget materiali', 'Gestore', '10 anni'], ['Rate con il calcolo', 'Contabilità → Rate', 'Amministrazione', '10 anni']],
    'indicatori' => 'docaz_ind_io031'],

'IO-03.2' => ['padre' => 'PR-03', 'titolo' => 'Facility: rilevazione mensile delle ore e controllo del budget', 'funzioni' => ['rilevazione', 'rilevazione_controllo', 'paghe'],
    'input' => 'Budget ore e personale previsto, ore lavorate, assenze', 'output' => 'Ore effettive per persona e giorno, scostamenti dal budget, mese controllato, ore per le paghe, costo orario reale',
    'scopo' => 'Descrivere come si registrano ogni mese le ore effettive dei cantieri della Facility, come si controllano rispetto al budget e come diventano ore per le paghe e base del costo del personale.',
    'campo' => 'Cantieri ordinari, periodici ed extra della Facility; tutti i gestori e chi controlla.',
    'rif' => ['IO-03.1 Contratti, canoni e budget ore', 'PR-09 Gestione del personale'],
    'modalita' => [
        ['Griglia del mese', ['Per ogni cantiere e mese il programma propone la griglia: una riga per persona prevista (dal personale previsto e dai budget), una colonna per giorno. La riga «Budget previsto» (P) è la somma dei budget attivi nel mese, con la regola dei festivi del cantiere.',
            'Il gestore scrive le ore effettive (A) di ogni persona e giorno; dove scrive nulla vale il previsto della persona. Un codice di giustificativo (ferie, malattia, permesso…) vale come assenza di giornata per tutti i cantieri della persona.',
            'Se lavora una persona non prevista, il gestore la aggiunge nel mese scegliendo la riga di budget su cui conta (o «Altre righe»).',
            'Le ore collegate a un rapportino già fatturabile o fatturato non si possono più modificare (IO-03.3).']],
        ['Scostamenti', ['Per ogni giorno e riga di budget il programma calcola A − P: positivo (rosso) è uno sforamento del budget, negativo (verde) un risparmio. Gli sforamenti si giustificano nelle note o si collegano a richieste extra se sono lavori extra.',
            'I budget rilevati «insieme» mostrano lo scostamento sul totale.']],
        ['Stati e chiusura del mese', ['Lo stato del cantiere nel mese è «da inserire», poi «inserito» quando il gestore ha completato le ore, poi «controllato» quando chi ha il permesso di controllo le ha verificate.',
            'Uscendo da «da inserire» il programma salva una fotografia del mese (previsto, righe, gruppi): le modifiche successive all\'anagrafica (budget, canoni) non cambiano più i mesi chiusi.',
            'Solo le ore dei cantieri «controllati» vanno nelle ore per le paghe (Personale → Ore paghe), che l\'ufficio paghe esporta per il consulente del lavoro.']],
        ['Costo del personale', ['Ogni mese l\'ufficio paghe carica il costo mensile di ogni dipendente (a mano o da Excel per codice fiscale). Il programma calcola il costo orario reale = costo del mese ÷ ore lavorate nel mese su tutti i cantieri, e il costo orario medio del mese.',
            'Il costo orario reale valorizza la manodopera di ogni cantiere nel confronto tra previsto e consuntivo (IO-03.3).']]],
    'stati' => ['Stati del cantiere nel mese' => 'DOCAZ_STATI_RILEVAZIONE'],
    'registrazioni' => [['Ore per persona e giorno, righe aggiunte, note', 'Rilevazione ore', 'Gestore del cantiere', '10 anni'], ['Stato del mese con fotografia', 'Rilevazione ore', 'Gestore / chi controlla', '10 anni'],
        ['Costo mensile per dipendente', 'Personale → Costo del personale', 'Ufficio paghe', '10 anni'], ['Ore per le paghe', 'Personale → Ore paghe', 'Ufficio paghe', '10 anni']],
    'indicatori' => 'docaz_ind_io032'],

'IO-03.3' => ['padre' => 'PR-03', 'titolo' => 'Facility: ore extra, richieste extra, rapportini e copertura dei costi', 'funzioni' => ['richieste', 'rapportini', 'rap_fatturabile', 'rap_fatturato', 'prj_analitica', 'paghe'],
    'input' => 'Lavori extra richiesti, ore extra rilevate, costi del personale e di Project', 'output' => 'Ogni ora extra collegata a una richiesta fatturata, margini per cantiere',
    'scopo' => 'Garantire che ogni ora di lavoro non compresa nei canoni sia collegata a una richiesta extra rendicontata e fatturata (o a una segnalazione, se non fatturabile), e che per ogni cantiere i ricavi coprano tutti i costi.',
    'campo' => 'Cantieri e richieste extra della Facility; controllo economico dei cantieri.',
    'rif' => ['PR-03', 'PR-13 Segnalazioni', 'PR-14 Richieste per email', 'IO-03.2 Rilevazione delle ore'],
    'modalita' => [
        ['Dalla richiesta al lavoro', ['Ogni lavoro extra ha una richiesta extra (da preventivo accettato, da segnalazione a carico del cliente, da email o inserita a mano) con cliente, cantiere, destinazione, servizio, descrizione, categoria, importo concordato o budget ore.',
            'Le ore di chi esegue il lavoro si scrivono nella rilevazione sul cantiere di tipo «extra» del cliente (IO-03.2).']],
        ['Collegamento delle ore ai rapportini', ['Per ogni intervento si crea il rapportino della richiesta (o della segnalazione) e si collegano le celle della rilevazione (persona, giorno, ore) che lo hanno eseguito.',
            'Per passare il rapportino a «eseguito» serve il PDF del rapportino firmato; a «fatturabile» le ore collegate si bloccano; a «fatturato» si registrano numero e data della fattura.',
            'Le ore collegate a una segnalazione non si fatturano: se il cliente deve pagarle si crea la richiesta extra collegata.']],
        ['Controllo delle ore non collegate', ['Il riepilogo «Ore extra» mostra per cliente, destinazione e cantiere extra, per mese o anno, le ore extra caricate, quelle collegate a richieste, quelle non collegate (in rosso) e la percentuale collegata.',
            'Ogni ora non collegata è un costo non remunerato: il gestore la collega alla richiesta giusta o ne apre una nuova; la direzione verifica il riepilogo ogni mese prima della fatturazione.']],
        ['Rendicontazione e valore della richiesta', ['La richiesta si rendiconta a righe: articoli e servizi con quantità e prezzo presi dai listini disponibili (del cantiere o del cliente) oppure righe libere, con data di esecuzione e note. Il valore della richiesta è il totale della rendicontazione, altrimenti l\'importo concordato.',
            'Quando un rapportino della richiesta è in fatturazione la rendicontazione non è più modificabile.']],
        ['Copertura dei costi: previsto e consuntivo', ['Il confronto preventivo/consuntivo (Analitica) unisce cantieri e centri di costo di Project collegati e, per il periodo scelto, calcola:',
            'ricavi previsti: canoni attivi nel mese e valore delle richieste extra nel mese di chiusura dei loro rapportini;',
            'manodopera prevista: ore effettive della rilevazione × costo orario reale di ogni persona (medio del mese se manca), più le ore di budget non coperte × costo medio;',
            'materiali previsti: budget dei materiali del cantiere;',
            'consuntivo da Project: ricavi, costo del personale e altri costi per voce di spesa e conto dell\'analitica (le voci di spesa non ancora convertite sono evidenziate);',
            'margine previsto e margine effettivo per cantiere, con il dettaglio per voce ed Excel.',
            'I cantieri con margine negativo o con manodopera senza costo si analizzano nel riesame (prezzi, budget, ore extra non fatturate).']]],
    'stati' => ['Stati del rapportino' => 'DOCAZ_STATI_RAPPORTINO'],
    'registrazioni' => [['Richieste extra con rendicontazione', 'Operativo → Richieste extra', 'Gestore', '10 anni'], ['Collegamenti tra ore e rapportini', 'Rilevazione ore e rapportini', 'Gestore', '10 anni'],
        ['Rapportini con PDF firmato e dati di fattura', 'Rapportini', 'Gestore, amministrazione', '10 anni'], ['Analitica di Project importata', 'Analitica Project', 'Amministrazione', '10 anni']],
    'indicatori' => 'docaz_ind_io033'],

'IO-04.1' => ['padre' => 'PR-04', 'titolo' => 'Strade: squadre tipo', 'funzioni' => ['str_programma'],
    'input' => 'Tipi di lavorazione, personale e mezzi dell\'area', 'output' => 'Squadre tipo con titolari e sostituti per posto, pronte per la programmazione',
    'scopo' => 'Definire le squadre standard per tipo di lavorazione e area, con i sostituti, per programmare più in fretta squadre complete e idonee.',
    'campo' => 'Aree della divisione Strade e autostrade.',
    'rif' => ['PR-04', 'IO-04.2 Programmazione delle squadre'],
    'modalita' => [
        ['Tipi di lavorazione', ['I tipi di lavorazione (per esempio sfalcio, segnaletica orizzontale, pulizia, chiusure) si definiscono in tabella e si indicano su ogni cantiere.']],
        ['Composizione', ['Per area e tipo di lavorazione si crea la squadra tipo: nome, descrizione, turno, orario; si trascinano i titolari con i ruoli di sicurezza e i mezzi e attrezzature con chi li guida.',
            'Per ogni posto si indicano i sostituti in ordine di preferenza.',
            'Le squadre tipo si possono duplicare e disattivare.']],
        ['Controlli', ['Il programma applica alla squadra tipo gli stessi controlli della programmazione, alla data di oggi: contratto, documenti scaduti, formazione, attestati per i ruoli, scadenze e anomalie dei mezzi, abilitazioni di chi guida; anche sui sostituti, con le abilitazioni per i mezzi del titolare.',
            'Segnala inoltre persone o mezzi presenti in più squadre tipo dello stesso tipo e area, ruoli richiesti mancanti e posti senza sostituto.']],
        ['Uso nella programmazione', ['Nella squadra di un cantiere con tipo di lavorazione, «Usa la squadra tipo» propone prima quelle dell\'area. Per ogni posto prende il titolare o il primo sostituto disponibile quel giorno (non in altre squadre, non impegnato nel calendario, senza errori nei controlli con quel cantiere); i ruoli del posto; i mezzi non già programmati con chi li guida (il sostituto prende i mezzi del titolare); descrizione, turno e orario se vuoti.',
            'Il programma mostra il rapporto delle sostituzioni fatte.']]],
    'registrazioni' => [['Squadre tipo con membri, sostituti e mezzi', 'Operativo → Squadre tipo', 'Programmatore', 'Finché in uso']],
    'indicatori' => 'docaz_ind_io041'],

'IO-04.2' => ['padre' => 'PR-04', 'titolo' => 'Strade: programmazione delle squadre', 'funzioni' => ['str_programma', 'app_programmazione'],
    'input' => 'Cantieri con ODL, squadre tipo, persone e mezzi disponibili, impegni del calendario', 'output' => 'Programma del giorno validato, visibile nell\'app, con documenti e materiali',
    'scopo' => 'Descrivere nel dettaglio come si programma il lavoro giornaliero delle squadre e quali controlli garantiscono che persone e mezzi siano idonei e disponibili.',
    'campo' => 'Tutti i cantieri e le aree della divisione Strade.',
    'rif' => ['PR-04', 'IO-04.1 Squadre tipo', 'IO-04.3 Segnaletica', 'PR-06 Magazzino', 'PR-10 Formazione'],
    'modalita' => [
        ['Composizione della squadra', ['Il programma del giorno è un documento per data e area. Per ogni squadra si indicano cantiere (con committente, AQ, attuativo, ODL), descrizione dei lavori, turno, orario, inizio e fine dei lavori (data e ora: senza data la fine è nello stesso giorno, o il giorno dopo per i turni notturni), strada, carreggiata, corsia e km.',
            'Persone, mezzi e attrezzature si trascinano dagli elenchi dell\'area; i segni accanto ai nomi indicano chi è già in un\'altra squadra o impegnato nel calendario (corsi, visite, eventi dei mezzi). Si può partire dalla squadra tipo o copiare il giorno precedente.',
            'Per ogni persona si indicano i ruoli di sicurezza (preposto, caposquadra, operatore, addetti…); per ogni mezzo chi lo guida.',
            'Il materiale necessario si elenca sulla squadra (articolo di magazzino o descrizione libera, quantità).']],
        ['Controlli automatici', ['Per ogni persona: contratto in vigore alla data (assunzione, scadenza, cessazione), idoneità sanitaria, documenti scaduti, formazione generale e specifica, attestati richiesti dai ruoli assegnati, permesso a manovre se richiesto dal contratto del cantiere, documenti richiesti dall\'accordo quadro (BAW), abilitazioni per i mezzi e le attrezzature che guida.',
            'Per ogni mezzo: documenti e scadenze (revisione, assicurazione, verifiche), anomalie aperte con mezzo fermo, documenti richiesti dall\'accordo quadro.',
            'Gli errori impediscono la validazione; gli avvisi restano visibili e si accettano consapevolmente.']],
        ['Validazione e comunicazione', ['Per i committenti che non richiedono il SIV la validazione è in un passo. Per quelli che lo richiedono: validazione provvisoria, richiesta di apertura SIV via email dal programma (destinatari proposti dal committente, modificabili), numero SIV scritto sulla squadra, validazione definitiva (IO-04.3).',
            'Solo dopo la validazione definitiva il programma è visibile nell\'app ai membri della squadra, con i documenti della squadra, del cantiere, dell\'accordo quadro, dell\'attuativo e dell\'ODL e il foglio della segnaletica.',
            'Alla validazione il materiale diventa una richiesta al magazzino dell\'area (PR-06).',
            'Il programma si stampa per area e giorno con squadre, persone, mezzi, segnaletica e indicazioni.']],
        ['Modifiche e registro', ['Ogni validazione, presa in carico, modifica e richiesta SIV è nel registro della programmazione con data e utente; il documento conserva le versioni.',
            'Se una squadra cambia dopo la presa in carico del preposto, i membri ricevono l\'avviso e il preposto deve riprendere in carico.']]],
    'registrazioni' => [['Programma del giorno con squadre, persone, mezzi, ruoli e materiali', 'Operativo → Programmazione', 'Programmatore', 'Permanente'], ['Versioni e registro della programmazione', 'Operativo → Registro', 'Automatica', 'Permanente'], ['Richieste SIV inviate', 'Squadra', 'Programmatore', 'Permanente']],
    'indicatori' => 'docaz_ind_strade'],

'IO-04.3' => ['padre' => 'PR-04', 'titolo' => 'Strade: segnaletica e cantierizzazione', 'funzioni' => ['str_segnaletica', 'str_programma', 'str_cantieri'],
    'input' => 'Schemi segnaletici dei committenti, dati del tratto, km e carreggiata del lavoro', 'output' => 'Schema scelto, punti dei cartelli con km e coordinate, indicazioni di sicurezza, SIV, foglio della segnaletica',
    'scopo' => 'Descrivere come si sceglie lo schema segnaletico e si posizionano i cartelli del cantiere stradale, in conformità al disciplinare del committente e al D.I. 22/01/2019, e come queste informazioni arrivano alla squadra.',
    'campo' => 'Cantieri su strade e autostrade in presenza di traffico.',
    'rif' => ['D.I. 22/01/2019 (segnaletica dei cantieri stradali)', 'Disciplinari e schemi segnaletici dei committenti', 'PR-04', 'IO-04.2 Programmazione'],
    'modalita' => [
        ['Anagrafiche', ['Per ogni committente si archiviano i documenti con gli schemi segnaletici (codice, revisione, data) e, per ogni schema, codice, descrizione, pagina, immagine, tipologia, sede, corsie e corsie chiuse, intervento (fisso o mobile), durata, condizioni, distanza del cartello «lavori in corso» e posizione dei punti sull\'immagine.',
            'Ogni strada o autostrada ha i suoi committenti, il verso dei km crescenti (Nord, Sud, Est, Ovest) e i cippi; nei campi strada di cantiere, programmazione e prestazione si vedono solo le strade del committente.',
            'Nella scheda del committente si indica se usa il portale Autostrade (AGE) e se richiede il SIV, con l\'email proposta per la richiesta.']],
        ['Posizione del lavoro', ['Su cantiere, squadra e prestazione si indicano strada, carreggiata, corsia interessata e punto di lavoro (km); le coordinate si calcolano dai km dal portale Autostrade, o da OpenStreetMap per gli altri committenti.',
            'La corsia si indica nella descrizione dei lavori con la regola: corsia 1 = marcia, ultima = sorpasso, intermedie = centrali.']],
        ['Scelta dello schema', ['Il pulsante «Segnaletica» della squadra analizza il tratto sul portale (numero di corsie, emergenza presente, ridotta o assente, larghezza, svincoli, gallerie) e la descrizione dei lavori (corsia interessata, cantiere fisso o mobile) e propone gli schemi più adatti con il motivo; i criteri si correggono e resta la scelta libera tra tutti gli schemi del committente.']],
        ['Posizionamento dei cartelli', ['Il programma calcola nel verso di marcia: fine del cantiere (lavoro + 50 m), ultima freccia della testata (lavoro − 200 m), cartello «lavori in corso» (testata − distanza dello schema, 800 m se lo schema non la indica), cartello «favorire il rientro» (− 1000 m), mezzo integrativo (− 200 m).',
            'Se un ostacolo (curva sotto il raggio minimo, dosso, galleria, corsie di immissione o uscita) è a meno di 400 m prima della testata, la testata si anticipa prima dell\'ostacolo con un margine e il controllo si ripete; il programma avvisa se un cartello cade su un ostacolo e indica la piazzola vicina al mezzo integrativo.',
            'Tutte le distanze sono parametri modificabili (Tabelle → Strade e autostrade); i punti calcolati si possono correggere a mano.',
            'Le indicazioni di posizionamento e di sicurezza (curve, dossi, svincoli, piazzole, ponti, gallerie, fine delle corsie di accelerazione, tratti senza emergenza, cambi di corsie, pannelli a messaggio variabile, altri cantieri SIV aperti) si propongono dal portale con il km; quelle critiche e di sicurezza sono scelte in automatico, le altre a mano; se ne possono aggiungere.',
            'Per il margine sinistro (spartitraffico) il programma elenca i tipi di barriera dal «lavori in corso» alla testata, per scegliere i supporti dei cartelli.',
            'Per i committenti senza portale il posizionamento è manuale.']],
        ['SIV e comunicazione alla squadra', ['Per i committenti che lo richiedono, la richiesta di apertura SIV è un\'email già compilata (impresa, cantiere, data e ora, turno, strada, carreggiata, corsia, km dei punti, schemi, lavori, preposto), modificabile prima dell\'invio; il numero SIV ricevuto si scrive sulla squadra e passa alla prestazione.',
            'L\'anteprima e la stampa mostrano lo schema con i km dei punti, i cartelli come nel disciplinare, la tabella dei punti con km e coordinate, le barriere e le indicazioni scelte (critiche in rosso).',
            'Nell\'app il preposto trova il foglio della segnaletica, consultabile anche senza rete; aprirlo vale come apertura degli schemi per la presa in carico ed è registrato.',
            'I km stimati dal portale vanno sempre verificati sul posto dal preposto.']]],
    'registrazioni' => [['Schemi segnaletici dei committenti', 'Tabelle → Schemi segnaletici', 'Ufficio tecnico', 'Permanente, per revisione'], ['Schema scelto, punti, indicazioni, barriere per squadra', 'Programmazione', 'Programmatore / capo cantiere', 'Permanente'],
        ['Richiesta e numero SIV', 'Squadra e prestazione', 'Programmatore', 'Permanente'], ['Apertura del foglio della segnaletica', 'Registro delle prese in carico', 'Automatica (app)', 'Permanente']],
    'indicatori' => 'docaz_ind_io043'],

'IO-04.4' => ['padre' => 'PR-04', 'titolo' => 'Strade: prestazioni, costi e contabilità del cantiere', 'funzioni' => ['str_prestazioni', 'str_controlroom', 'str_tariffe', 'str_costi', 'str_documenti', 'str_importi'],
    'input' => 'Prestazioni, ore scelte, costi orari, materiali, listini del committente', 'output' => 'Costi del cantiere completi, contabilità per giorno, SAL e fatture, margine',
    'scopo' => 'Garantire che tutti i costi di ogni cantiere stradale (manodopera, mezzi, attrezzature, materiali, noleggi) siano registrati e che ogni costo sia contabilizzato sulle voci di elenco prezzi del committente, fino a SAL e fattura, misurando il margine.',
    'campo' => 'Cantieri della divisione Strade e autostrade.',
    'rif' => ['PR-02 Contratti (accordi quadro, attuativi, ODL e listini)', 'PR-04', 'PR-06 Magazzino', 'PR-07 Mezzi'],
    'modalita' => [
        ['Prestazione', ['Per ogni giorno e cantiere si compila uno o più documenti prestazione (mai su più giorni): persone con le ore, mezzi con chi li ha usati, ore e km, attrezzature con le ore, materiali (dal furgone, da magazzino, da ordine o DDT del fornitore, con articolo o descrizione, quantità, unità e costo unitario, fornitore e documento) e noleggi; meteo, foto e documenti.']],
        ['Ore valide', ['La control room confronta per persona e giorno le ore della prestazione con le timbrature e con il GPS dei mezzi e sceglie le ore valide; le ore scelte sostituiscono quelle della prestazione nei costi del cantiere.']],
        ['Costi orari', ['Ogni mese si registrano i costi orari di dipendenti, mezzi e attrezzature (griglia per anno con copia nei mesi successivi); per i dipendenti vale l\'ultimo costo disponibile fino al mese della prestazione. I costi orari li vede solo chi ha il permesso.']],
        ['Costi del cantiere', ['Per giorno, per periodo (nello stesso mese) o per tutto il cantiere il programma calcola: manodopera persona per persona (ore × costo orario), mezzi e attrezzature (ore × costo orario), materiali e noleggi (quantità × costo unitario), con totali e il dettaglio dei documenti che hanno generato ogni costo.',
            'I costi senza tariffa o senza costo unitario sono evidenziati come mancanti e vanno completati: un costo mancante falsa il margine.']],
        ['Contabilità', ['Il capo cantiere contabilizza giorno per giorno: sceglie le voci di elenco prezzi del listino del cantiere (quello dell\'ODL, altrimenti dell\'attuativo, altrimenti dell\'accordo quadro), con quantità; prezzo e ribasso si copiano dal listino.',
            'Ogni riga di costo del giorno si contabilizza in tutto o in parte, con il controllo del residuo; si possono richiamare i costi non ancora contabilizzati dei 120 giorni precedenti e contabilizzare tutto il residuo.',
            'Alla validazione del giorno numero SAL, codice dell\'accordo quadro e dell\'attuativo devono coincidere con quelli del cantiere; le righe vanno nel documento Contabilità (CON) aperto con lo stesso SAL, accordo e attuativo, o in uno nuovo. Il giorno validato si può riaprire finché le righe non sono in un SAL.']],
        ['SAL e fattura', ['Il SAL evade i documenti di contabilità; la fattura evade il SAL anche con evasione libera (gruppi di righe del SAL raggruppati in righe di fattura con articolo, descrizione, quantità e prezzo diversi, con totale uguale per gruppo).',
            'Righe di contabilità non ancora in un SAL si possono spostare su un altro documento con lo stesso accordo e attuativo.']],
        ['Analisi', ['Per giorno e per cantiere il programma mostra ricavi (contabilità), costi per categoria, margine e percentuale di margine; i residui di accordi quadro, attuativi e ODL si aggiornano dagli importi.']]],
    'registrazioni' => [['Prestazioni con righe, meteo e foto', 'Documenti prestazione', 'Caposquadra / preposto', 'Permanente'], ['Ore scelte', 'Control room', 'Control room', '10 anni'], ['Costi orari mensili', 'Costi orari', 'Amministrazione', '10 anni'],
        ['Contabilità per giorno e validazioni', 'Costi e contabilità', 'Capo cantiere', '10 anni'], ['CON, SAL, fatture con evasioni', 'Documenti', 'Ufficio tecnico / amministrazione', '10 anni']],
    'indicatori' => 'docaz_ind_io044'],
];

/* ---------- indicatori delle istruzioni ---------- */
function docaz_ind_io021(int $az): array
{
    if (!tabella_esiste('contratto_qualifiche')) return [];
    $ctr = "(SELECT id FROM str_accordi_quadro WHERE azienda_id = $az)"; $att = "(SELECT id FROM str_attuativi WHERE azienda_id = $az)";
    return [['File nell\'indice della cartella 150', tabella_esiste('arc_posizioni') ? docaz_fmt(docaz_n('SELECT COUNT(*) FROM arc_posizioni')) : '—'],
        ['Accordi quadro con categorie SOA', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT aq_id) FROM contratto_qualifiche WHERE soa IS NOT NULL AND aq_id IN $ctr"))],
        ['Attuativi con categorie SOA proprie', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT att_id) FROM contratto_qualifiche WHERE soa IS NOT NULL AND att_id IN $att"))],
        ['Accordi quadro e attuativi senza CIG valido', docaz_fmt(docaz_n("SELECT (SELECT COUNT(*) FROM str_accordi_quadro WHERE azienda_id = $az AND NOT UPPER(TRIM(cig)) REGEXP '^[A-Z0-9]{10}$') + (SELECT COUNT(*) FROM str_attuativi WHERE azienda_id = $az AND NOT UPPER(TRIM(cig)) REGEXP '^[A-Z0-9]{10}$')"))]];
}
function docaz_ind_io022(int $az): array
{
    if (!tabella_esiste('flu_eventi')) return [];
    $S = flu_scadenze($az); $sc = count(array_filter($S, fn($s) => $s['mancano'] < 0));
    return [['Passi aperti sui contratti non conclusi', docaz_fmt(count($S))], ['Di cui con la scadenza superata', docaz_fmt($sc)],
        ['Modelli di lettera da approvare', docaz_fmt(docaz_n("SELECT COUNT(*) FROM flu_modelli WHERE azienda_id = $az AND approvato_il IS NULL"))],
        ['Solleciti inviati per PEC negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM flu_invii WHERE stato = 'inviato' AND livello > 1 AND quando > UTC_TIMESTAMP() - INTERVAL 12 MONTH"))]];
}
function docaz_ind_io031(int $az): array
{
    $R = []; foreach (docaz_righe("SELECT tipologia, COUNT(DISTINCT id) n FROM v_cantieri_facility WHERE azienda_id = $az GROUP BY tipologia") as $r) $R[] = $r['tipologia'] . ' ' . $r['n'];
    return [['Cantieri Facility per tipologia', $R ? implode(', ', $R) : '—'],
        ['Canoni attivi oggi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM canoni n JOIN cantieri k ON k.id = n.cantiere_id WHERE k.azienda_id = $az AND (n.inizio IS NULL OR n.inizio <= CURDATE()) AND (n.fine IS NULL OR n.fine >= CURDATE())"))],
        ['Rate dell\'anno in corso fatturate senza numero fiscale (da registrare in Project)', docaz_fmt(docaz_n("SELECT COUNT(*) FROM rate_fatturazione r JOIN md_righe x ON x.id = r.md_riga_id JOIN md_teste h ON h.id = x.testa_id WHERE r.azienda_id = $az AND r.anno = YEAR(CURDATE()) AND h.riferimento = ''"))]];
}
function docaz_ind_io032(int $az): array
{
    $m = "s.anno = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND s.mese = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))";
    $R = []; foreach (docaz_righe("SELECT s.stato, COUNT(*) n FROM stato_mese s JOIN cantieri k ON k.id = s.cantiere_id WHERE k.azienda_id = $az AND $m GROUP BY s.stato") as $r) $R[] = (DOCAZ_STATI_RILEVAZIONE[$r['stato']] ?? $r['stato']) . ' ' . $r['n'];
    return [['Cantieri del mese scorso per stato (con stato registrato)', $R ? implode(', ', $R) : 'nessuno'],
        ['Dipendenti con il costo mensile del mese scorso', docaz_fmt(docaz_n("SELECT COUNT(*) FROM costi WHERE azienda_id = $az AND genere = 'dipendente' AND tipo = 'mensile' AND anno = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND mese = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))"))]];
}
function docaz_ind_io033(int $az): array
{
    $q = "FROM v_celle_manuali cm JOIN v_cantieri_facility k ON k.id = cm.cantiere_id LEFT JOIN collegamenti_extra ce ON ce.cantiere_id = cm.cantiere_id AND ce.anno = cm.anno AND ce.mese = cm.mese AND ce.riga = cm.riga AND ce.giorno = cm.giorno
        WHERE k.tipologia = 'extra' AND k.azienda_id = $az AND cm.anno = YEAR(CURDATE())";
    $ore = docaz_n("SELECT SUM(" . SQL_ORE_CELLA . ") $q"); $col = docaz_n("SELECT SUM(CASE WHEN ce.id IS NULL THEN 0 ELSE " . SQL_ORE_CELLA . " END) $q");
    $pct = ($ore !== null && !is_nan($ore) && $ore > 0 && $col !== null) ? (is_nan($col) ? 0 : $col) / $ore * 100 : NAN;
    return [['Ore extra caricate nell\'anno', docaz_fmt($ore, 2)], ['Ore extra collegate a richieste o segnalazioni', docaz_fmt($col, 2)], ['Percentuale collegata', docaz_fmt($pct, 1, ' %')],
        ['Rapportini eseguiti non ancora fatturabili', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'rapportino') . " AND t.stato = 'eseguito'"))],
        ['Richieste extra aperte senza rendicontazione né importo', docaz_fmt(docaz_n("SELECT COUNT(*) FROM richieste_extra r JOIN md_teste t ON t.id = r.testa_id WHERE t.azienda_id = $az AND t.stato = 'aperta' AND COALESCE(r.importo, 0) = 0 AND NOT EXISTS (SELECT 1 FROM richiesta_righe x WHERE x.richiesta_id = r.id)"))]];
}
function docaz_ind_io041(int $az): array
{
    return [['Squadre tipo attive', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_squadre_tipo WHERE azienda_id = $az AND attiva = 1"))], ['Tipi di lavorazione', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_tipi_lavorazione WHERE azienda_id = $az AND attivo = 1"))],
        ['Posti senza sostituto', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_squadre_tipo_membri m JOIN str_squadre_tipo s ON s.id = m.squadra_id WHERE s.azienda_id = $az AND s.attiva = 1 AND NOT EXISTS (SELECT 1 FROM str_squadre_tipo_sostituti x WHERE x.membro_id = m.id)"))]];
}
function docaz_ind_io043(int $az): array
{
    return [['Documenti di schemi segnaletici attivi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_segn_doc WHERE azienda_id = $az AND attivo = 1"))], ['Schemi segnaletici', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.azienda_id = $az AND r.attivo = 1"))],
        ['Schemi senza distanza del «lavori in corso»', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_segn_righe r JOIN str_segn_doc d ON d.id = r.doc_id WHERE d.azienda_id = $az AND r.attivo = 1 AND (r.dist_lavori IS NULL OR r.dist_lavori = 0)"))],
        ['Richieste SIV inviate negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_prog_squadre s JOIN md_teste t ON t.id = s.testa_id WHERE t.azienda_id = $az AND s.siv_richiesta_il >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)"))]];
}
function docaz_ind_io044(int $az): array
{
    return [['Giorni di contabilità validati negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_cont_giorni WHERE azienda_id = $az AND validata_il >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)"))],
        ['Ricavi contabilizzati negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT SUM(quantita * prezzo * (1 - COALESCE(ribasso, 0) / 100)) FROM str_contabilita WHERE azienda_id = $az AND data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"), 2, ' €')],
        ['Costi orari registrati per il mese scorso', docaz_fmt(docaz_n("SELECT COUNT(*) FROM costi WHERE azienda_id = $az AND tipo = 'orario' AND anno = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND mese = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))"))]];
}
