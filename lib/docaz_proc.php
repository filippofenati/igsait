<?php
/**
 * Procedure del sistema di gestione per la qualità (v202) per la Documentazione aziendale: testo delle modalità operative, registrazioni e indicatori
 * di ogni processo, completati al momento con la configurazione del programma (permessi dei ruoli, flussi autorizzativi, stati, tipi di documento, modelli).
 */
declare(strict_types=1);

/** Riferimenti comuni. */
const DOCAZ_RIF_SGQ = 'MQ Manuale del sistema di gestione per la qualità';

/**
 * Processi: titolo, funzioni del programma (la prima è quella principale), ingressi e uscite (mappa), scopo, campo, riferimenti,
 * modalità [[titolo, [passi]]], stati [titolo => costante], flusso (tipo), autorizzazioni (testo), registrazioni [[cosa, dove, chi, conservazione]],
 * modelli (funzione), indicatori (funzione).
 */
const DOCAZ_PROCEDURE = [
'PR-01' => ['titolo' => 'Offerte e preventivi ai clienti', 'funzioni' => ['preventivi', 'segnalazioni', 'richieste'],
    'input' => 'Richiesta del cliente, sopralluogo, capitolato', 'output' => 'Preventivo inviato; contratto o richiesta extra se accettato',
    'scopo' => 'Definire come si riesaminano le richieste dei clienti, si preparano, si approvano e si inviano le offerte tecnico-economiche e come se ne segue l\'esito, in modo che ogni offerta sia completa, coerente con le capacità dell\'azienda e tracciata.',
    'campo' => 'Offerte per servizi continuativi (canoni) e per lavori e servizi non compresi nei contratti in essere, per clienti privati e pubblici.',
    'rif' => ['UNI EN ISO 9001:2015, punto 8.2 (requisiti per prodotti e servizi)', 'PR-02 Contratti', 'PR-03 Erogazione dei servizi Facility'],
    'modalita' => [
        ['Ricevimento e riesame della richiesta', ['La richiesta del cliente (telefono, email, gara, sopralluogo) si registra come nuovo preventivo nello stato «Richiesto», con cliente, destinatario, persona alla cortese attenzione, referente, luogo e oggetto.',
            'Chi prepara l\'offerta verifica che i requisiti siano chiari (aree, frequenze, orari, prodotti, vincoli di sicurezza) e che l\'azienda abbia risorse e competenze per eseguire il servizio; i documenti ricevuti dal cliente (capitolato, planimetrie, elenco aree) si allegano come documenti a corredo.',
            'Se i requisiti non sono chiari si chiede al cliente e si annota nelle note del preventivo; finché manca la decisione del cliente il preventivo può essere messo in «Standby».']],
        ['Preparazione dell\'offerta', ['Il preventivo si compone dal modello in vigore alla sua data (versione del modello con data di validità): sezioni di testo (introduzione, valore dell\'azienda, obiettivi, organizzazione, metodo operativo, qualità e sicurezza, esclusioni, validità), offerta economica a canone e tariffe per le attività straordinarie.',
            'Ogni sezione si adatta al singolo cliente senza modificare il modello; i segnaposto si compilano con i dati del cliente.',
            'Si indicano il valore annuo e il valore totale dell\'offerta. Terminata la preparazione il preventivo passa a «Fatto».',
            'Il programma produce il documento in Word e in PDF con l\'intestazione dell\'azienda; la copia stampata e firmata si archivia nel preventivo.']],
        ['Invio e revisioni', ['L\'invio al cliente porta il preventivo a «Inviato»; ogni cambio di stato è registrato con data, utente e nota.',
            'Se il cliente chiede modifiche si crea una revisione: stesso numero, revisione successiva; le revisioni precedenti restano consultabili.',
            'La numerazione è progressiva nell\'anno e unica per tutte le aziende, così un preventivo può essere spostato su un\'altra azienda del gruppo senza perdere il numero.']],
        ['Esito', ['Alla risposta del cliente il preventivo diventa «Accettato» o «Non accettato» (con la motivazione nella nota).',
            'Un preventivo accettato si evade con un contratto (servizi continuativi, PR-02) oppure con una richiesta extra (lavori a corpo, PR-03): il collegamento resta registrato nei due documenti.',
            'I preventivi inviati e senza risposta si sollecitano; quelli superati dagli eventi si chiudono come non accettati.']]],
    'stati' => ['Stati del preventivo' => 'STATI_PREVENTIVO'],
    'registrazioni' => [['Preventivo con revisioni, sezioni e valori', 'Commerciale → Preventivi', 'Chi prepara l\'offerta', 'Permanente'], ['Storico degli stati con date, utenti e note', 'Preventivo', 'Automatica', 'Permanente'],
        ['Documenti del cliente e copia firmata', 'Allegati del preventivo', 'Chi prepara l\'offerta', 'Permanente'], ['Versioni del modello del preventivo', 'Commerciale → Modello del preventivo', 'Commerciale', 'Permanente']],
    'modelli' => 'docaz_mod_preventivo', 'indicatori' => 'docaz_ind_preventivi'],

'PR-02' => ['titolo' => 'Contratti con i clienti e i committenti', 'funzioni' => ['contratti', 'rate', 'canoni_importi', 'str_contratti', 'str_importi', 'str_cantieri'],
    'input' => 'Preventivo accettato, aggiudicazione, accordo quadro del committente', 'output' => 'Contratto firmato, canoni e budget ore, rate da fatturare; AQ, attuativi e ODL',
    'scopo' => 'Definire come si redigono, si approvano, si firmano e si gestiscono nel tempo i contratti con i clienti, e come si registrano accordi quadro, attuativi e ordini di lavoro dei committenti stradali, perché gli impegni presi siano chiari e controllati fino alla scadenza.',
    'campo' => 'Contratti di appalto di servizi della Facility (canoni, budget ore, personale previsto) e contratti dei committenti della divisione stradale (accordi quadro, attuativi, ODL).',
    'rif' => ['UNI EN ISO 9001:2015, punti 8.2.3 e 8.2.4', 'Codice civile, artt. 1341 e 1342 (clausole vessatorie), art. 1655 e seguenti (appalto)', 'PR-01 Offerte e preventivi', 'PR-03 Erogazione dei servizi Facility'],
    'modalita' => [
        ['Redazione (Facility)', ['Il contratto nasce dal preventivo accettato (di cui riprende cliente e valori) oppure nuovo, dal modello del contratto in vigore alla sua data.',
            'Si compilano: titolo, oggetto, appaltatore e firmatario, committente, decorrenza, scadenza, giorni di preavviso per la disdetta, valore annuo e totale, cliente di fatturazione.',
            'Gli articoli del modello (oggetto, durata, corrispettivo, obblighi delle parti, subappalto, controllo del servizio, garanzie, responsabilità e assicurazione, recesso, risoluzione, forza maggiore, modifiche, referenti, riservatezza e privacy, foro, rinvio, bollo e registrazione) si adattano al singolo contratto; le clausole da approvare specificamente ai sensi degli artt. 1341-1342 c.c. sono indicate in fondo.',
            'Gli allegati scritti (elenco delle aree, frequenze, prezzi) e i file a corredo si collegano al contratto.']],
        ['Approvazione, invio e firma', ['Il contratto pronto si invia al cliente (stato «Inviato»), in Word o PDF generati dal programma.',
            'Alla firma di entrambe le parti diventa «Firmato (in vigore)» e la copia firmata si archiviano tra gli allegati del contratto.',
            'Ogni cambio di stato è registrato con data, utente e nota.']],
        ['Esecuzione e controllo', ['Sotto il contratto si registrano i canoni per cantiere con il budget ore e il personale previsto (assunzioni): sono la base della rilevazione mensile delle ore (PR-03).',
            'Le rate da fatturare si calcolano dai canoni; nei mesi non interi il canone si ripartisce in quota parte sulle ore di budget dei giorni coperti, con la maggiorazione percentuale per i costi non frazionabili indicata sul contratto. Una fattura non può comprendere rate di clienti di fatturazione diversi.',
            'Il report del contratto (solo ore, oppure ore e canone) si genera in PDF e si invia al cliente; i dati economici sono visibili solo ai ruoli con il permesso sugli importi.',
            'Alla scadenza il contratto diventa «Scaduto» oppure «Disdetto» se è stata data disdetta; i contratti da rinnovare si individuano dalla scadenza e dal preavviso.']],
        ['Committenti della divisione stradale', ['Per ogni committente si registrano gli accordi quadro, gli attuativi e gli ODL con codice del committente, descrizione, CIG, CUP, importo, stipula, inizio, scadenza, stato (attivo, sospeso, concluso) e listino prezzi con ribasso.',
            'Ogni cantiere stradale si collega ad accordo quadro, attuativo e ODL del suo committente; il programma calcola il residuo di ciascuno dagli importi dei cantieri (visibile solo con il permesso sugli importi).',
            'Le prestazioni eseguite si contabilizzano sulle voci di elenco prezzi (contabilità, SAL e fattura con evasione, PR-04).']]],
    'stati' => ['Stati del contratto (Facility)' => 'STATI_CONTRATTO', 'Stati di accordi quadro, attuativi e ODL' => 'STATI_STR_CONTRATTO'],
    'registrazioni' => [['Contratto con articoli, valori e allegati', 'Commerciale → Contratti', 'Commerciale', 'Permanente; almeno 10 anni dalla scadenza (art. 2220 c.c.)'], ['Storico degli stati', 'Contratto', 'Automatica', 'Permanente'],
        ['Canoni, budget ore, assunzioni previste', 'Contratto', 'Commerciale / direzione tecnica', 'Permanente'], ['Rate da fatturare con il calcolo della quota parte', 'Contabilità → Rate', 'Amministrazione', '10 anni'],
        ['Accordi quadro, attuativi, ODL con documenti', 'Strade → Accordi quadro, attuativi e ODL', 'Ufficio tecnico / commerciale', 'Permanente']],
    'modelli' => 'docaz_mod_contratto', 'indicatori' => 'docaz_ind_contratti'],

'PR-03' => ['titolo' => 'Erogazione dei servizi di facility management', 'funzioni' => ['rilevazione', 'rilevazione_controllo', 'richieste', 'rapportini', 'rap_fatturabile', 'rap_fatturato', 'anagrafiche', 'paghe'],
    'input' => 'Contratti con canoni e budget ore, richieste extra, segnalazioni', 'output' => 'Servizio eseguito, ore rilevate e controllate, rapportini fatturabili, ore per le paghe',
    'scopo' => 'Definire come si pianificano, si eseguono, si controllano e si rendicontano i servizi continuativi e i lavori extra della Facility.',
    'campo' => 'Cantieri (siti dei clienti) della divisione Facility Management.',
    'rif' => ['UNI EN ISO 9001:2015, punto 8.5 (produzione ed erogazione dei servizi)', 'PR-02 Contratti', 'PR-13 Segnalazioni', 'PR-14 Richieste per email'],
    'modalita' => [
        ['Pianificazione', ['Ogni cantiere ha cliente, cliente di fatturazione, destinazioni e il contratto con i canoni: il budget ore (con la regola dei festivi del cantiere) è il previsto mensile.',
            'Il personale previsto sul cantiere si collega alle righe di budget; più budget dello stesso cantiere possono essere rilevati insieme o separati.',
            'Il gestore del cantiere cura l\'anagrafica e le variazioni di personale.']],
        ['Rilevazione mensile delle ore', ['Ogni mese, per ogni cantiere, il gestore inserisce le ore effettive per dipendente e giorno (o i giustificativi). Lo stato del cantiere nel mese passa da «da inserire» a «inserito».',
            'Il programma confronta effettivo e previsto (scostamento A − P) per riga di budget e segnala gli scostamenti.',
            'Chi ha il permesso di controllo verifica le ore e segna il cantiere «controllato»; da quel momento le ore sono la base per le paghe e per l\'analisi dei costi.',
            'L\'ufficio paghe prepara ed esporta le ore del mese per il consulente (Personale → Ore paghe).']],
        ['Richieste extra', ['I lavori non compresi nel canone si registrano come richiesta extra (manuale, da preventivo accettato, da segnalazione a carico del cliente o da email), con cliente, cantiere, destinazione, servizio, descrizione, categoria, importo o budget ore.',
            'Le richieste arrivate per email nascono «da controllare»: chi le gestisce verifica cliente e cantiere e le rende «aperte».',
            'Eseguito il lavoro si collegano i rapportini; la richiesta si chiude a lavoro rendicontato.']],
        ['Rapportini e fatturazione', ['Per ogni intervento si registra il rapportino (cantiere, richiesta o segnalazione collegata, ore, note) nello stato «in corso».',
            'Per passare a «eseguito» è obbligatorio caricare il PDF del rapportino di lavoro firmato.',
            'Chi ha il permesso «rendere fatturabile» lo porta a «fatturabile»; da quel momento le ore non sono più modificabili.',
            'L\'amministrazione lo segna «fatturato» con numero e data della fattura.',
            'Le ore di una segnalazione non si fatturano: se l\'intervento è a carico del cliente si crea la richiesta extra collegata.']]],
    'stati' => ['Stati del rapportino' => 'DOCAZ_STATI_RAPPORTINO', 'Stati della rilevazione del cantiere nel mese' => 'DOCAZ_STATI_RILEVAZIONE'],
    'registrazioni' => [['Ore effettive per dipendente e giorno', 'Rilevazione ore', 'Gestore del cantiere', '10 anni (dati del rapporto di lavoro)'], ['Controllo del cantiere nel mese', 'Rilevazione ore', 'Chi controlla', '10 anni'],
        ['Richieste extra con allegati', 'Operativo → Richieste extra', 'Gestore / direzione', '10 anni'], ['Rapportini con il PDF firmato', 'Rapportini', 'Gestore', '10 anni'], ['Esportazione per le paghe', 'Personale → Ore paghe', 'Ufficio paghe', '10 anni']],
    'indicatori' => 'docaz_ind_facility'],

'PR-04' => ['titolo' => 'Pianificazione ed esecuzione dei lavori stradali', 'funzioni' => ['str_programma', 'str_cantieri', 'str_prestazioni', 'str_segnaletica', 'str_controlroom', 'str_presenze', 'str_costi', 'app_programmazione', 'app_timbratura', 'app_prestazione'],
    'input' => 'Cantieri con ODL, personale e mezzi disponibili, schemi segnaletici', 'output' => 'Squadre validate, lavoro eseguito, prestazioni, ore verificate, contabilità',
    'scopo' => 'Definire come si programmano le squadre, si verifica l\'idoneità di persone e mezzi, si eseguono e si documentano i lavori sui cantieri stradali e se ne verificano ore e costi.',
    'campo' => 'Cantieri della divisione Strade e autostrade, in tutte le aree.',
    'rif' => ['UNI EN ISO 9001:2015, punti 8.1 e 8.5', 'D.Lgs. 81/2008, Titolo IV (cantieri)', 'D.I. 22/01/2019 (segnaletica dei cantieri stradali)', 'PR-07 Mezzi', 'PR-10 Formazione', 'PR-11 Sicurezza'],
    'modalita' => [
        ['Cantiere', ['Il cantiere si registra con committente, AQ, attuativo e ODL, autostrada, carreggiata, corsia, chilometriche di inizio e fine, coordinate, tipo di lavorazione e stato.',
            'La cantierizzazione si prepara con gli schemi segnaletici del committente: il programma propone lo schema dal tratto (corsie, emergenza, gallerie, svincoli) e dalla descrizione dei lavori e calcola i punti (testata, lavori in corso, rientro) tenendo conto degli ostacoli del tratto.']],
        ['Programmazione delle squadre', ['Il programmatore compone per ogni giorno e turno le squadre: cantiere, persone con i ruoli di sicurezza (preposto, caposquadra, operatori), mezzi e attrezzature, materiale necessario. Si possono partire dalle squadre tipo o dal giorno precedente.',
            'Il programma controlla per ogni persona contratto in vigore, idoneità sanitaria, documenti scaduti, formazione generale e specifica, abilitazioni per i mezzi e le attrezzature assegnati, permesso a manovre richiesto dal contratto del cantiere e attestati richiesti dai ruoli; per ogni mezzo le scadenze e le anomalie con mezzo fermo. Gli errori bloccano la validazione, gli avvisi si accettano consapevolmente.',
            'Il programma segnala le persone e i mezzi già impegnati in altre squadre nello stesso orario.',
            'Per i committenti che lo richiedono la validazione è in due tempi: squadra provvisoria, richiesta di apertura SIV inviata per email dal programma, poi validazione definitiva.',
            'Alla validazione il materiale della squadra diventa una richiesta al magazzino (PR-06) e la programmazione è visibile a ogni membro nell\'app con i documenti della squadra, del cantiere e dei contratti.']],
        ['Presa in carico ed esecuzione', ['Il preposto apre nell\'app i documenti obbligatori e prende in carico la squadra; se la programmazione cambia dopo la presa in carico, la squadra riceve l\'avviso.',
            'Ogni persona timbra inizio e fine del lavoro dall\'app: la timbratura registra posizione, precisione e distanza dal luogo previsto; senza rete resta sul telefono e si invia appena possibile. Prima di iniziare compila i «3 minuti per la sicurezza» e la checklist (PR-11).',
            'Prima dei lavori si fotografano le condizioni del sito.']],
        ['Prestazione e verifica', ['Il caposquadra o il preposto compila la prestazione dalla programmazione: persone con le ore, mezzi con chi li ha usati e i km, attrezzature, materiali usati dal furgone (con il rientro di quelli non usati al magazzino), foto dopo i lavori; il meteo del giorno e del luogo si registra automaticamente. La prestazione è provvisoria finché non è definitiva.',
            'La control room confronta prestazioni, timbrature e GPS dei mezzi e sceglie le ore valide; le ore scelte vanno alla rilevazione delle presenze per le paghe.',
            'Le prestazioni si contabilizzano sulle voci di elenco prezzi del contratto (contabilità, SAL, fattura); i costi orari di persone, mezzi e attrezzature danno costi e ricavi per cantiere e giorno.']]],
    'registrazioni' => [['Programmazione delle squadre con controlli, validazione, presa in carico e modifiche', 'Operativo → Programmazione e registro', 'Programmatore, preposto', 'Permanente'],
        ['Timbrature con posizione', 'Timbrature', 'Automatica (app)', 'Durata del rapporto e 5 anni'], ['Schede «3 minuti» e checklist', 'Schede di sicurezza', 'Automatica (app)', '10 anni'],
        ['Prestazioni con foto e meteo', 'Documenti prestazione', 'Caposquadra / preposto', 'Permanente'], ['Ore scelte e presenze', 'Control room, Presenze', 'Control room', '10 anni'], ['Contabilità, SAL', 'Costi e contabilità', 'Ufficio tecnico', '10 anni']],
    'indicatori' => 'docaz_ind_strade'],

'PR-05' => ['titolo' => 'Approvvigionamento: richieste d\'acquisto, fornitori e listini', 'funzioni' => ['rda', 'rda_prezzi', 'acq_anagrafiche', 'str_anagrafiche', 'listini_fornitori'],
    'input' => 'Fabbisogno di materiali e servizi dei cantieri e degli uffici', 'output' => 'RdA autorizzata, ordine al fornitore, materiale prelevato o consegnato',
    'scopo' => 'Definire come si richiedono, si autorizzano e si acquistano materiali e servizi e come si qualificano e si tengono sotto controllo fornitori e prezzi.',
    'campo' => 'Tutti gli acquisti di materiali, attrezzature e servizi, in tutte le divisioni.',
    'rif' => ['UNI EN ISO 9001:2015, punto 8.4 (controllo dei processi, prodotti e servizi forniti dall\'esterno)', 'PR-06 Magazzino'],
    'modalita' => [
        ['Fornitori e articoli', ['Il fornitore si registra con dati fiscali controllati (partita IVA, codice fiscale, IBAN), tipologia (subappaltatore, materiali, servizi, noleggi, trasporti, professionisti), contatti per scopo e documenti (DURC, certificazioni, assicurazioni) con scadenza.',
            'Gli articoli hanno tipologia, categoria, unità di misura, codici con cui li chiamano i fornitori, schede tecniche e di sicurezza, indicazione di DPI.',
            'I listini dei fornitori hanno validità dal/al e un solo prezzo valido per articolo nello stesso periodo; un nuovo prezzo si inserisce come nuova versione del listino (anche importando da Excel).',
            'Nella divisione Strade ogni listino nuovo o modificato è «proposto» (lo propone chi è nel primo passo del flusso «Listini dei fornitori», anche dalle pagine dei costi di formazione, visite e mezzi) e si usa nei costi e nei prezzi solo dopo l\'autorizzazione dei passi successivi (Amministrazione → Flussi autorizzativi; di base la direzione), nella scheda «Autorizzazione dei listini»; il rifiuto ha il motivo, notificato a chi ha proposto.']],
        ['Richiesta d\'acquisto', ['Chi ha bisogno di materiale o di un servizio compila la RdA: oggetto, cantiere e area, righe (articolo dall\'anagrafica o descrizione libera, quantità, unità), data di esecuzione, fornitore proposto, e la invia.',
            'Dopo l\'invio il richiedente può modificare la RdA (righe, quantità, note, data, oggetto; non il cantiere) finché l\'ufficio acquisti non chiede l\'autorizzazione; la quantità già messa a disposizione dal magazzino non si riduce. Ogni modifica è registrata riga per riga (prima → dopo, chi e quando), notificata a chi sta lavorando la RdA e evidenziata sulla riga; l\'ufficio acquisti ne prende visione («Ho visto le modifiche») prima di chiedere l\'autorizzazione.',
            'La RdA segue i passi del flusso autorizzativo degli acquisti della propria divisione (tabella più sotto). A ogni passo i ruoli indicati ricevono la notifica; ogni azione (invio, approvazione, rimando, rifiuto) è registrata con data, utente e nota, e nella RdA c\'è la chat tra richiedente e uffici.']],
        ['Verifica di disponibilità', ['Il magazzino verifica la giacenza nel magazzino centrale: la quantità disponibile diventa una lista di prelievo (PR-06), il resto prosegue come «da acquistare». Se tutto è disponibile la richiesta si chiude in questo passo.']],
        ['Offerte, scelta e ordine', ['L\'ufficio acquisti invita i fornitori, registra le offerte e sceglie la migliore; per gli articoli con un listino in vigore il prezzo è proposto. I prezzi e le offerte li vede solo chi ha il permesso specifico.',
            'Il totale della RdA determina i passi di autorizzazione con soglia d\'importo; autorizzata la RdA, si genera l\'ordine al fornitore (OF).',
            'La consegna si registra con il DDT del fornitore (DF) che evade l\'ordine: carico a magazzino o consegna diretta in cantiere; la fattura del fornitore (FF) evade il DDT.']],
        ['Valutazione dei fornitori', ['I problemi con un fornitore (ritardi, non conformità) si registrano come segnalazione interna (PR-13) collegata; la direzione rivaluta i fornitori nel riesame annuale.']]],
    'stati' => ['Stati della RdA' => 'STATI_RDA'], 'flusso' => 'acquisti',
    'registrazioni' => [['RdA con righe, offerte, eventi e messaggi', 'Acquisti → RdA', 'Richiedente, magazzino, acquisti, autorizzatori', '10 anni'], ['Anagrafica fornitori con documenti e storico modifiche', 'Acquisti → Fornitori', 'Acquisti', 'Permanente'],
        ['Listini dei fornitori con validità', 'Acquisti → Listini fornitori', 'Acquisti', '10 anni'], ['Ordini, DDT e fatture dei fornitori', 'Documenti di magazzino', 'Acquisti / magazzino', '10 anni']],
    'indicatori' => 'docaz_ind_rda'],

'PR-06' => ['titolo' => 'Magazzino e documenti di trasporto', 'funzioni' => ['str_documenti', 'str_magazzino', 'str_doc_config'],
    'input' => 'Richieste al magazzino dalla programmazione, RdA, consegne dei fornitori', 'output' => 'Materiale prelevato e consegnato, giacenze corrette, documenti evasi',
    'scopo' => 'Definire come si movimenta il materiale tra fornitori, magazzini, furgoni e cantieri e come si tengono corrette le giacenze.',
    'campo' => 'Magazzini dell\'azienda (centrale e di area) e furgoni delle squadre.',
    'rif' => ['UNI EN ISO 9001:2015, punti 8.5.4 (preservazione) e 8.5.2 (identificazione e rintracciabilità)', 'PR-04 Lavori stradali', 'PR-05 Approvvigionamento'],
    'modalita' => [
        ['Documenti e causali', ['Ogni movimento è un documento di un tipo configurato (tabella più sotto) con ciclo, intestatario e causali di magazzino ammesse. La causale stabilisce da dove esce e dove va il materiale (magazzino, mezzo, cantiere, esterno).',
            'Alla conferma il documento genera i movimenti di magazzino; annullandolo o riaprendolo i movimenti si tolgono. Le giacenze si calcolano dai movimenti.',
            'Un documento può evadere, in tutto o in parte, documenti dei tipi indicati; lo stato mostra cosa resta da evadere.']],
        ['Dalla programmazione al cantiere', ['La squadra validata genera la richiesta al magazzino (RM) al magazzino della sua area.',
            'Il magazziniere sceglie magazzino, furgone e caposquadra, vede le giacenze e crea la lista di prelievo (LP), stampabile; segna le quantità prelevate.',
            'Lo scarico di magazzino (SM) carica il materiale sul furgone; in cantiere la prestazione registra il materiale usato (scarico del furgone al cantiere, SF).',
            'Il materiale non usato rientra con la lista di rientro (LR) e il reso (RS).']],
        ['Inventario e trasferimenti', ['I trasferimenti tra magazzini si fanno con il documento TM; le differenze inventariali con la rettifica (RI), indicando la causa nelle note.',
            'Il materiale riservato a un cantiere è evidenziato nelle giacenze.']]],
    'stati' => ['Stati dei documenti' => 'MD_STATI'],
    'registrazioni' => [['Documenti di magazzino con righe e collegamenti', 'Acquisti → Documenti', 'Magazzino', '10 anni'], ['Movimenti e giacenze', 'Magazzini', 'Automatica', '10 anni']],
    'modelli' => 'docaz_mod_magazzino', 'indicatori' => 'docaz_ind_magazzino'],

'PR-07' => ['titolo' => 'Mezzi e attrezzature', 'funzioni' => ['str_mezzi_doc', 'str_eventi_mezzi', 'str_anomalie', 'str_gasolio', 'str_sollevamento', 'app_anomalie', 'app_mezzi', 'app_sollevamento'],
    'input' => 'Mezzi e attrezzature dell\'azienda, segnalazioni, GPS', 'output' => 'Mezzi idonei, documenti in corso di validità, anomalie risolte, registro del gasolio',
    'scopo' => 'Assicurare che mezzi e attrezzature usati nei lavori siano idonei, con documenti validi, manutenuti, e che i guasti siano segnalati e risolti prima del loro utilizzo.',
    'campo' => 'Mezzi, gru, furgoni e attrezzature di proprietà, a noleggio o in leasing.',
    'rif' => ['UNI EN ISO 9001:2015, punto 7.1.3 (infrastruttura)', 'D.Lgs. 81/2008, Titolo III (attrezzature di lavoro) e allegato VI, punto 3.1.2 (verifiche trimestrali di funi e catene)', 'Codice della strada (revisioni)', 'PR-04 Lavori stradali',
        'P15.000 Procedura per la gestione degli accessori di sollevamento e P15.I01 Istruzione per il controllo periodico (gestione documentale, Sistema qualità → Procedure e istruzioni)', 'UNI EN 1492-1/-2, UNI EN 818-6, UNI EN 13414-2, UNI EN 1677, UNI EN 13889 (criteri di scarto)'],
    'modalita' => [
        ['Anagrafica e documenti', ['Ogni mezzo ha targa, tipo, marca e modello, proprietà, area, ubicazione, uso e stato (in forza, non in forza, da demolire o vendere); ogni attrezzatura ha matricola, modello, marcatura CE e stato.',
            'I documenti (libretto, assicurazione, bollo, revisione, tachigrafo, leasing, verifiche periodiche delle gru) si registrano con la scadenza; il programma avvisa delle scadenze e le riporta nella programmazione.',
            'I manuali d\'uso e manutenzione sono collegati al modello e consultabili dagli operatori nell\'app; per mezzi e attrezzature che lo richiedono gli operatori devono avere l\'abilitazione (PR-10).',
            'Revisioni, verifiche e manutenzioni si programmano nel calendario degli eventi dei mezzi.']],
        ['Anomalie', ['Chi rileva un problema a un mezzo o a un\'attrezzatura lo segnala dall\'app o dal gestionale scegliendolo dall\'anagrafica: descrizione, foto, cantiere, mezzo fermo sì o no. Il GPS dei mezzi apre anche segnalazioni automatiche (allarmi del localizzatore).',
            'Un mezzo segnalato fermo è un errore nella programmazione delle squadre finché l\'anomalia non è risolta.',
            'Chi gestisce i mezzi prende in carico l\'anomalia, annota l\'intervento e la chiude come risolta; resta registrato chi l\'ha creata, chi l\'ha gestita e quando.']],
        ['Accessori di sollevamento', ['Funi, catene, brache in tessuto, ganci, grilli e maglie sono attrezzature con codice «AS-», targhetta incisa con il QR, dati del fabbricante, portata e valori nominali per le misure; non entrano nella programmazione né nei costi orari.',
            'Il controllo periodico (ogni tre mesi, o con la periodicità del tipo) lo fa la persona competente nominata (nomina PCS) dall\'app o dal gestionale, con la checklist del tipo, le misure e le foto; il programma calcola l\'esito minimo dai criteri di scarto della P15.I01.',
            'Esiti: idoneo, idoneo da tenere sotto controllo, non idoneo. Un accessorio non idoneo va subito fuori servizio; il programma apre l\'azione correttiva (ricontrollo, riparazione dal fabbricante, sostituzione o distruzione) e avvisa il ruolo sicurezza, che riceve anche gli avvisi dei controlli in scadenza e scaduti.',
            'Gli accessori dismessi restano nel registro (M015_002) con data e motivo.']],
        ['GPS e gasolio', ['Il GPS registra posizioni, km, autisti e presenza dei mezzi sul cantiere; i dati servono alla verifica delle ore (control room) e ai km nelle prestazioni.',
            'Il registro del gasolio tiene cisterne, carichi e rifornimenti ai mezzi, controlla i consumi anomali e prepara i consuntivi per le accise e le comunicazioni all\'Agenzia delle Dogane.']]],
    'stati' => ['Stati dell\'anomalia' => 'SQ_STATI_ANOMALIA', 'Stati del mezzo e dell\'attrezzatura' => 'SQ_STATI_RISORSA'],
    'registrazioni' => [['Anagrafica e documenti dei mezzi con scadenze', 'Mezzi e attrezzature', 'Ufficio mezzi', 'Per tutta la vita del mezzo e 10 anni'], ['Anomalie con foto e gestione', 'Anomalie mezzi e attrezzature', 'Segnalante, ufficio mezzi', '10 anni'], ['Registro dei controlli degli accessori di sollevamento (M015_001 e M015_002)', 'Sicurezza → Accessori di sollevamento', 'Persona competente, ruolo sicurezza', 'Per tutta la vita dell\'accessorio e 10 anni'],
        ['Eventi (revisioni, verifiche, manutenzioni)', 'Calendario dei mezzi', 'Ufficio mezzi', 'Per tutta la vita del mezzo'], ['Registro del gasolio', 'Gasolio', 'Magazzino', 'Secondo la normativa sulle accise (almeno 5 anni)']],
    'indicatori' => 'docaz_ind_mezzi'],

'PR-08' => ['titolo' => 'Ricerca, selezione e assunzione del personale', 'funzioni' => ['str_hr', 'str_selezione', 'str_hr_autorizza'],
    'input' => 'Fabbisogno di personale delle aree, curriculum ricevuti', 'output' => 'Persona assunta con lettera firmata e documenti di assunzione',
    'scopo' => 'Definire come si richiede personale, si selezionano i candidati, si preparano, si autorizzano e si firmano proposte e lettere di assunzione, assicurando requisiti di legge e del contratto collettivo e tracciabilità di ogni passaggio.',
    'campo' => 'Ricerca e selezione di personale dipendente e valutazione di candidature spontanee, in tutte le aree.',
    'rif' => ['UNI EN ISO 9001:2015, punti 7.1.2 (persone) e 7.2 (competenza)', 'D.Lgs. 104/2022 (informazioni sul rapporto di lavoro)', 'Contratti collettivi applicati', 'Regolamento (UE) 2016/679 (dati dei candidati)', 'PR-09 Personale'],
    'modalita' => [
        ['Richiesta all\'ufficio personale', ['Il responsabile dell\'area (funzione «richieste all\'ufficio personale») invia la richiesta: ricerca e selezione (ruolo, numero di persone, descrizione, area) oppure valutazione di un curriculum ricevuto.',
            'L\'ufficio personale riceve un\'email per ogni nuova richiesta e la prende in carico; chi ha richiesto riceve un\'email a ogni cambio di stato.',
            'Un curriculum da valutare crea il candidato come persona in stato «potenziale» con il CV allegato e le parole chiave (esperienze, abilità) ricercabili con «Cerca nei CV».']],
        ['Selezione', ['L\'ufficio personale aggiunge i candidati alla richiesta (persone già presenti o nuovi potenziali con CV), programma i colloqui con data e ora e ne registra l\'esito: idoneo, non idoneo, ritirato.',
            'Prima del colloquio il candidato sottoscrive i moduli previsti (consenso e informativa sul trattamento dei dati, dichiarazione del candidato).']],
        ['Proposta di assunzione', ['Per il candidato idoneo (o direttamente per una persona già presente) si crea la proposta, numerata P-anno-numero, scegliendo contratto collettivo, livello e modello.',
            'Si compilano i dati del contratto: tempo pieno o parziale, determinato o indeterminato, decorrenza, scadenza, durata, luogo di lavoro, categoria, qualifica, livello, mansione, retribuzione, ore, giornate, periodo di prova, esigenze. Il programma avvisa dei dati mancanti nell\'anagrafica.',
            'La proposta passa «da autorizzare»: chi ha il permesso di autorizzare come datore di lavoro riceve l\'email, la verifica e la autorizza; la sua firma viene stampata sul documento. Finché non è autorizzata la stampa riporta la scritta BOZZA. Ogni modifica successiva la riporta in bozza.',
            'La proposta autorizzata si invia al candidato per email (con la lettera in Word e il link) o con WhatsApp (link personale valido 30 giorni); si registra se è accettata o rifiutata, e la proposta va tra i documenti del candidato.']],
        ['Lettera di assunzione', ['Dalla proposta accettata si crea la lettera di assunzione (A-anno-numero) con il modello del contratto collettivo; il programma propone i moduli previsti per quel contratto (TFR, detrazioni, informativa sulle condizioni di lavoro…).',
            'Anche la lettera va autorizzata dal datore di lavoro; si stampa con i moduli o si scarica il pacchetto con Word e moduli PDF.',
            'Firmata la lettera, il programma crea nella scheda della persona il documento di assunzione (decorrenza, scadenza, tipo di contratto, livello, lettera allegata), la persona passa «in forza» o «assunzione programmata» e la richiesta si chiude.']]],
    'stati' => ['Stati della richiesta' => 'HR_STATI_RICHIESTA', 'Stati del candidato' => 'HR_STATI_CANDIDATO', 'Stati di proposte e lettere' => 'HR_STATI_LETTERA'], 'flusso' => 'hr',
    'autorizzazioni' => 'Proposte e lettere di assunzione si inviano solo dopo l\'autorizzazione di chi ha la funzione «autorizzare proposte e assunzioni come datore di lavoro»; l\'autorizzazione registra chi e quando e appone la firma caricata dalla persona autorizzata.',
    'registrazioni' => [['Richieste, candidati, colloqui con esito', 'Personale → Selezione e assunzioni', 'Ufficio personale', 'Candidati non assunti: 24 mesi; poi si cancellano o si rendono anonimi'],
        ['Storico di stati, date e utenti di richieste, candidati e lettere', 'Selezione e assunzioni', 'Automatica', 'Come il documento'], ['Proposte e lettere con autorizzazione e firma', 'Selezione e assunzioni; documenti del dipendente', 'Ufficio personale, datore di lavoro', 'Durata del rapporto e 10 anni'],
        ['Curriculum con parole chiave', 'Documenti della persona', 'Ufficio personale', 'Come i candidati']],
    'modelli' => 'docaz_mod_hr', 'indicatori' => 'docaz_ind_hr'],

'PR-09' => ['titolo' => 'Gestione del personale, presenze, ferie e permessi', 'funzioni' => ['str_personale', 'str_dip_sensibili', 'str_ferie', 'str_presenze', 'paghe', 'app_ferie'],
    'input' => 'Assunzioni, documenti del personale, timbrature, richieste di ferie', 'output' => 'Anagrafica aggiornata, ferie autorizzate, presenze e ore per le paghe',
    'scopo' => 'Definire come si gestiscono l\'anagrafica e i documenti del personale, le richieste di ferie e permessi e la rilevazione delle presenze.',
    'campo' => 'Tutto il personale dipendente, in tutte le divisioni.',
    'rif' => ['UNI EN ISO 9001:2015, punto 7.1.2', 'Contratti collettivi applicati', 'Regolamento (UE) 2016/679', 'PR-08 Selezione', 'PR-10 Formazione', 'PR-17 Contestazioni'],
    'modalita' => [
        ['Anagrafica e documenti', ['Ogni persona ha un\'unica anagrafica per l\'azienda (dati anagrafici, residenza, contatti, mansione, aree, contratto collettivo e livello, alloggio, taglie per i DPI) e lo storico di ogni modifica.',
            'Lo stato (in forza, assunzione programmata, potenziale, cessato) si calcola dalle date dei documenti del contratto (assunzione, variazioni, cessazione).',
            'I documenti si archiviano per tipo nella scheda, con date, validità, livello e storico dei rinnovi. I tipi segnati come sensibili (salute, provvedimenti disciplinari, buste paga e altri) e i campi sensibili dell\'anagrafica sono visibili solo a chi ha il permesso «dati sensibili».']],
        ['Ferie e permessi', ['Il dipendente chiede ferie (a giornate) o permessi (a ore) dall\'app o dal gestionale, scegliendo i giorni sul calendario. La richiesta è un documento numerato.',
            'La richiesta segue i passi del flusso autorizzativo delle ferie della divisione (tabella più sotto): ogni passo riceve la notifica, approva o rifiuta (il rifiuto richiede la motivazione); all\'ultima approvazione è autorizzata.',
            'Il dipendente può rettificare (nuova revisione, il flusso riparte) o annullare la propria richiesta; riceve la notifica di ogni esito.',
            'Le giornate autorizzate entrano nelle presenze come giustificativi (ferie, permessi a ore).',
            'Se l\'azienda attiva le scadenze, l\'app ricorda al dipendente di chiedere le ferie dei periodi indicati entro la data stabilita e, scaduto il termine, blocca l\'inizio del lavoro finché non le chiede.']],
        ['Presenze e paghe', ['Le presenze del mese si formano dalle ore scelte dalla control room (Strade) o dalla rilevazione ore (Facility) e dai giustificativi.',
            'L\'ufficio paghe verifica il mese ed esporta le ore per il consulente del lavoro.']]],
    'stati' => ['Stati della richiesta di ferie' => 'FERIE_STATI', 'Stati del dipendente' => 'STR_DIP_STATI'], 'flusso' => 'ferie',
    'registrazioni' => [['Anagrafica con storico delle modifiche', 'Personale → Anagrafica', 'Ufficio personale', 'Durata del rapporto e 10 anni'], ['Documenti del personale con storico dei rinnovi', 'Scheda del dipendente', 'Ufficio personale', 'Durata del rapporto e 10 anni (salvo termini di legge più lunghi)'],
        ['Richieste di ferie con giorni ed eventi di approvazione', 'Ferie e permessi', 'Dipendente, autorizzatori', '5 anni'], ['Presenze ed esportazioni per le paghe', 'Presenze, Ore paghe', 'Ufficio paghe', '10 anni']],
    'indicatori' => 'docaz_ind_personale'],

'PR-10' => ['titolo' => 'Formazione, sorveglianza sanitaria e scadenze del personale', 'funzioni' => ['str_eventi', 'str_pagamenti', 'str_personale'],
    'input' => 'Requisiti di formazione e idoneità per mansione e ruolo, scadenze', 'output' => 'Personale formato e idoneo, attestati archiviati, costi rendicontati',
    'scopo' => 'Assicurare che il personale abbia la formazione, l\'addestramento, le abilitazioni e l\'idoneità sanitaria richieste per la mansione e per i ruoli assegnati, e che le scadenze siano rispettate.',
    'campo' => 'Formazione obbligatoria (generale, specifica, preposti, addetti alle emergenze, segnaletica, abilitazioni ai mezzi), visite mediche, altri requisiti del personale.',
    'rif' => ['UNI EN ISO 9001:2015, punto 7.2', 'D.Lgs. 81/2008, artt. 37 (formazione), 41 (sorveglianza sanitaria), 73 (abilitazioni)', 'Accordi Stato-Regioni sulla formazione', 'PR-11 Sicurezza'],
    'modalita' => [
        ['Requisiti e scadenze', ['I requisiti sono tipi di documento del personale con validità in mesi e modalità di rinnovo (nuovo documento o aggiornamento dello stesso); il programma calcola le scadenze e mostra i documenti scaduti o in scadenza.',
            'La programmazione delle squadre verifica i requisiti per ruolo e per mezzo (PR-04).']],
        ['Programmazione di corsi e visite', ['L\'ufficio personale crea l\'evento nel calendario: documento da fare o aggiornare, descrizione, data e orari, fornitore, luogo, DPI e attrezzatura occorrente.',
            'I partecipanti si aggiungono uno per uno oppure dai «suggeriti»: le persone in forza con il documento scaduto o in scadenza (entro 60 giorni) o mancante, non ancora programmate.',
            'Ogni partecipante riceve l\'avviso; il suo documento riceve la data prevista di acquisizione.']],
        ['Esito e costi', ['A evento svolto si registra l\'esito per partecipante; il documento della persona si crea o si aggiorna con le nuove date, e si allega l\'attestato o il giudizio di idoneità (con eventuali limitazioni, documento sensibile).',
            'I costi del corso si compongono dalle voci del listino del fornitore (a persona o a corpo); l\'amministrazione dichiara pagati i corsi e prepara la prefatturazione (RP).']]],
    'registrazioni' => [['Eventi con partecipanti, esiti e costi', 'Personale → Calendario, Corsi e pagamenti', 'Ufficio personale', '10 anni'], ['Attestati e idoneità', 'Documenti del dipendente', 'Ufficio personale', 'Durata del rapporto e 10 anni; sanitari secondo il D.Lgs. 81/2008']],
    'indicatori' => 'docaz_ind_formazione'],

'PR-11' => ['titolo' => 'Salute e sicurezza: organigramma, nomine e sicurezza operativa', 'funzioni' => ['organigramma', 'str_sicurezza', 'str_visite', 'str_programma', 'app_sicurezza', 'app_visite', 'app_organigramma'],
    'input' => 'Obblighi del D.Lgs. 81/2008, valutazione dei rischi, organizzazione', 'output' => 'Organigrammi della sicurezza, nomine valide, schede di sicurezza compilate, verbali delle visite in cantiere con le azioni correttive',
    'scopo' => 'Definire come si tengono aggiornati organigrammi e nomine della sicurezza e come si registrano i controlli di sicurezza a inizio e fine lavoro.',
    'campo' => 'Tutte le aree e i cantieri.',
    'rif' => ['D.Lgs. 81/2008 (artt. 17, 18, 31, 38, 43, 47 e Titolo IV)', 'UNI EN ISO 9001:2015, punto 5.3', 'PR-10 Formazione'],
    'modalita' => [
        ['Organigrammi e nomine', ['L\'organigramma aziendale e gli organigrammi della sicurezza per area si disegnano nel programma; le caselle collegate a un tipo di nomina mostrano da sole le persone con la nomina valida.',
            'Ogni nomina (datore di lavoro, RSPP, medico competente, RLS, preposti, addetti antincendio e primo soccorso, altri) si registra con persona (dipendente o esterno), ambito (azienda o aree), data, scadenza e lettera firmata allegata.',
            'Il programma avvisa chi gestisce l\'organigramma a 60 e 30 giorni dalla scadenza, il giorno stesso e una settimana dopo; una nomina scaduta sparisce dagli organigrammi.',
            'I dipendenti vedono nell\'app l\'organigramma aziendale e quelli della sicurezza delle proprie aree con le nomine valide.']],
        ['Sicurezza operativa', ['Nella programmazione si assegnano i ruoli di sicurezza della squadra; il programma verifica gli attestati richiesti per ogni ruolo.',
            'A inizio lavoro ogni persona compila dall\'app i «3 minuti per la sicurezza» e la checklist; le schede restano registrate con data, ora, cantiere, timbratura ed esito, si stampano e si inviano.',
            'I documenti di sicurezza (POS, PSC, DUVRI, schede di sicurezza dei prodotti) si archiviano nella gestione documentale e si collegano a cantieri e contratti, così sono visibili nella programmazione e nell\'app.',
            'I DPI sono indicati sugli articoli e sui corsi; le taglie sono nell\'anagrafica del personale.']],
        ['Visite in cantiere degli addetti alla sicurezza', ['L\'addetto alla sicurezza visita le squadre programmate (anche a sorpresa o di notte) e compila il verbale dall\'app, anche senza rete: luogo, preposto, persone, mezzi e schemi vengono dalla programmazione; il programma mostra accanto alle voci quello che sa già (attestati scaduti, schede «3 minuti» e checklist del giorno, schemi, SIV, documenti dei mezzi).',
            'Ogni voce della checklist del cantiere e dei mezzi si valuta conforme, conforme con suggerimenti o non conforme (le altre restano non verificate), con nota e foto; una non conformità ha la sua gravità e la foto.',
            'Una non conformità del cantiere apre un\'azione correttiva con il preposto come responsabile e la scadenza secondo la gravità; una non conformità di un mezzo apre un\'anomalia del mezzo (grave = mezzo fermo). Con un pericolo grave e immediato l\'ispettore sospende i lavori.',
            'Il preposto firma il verbale con il dito (o si scrive perché non firma) e riceve l\'esito; non conformità gravi e sospensioni sono avvisate subito al ruolo sicurezza. L\'azione si chiude scrivendo cosa è stato fatto e se ha funzionato.',
            'Ogni mese si controllano la copertura (preposti senza visita da troppo tempo), l\'indice di conformità e le voci con più non conformità, per decidere formazione e richiami.']]],
    'registrazioni' => [['Organigrammi e nomine con lettere firmate', 'Personale → Organigramma e nomine', 'Chi gestisce l\'organigramma', 'Permanente'], ['Schede «3 minuti» e checklist', 'Schede di sicurezza', 'Automatica (app)', '10 anni'], ['Verbali delle visite in cantiere, foto, firme e azioni correttive', 'Sicurezza → Visite in cantiere', 'Addetto alla sicurezza', '10 anni']],
    'indicatori' => 'docaz_ind_sicurezza'],

'PR-12' => ['titolo' => 'Informazioni documentate e comunicazione interna', 'funzioni' => ['documenti', 'app_condividi', 'app_documenti'],
    'input' => 'Documenti da emettere, ricevere e conservare; comunicazioni al personale', 'output' => 'Documenti archiviati, collegati, con scadenze; letture confermate',
    'scopo' => 'Definire come si creano, si identificano, si approvano, si distribuiscono, si conservano e si aggiornano le informazioni documentate e come si comunicano i documenti importanti al personale.',
    'campo' => 'Documenti di origine interna ed esterna gestiti nel programma, in tutte le divisioni; questo manuale e le procedure.',
    'rif' => ['UNI EN ISO 9001:2015, punti 7.4 e 7.5'],
    'modalita' => [
        ['Documenti generati dal programma', ['Preventivi, contratti, lettere di assunzione, documenti di magazzino, prestazioni e gli altri documenti generati hanno tipo, numero progressivo nell\'anno, data, stato e storico degli stati; i modelli hanno versioni con data di validità.',
            'Il manuale e le procedure sono generati dalla configurazione del programma e hanno revisione e storico delle modifiche; le parti scritte a mano si modificano nella pagina della documentazione aziendale e ogni modifica genera una revisione.']],
        ['Gestione documentale', ['Gli altri documenti si archiviano con categoria e sottocategoria (tabella nel manuale), descrizione, data, scadenza, numero e note, e si collegano a uno o più oggetti (cliente, cantiere, contratto, dipendente, mezzo, fornitore, articolo…).',
            'I file hanno tipi ammessi, nomi casuali e sono conservati in cartelle non raggiungibili dal web; ogni caricamento registra chi e quando.',
            'I documenti con scadenza sono evidenziati prima della scadenza; le versioni superate restano nello storico.']],
        ['Comunicazione al personale', ['I documenti delle categorie segnate «nell\'app» (ordini di servizio, circolari, manuali, politica…) sono visibili agli operai nell\'app.',
            'Un documento nuovo blocca le altre funzioni dell\'app finché il dipendente non lo apre e conferma di averlo letto; chi ha il permesso vede chi ha letto ogni documento e quando.',
            'Le notifiche dei flussi arrivano nel programma, nell\'app e per email.']]],
    'registrazioni' => [['Documenti con categoria, date, collegamenti e file', 'Gestione documentale', 'Chi carica il documento', 'Secondo la natura del documento; permanente per i documenti del sistema'], ['Conferme di lettura', 'Documenti importanti dell\'app', 'Automatica', 'Durata del rapporto'], ['Revisioni del manuale e delle procedure', 'Amministrazione → Documentazione aziendale', 'Automatica', 'Permanente']],
    'indicatori' => 'docaz_ind_documenti'],

'PR-13' => ['titolo' => 'Segnalazioni, reclami, non conformità e azioni correttive', 'funzioni' => ['segnalazioni', 'rapportini', 'richieste'],
    'input' => 'Reclami dei clienti, non conformità interne, guasti, richieste di intervento, esiti di audit', 'output' => 'Segnalazione risolta e chiusa con causa e azione correttiva',
    'scopo' => 'Definire come si registrano, si analizzano, si risolvono e si chiudono reclami, non conformità e guasti, e come si individuano cause e azioni correttive.',
    'campo' => 'Segnalazioni dei clienti e interne su servizi, cantieri, fornitori e sistema di gestione.',
    'rif' => ['UNI EN ISO 9001:2015, punti 8.7 (output non conformi), 9.1.2 (soddisfazione del cliente), 10.2 (non conformità e azioni correttive)', 'PR-14 Richieste per email'],
    'modalita' => [
        ['Registrazione', ['Chi riceve la segnalazione la registra subito: data e ora, segnalato da, canale (telefono, email, PEC, WhatsApp, sopralluogo, verbale o ispezione, segnalazione interna), cliente, cantiere, destinazione, tipo (tabella più sotto), priorità, descrizione, scadenza per la risoluzione e responsabile.',
            'Le segnalazioni arrivate per email nascono dalla posta in arrivo con la mail e gli allegati (PR-14). Foto e documenti si allegano alla segnalazione.']],
        ['Gestione', ['Il responsabile prende in carico la segnalazione e la porta in lavorazione; l\'intervento si registra con un rapportino collegato, le cui ore non si fatturano.',
            'Se l\'intervento è a carico del cliente si indica e si crea la richiesta extra collegata (PR-03).',
            'Risolto il problema si registrano la causa e l\'azione correttiva per evitare che si ripeta; lo stato diventa «Risolta» con la data.',
            'Verificata l\'efficacia (anche con il cliente) la segnalazione si chiude; una segnalazione chiusa si può riaprire. Ogni passaggio di stato è registrato con data, utente e nota.']],
        ['Analisi', ['Le segnalazioni per tipo, cliente e cantiere, i tempi di risoluzione e le cause ricorrenti si analizzano nel riesame della direzione (indicatori più sotto e nel manuale).']]],
    'stati' => ['Stati della segnalazione' => 'STATI_SEGNALAZIONE'],
    'registrazioni' => [['Segnalazione con canale, tipo, priorità, causa, azione e allegati', 'Segnalazioni', 'Chi riceve / responsabile', '10 anni'], ['Storico degli stati', 'Segnalazione', 'Automatica', '10 anni'], ['Rapportini dell\'intervento', 'Rapportini', 'Gestore', '10 anni']],
    'modelli' => 'docaz_mod_segnalazioni', 'indicatori' => 'docaz_ind_segnalazioni'],

'PR-14' => ['titolo' => 'Richieste dei clienti per email', 'funzioni' => ['richieste', 'segnalazioni'],
    'input' => 'Email alla casella dedicata', 'output' => 'Richiesta extra o segnalazione nell\'azienda giusta, con la mail archiviata',
    'scopo' => 'Assicurare che ogni richiesta inviata dai clienti alla casella dedicata sia registrata, assegnata all\'azienda giusta e gestita.',
    'campo' => 'Casella email unica delle richieste, per le aziende con la divisione Facility.',
    'rif' => ['UNI EN ISO 9001:2015, punto 8.2.1 (comunicazione con il cliente)', 'PR-03', 'PR-13'],
    'modalita' => [
        ['Ricezione', ['Il programma legge periodicamente la casella dedicata (configurata dall\'amministratore generale con stato ed esito dell\'ultimo controllo) e mette ogni mail nella posta in arrivo comune.',
            'Per ogni mail riconosce con regole fisse (mittente esatto, dominio, cantiere citato, anche nelle mail inoltrate) cliente e cantiere in ogni azienda e suggerisce l\'azienda.']],
        ['Smistamento', ['Chi gestisce le richieste sceglie per ogni mail l\'azienda e cosa creare: richiesta extra (nasce «da controllare») o segnalazione (nasce «aperta» con canale Email e segnalato da = mittente).',
            'La mail originale (.eml) e i suoi allegati si archiviano nel documento creato; la mail smistata registra chi e quando l\'ha smistata.',
            'Poi si segue la procedura PR-03 o PR-13.']]],
    'registrazioni' => [['Posta in arrivo con esito dello smistamento', 'Richieste extra → Posta in arrivo', 'Chi gestisce le richieste', '10 anni'], ['Mail originale e allegati', 'Allegati della richiesta o della segnalazione', 'Automatica', 'Come il documento']],
    'indicatori' => 'docaz_ind_posta'],

'PR-15' => ['titolo' => 'Gestione del sistema informativo, delle modifiche e delle copie di sicurezza', 'funzioni' => [],
    'input' => 'Richieste di modifica del programma, nuove versioni, guasti', 'output' => 'Programma aggiornato e documentato, copie di sicurezza cifrate',
    'scopo' => 'Definire come si modificano, si provano, si pubblicano e si documentano le versioni del programma gestionale e dell\'app, e come si garantiscono copie di sicurezza e ripristino.',
    'campo' => 'Programma gestionale, app «IGSA lavoro», database, integrazioni.',
    'rif' => ['UNI EN ISO 9001:2015, punti 7.1.3 e 8.5.6 (controllo delle modifiche)', 'Regolamento (UE) 2016/679, art. 32', 'Allegato A Sistema informativo'],
    'modalita' => [
        ['Modifiche', ['Ogni modifica nasce da una richiesta della direzione; quando ci sono alternative, la scelta è della direzione.',
            'La modifica si sviluppa e si prova su una copia del programma e del database, con prove automatiche di tutte le funzioni toccate; poi si pubblica secondo il processo descritto nell\'allegato A.',
            'Le migrazioni del database non distruggono dati: ciò che si toglie si archivia.',
            'Ogni versione ha il resoconto, i dettagli tecnici e l\'etichetta su GitHub; l\'allegato A si aggiorna da solo.']],
        ['Configurazione', ['Ruoli, permessi, flussi autorizzativi, funzioni attive delle divisioni, tipi di documento, modelli e menu si configurano senza modificare il programma, dalle pagine di amministrazione e di impostazione; ogni modifica è registrata e si riflette in questo manuale.']],
        ['Copie di sicurezza e ripristino', ['Il programma fa una copia completa e cifrata del database prima di ogni modifica della struttura, prima di ogni azzeramento e su richiesta, conservando le ultime 10; i file sostituiti a ogni pubblicazione si conservano per gli ultimi 20 rilasci.',
            'La chiave privata per leggere le copie è custodita fuori dal server dal responsabile del sistema informativo.',
            'Il ripristino si esegue dall\'aggiornamento remoto con la copia scelta; il codice è anche su GitHub.']],
        ['Controlli periodici', ['Il controllo di integrità dei dati e il registro degli errori si verificano dopo ogni pubblicazione.']]],
    'registrazioni' => [['Resoconti e dettagli delle versioni', 'GitHub (docs/RESOCONTI.md, docs/SVILUPPI.md)', 'Sviluppo', 'Permanente'], ['Registro delle pubblicazioni e delle operazioni', 'Registro del programma', 'Automatica', 'Permanente'], ['Copie del database', 'Server, cifrate', 'Automatica', 'Ultime 30']],
    'indicatori' => 'docaz_ind_sistema'],

'PR-16' => ['titolo' => 'Gestione degli accessi e dei permessi', 'funzioni' => [],
    'input' => 'Ingressi, cambi di mansione, uscite del personale', 'output' => 'Utenti con i soli permessi necessari; accessi controllati',
    'scopo' => 'Assicurare che ogni persona acceda al programma e all\'app solo con le proprie credenziali e con i permessi necessari al proprio ruolo.',
    'campo' => 'Utenti del gestionale, utenti dell\'app, telefoni collegati, amministratori.',
    'rif' => ['Regolamento (UE) 2016/679, artt. 29 e 32', 'Allegato C Misure di sicurezza'],
    'modalita' => [
        ['Creazione e modifica', ['L\'amministratore crea l\'utente personale (mai condiviso) con email, e per ogni divisione a cui deve accedere assegna ruolo, eventuale area e sola lettura; gli amministratori d\'azienda gestiscono solo le aziende che amministrano.',
            'La password iniziale è provvisoria e va cambiata al primo accesso; deve avere almeno 10 caratteri con lettere e numeri.',
            'I permessi di ogni ruolo per ogni funzione (nessun accesso, sola lettura, modifica) si configurano in Amministrazione → Ruoli e permessi; le funzioni spente in una divisione spariscono per tutti.',
            'Gli operai accedono all\'app con utente e password e un ruolo «solo app»; poi l\'app si protegge con un PIN di 6 cifre.']],
        ['Accesso', ['Il gestionale richiede, oltre alla password, un codice inviato per email (valido 10 minuti, 5 tentativi); il dispositivo si può ricordare per 30 giorni.',
            'Dopo 8 tentativi errati in 15 minuti l\'accesso si blocca per 15 minuti; la sessione si chiude dopo il periodo di inattività configurato.']],
        ['Cambi e uscite', ['Al cambio di mansione si aggiornano ruolo e area; all\'uscita l\'utente si disattiva e il telefono dell\'app si scollega dall\'ufficio. Un telefono non usato per 30 giorni si scollega da solo.',
            'Gli accessi e le modifiche ai permessi sono nel registro; gli amministratori verificano periodicamente gli utenti attivi.']]],
    'registrazioni' => [['Utenti, accessi per divisione, ruoli', 'Amministrazione → Utenti e accessi', 'Amministratori', 'Permanente (utenti disattivati conservati)'], ['Permessi per ruolo', 'Amministrazione → Ruoli e permessi', 'Amministratori', 'Permanente'], ['Telefoni collegati e revoche', 'Amministrazione → Utenti dell\'app', 'Amministratori', 'Permanente'], ['Registro degli accessi e delle operazioni', 'Registro', 'Automatica', 'Permanente']],
    'indicatori' => 'docaz_ind_accessi'],

'PR-17' => ['titolo' => 'Contestazioni e provvedimenti disciplinari', 'funzioni' => ['str_disciplinari', 'str_disciplinari_richiesta', 'str_disciplinari_approva', 'str_disciplinari_paghe', 'str_dip_sensibili'],
    'input' => 'Fatto contestabile segnalato dal responsabile', 'output' => 'Contestazione, giustificazioni e provvedimento archiviati in modo riservato, sanzione verificata in busta paga',
    'scopo' => 'Definire come si contestano gli addebiti ai dipendenti e come si adottano, si applicano e si archiviano i provvedimenti disciplinari, nel rispetto della legge, dei termini del contratto collettivo e della riservatezza.',
    'campo' => 'Tutto il personale dipendente.',
    'rif' => ['Legge 300/1970, artt. 4 e 7', 'Codice civile, artt. 2104, 2105, 2106, 2119', 'Contratti collettivi applicati (codice disciplinare)', 'Regolamento (UE) 2016/679'],
    'modalita' => [
        ['Richiesta', ['Il capo cantiere, chi ha il permesso o il responsabile nell\'organigramma aziendale chiede la contestazione in Personale → Contestazioni disciplinari: data e ora, luogo o cantiere, esposizione precisa del fatto, persone coinvolte, testimoni; allega foto e verbali.',
            'Se la prova viene da GPS, telecamere o altri strumenti di controllo, la richiesta lo segnala: si usa solo con l\'informativa ai lavoratori e l\'accordo o l\'autorizzazione previsti dall\'art. 4 della Legge 300/1970.']],
        ['Istruttoria', ['L\'ufficio personale prende in carico la pratica, chiarisce i fatti nella chat della pratica con chi ha chiesto e con la direzione, verifica il CCNL del rapporto, le infrazioni previste dal codice disciplinare e i precedenti degli ultimi due anni.']],
        ['Contestazione', ['L\'ufficio personale redige la contestazione specifica con il modello aziendale; può chiedere una prima bozza all\'intelligenza artificiale (solo premendo il pulsante, con dati senza nomi) che va sempre verificata.',
            'Il legale rappresentante approva e firma; la lettera si consegna a mano con firma per ricevuta, con raccomandata o PEC (WhatsApp solo come anticipo). La data di ricezione fa partire i termini.',
            'Il dipendente ha almeno 5 giorni (o il termine del contratto collettivo) per presentare le giustificazioni, anche a voce e con l\'assistenza di un rappresentante sindacale.']],
        ['Provvedimento', ['Trascorso il termine e valutate le giustificazioni, entro il termine del CCNL, l\'ufficio personale propone il provvedimento proporzionato previsto dal codice disciplinare (o la chiusura senza provvedimento), il legale rappresentante lo approva e lo si comunica per iscritto con l\'avviso del collegio di conciliazione (20 giorni).',
            'Multa e sospensione restano «da verificare in busta paga» finché l\'ufficio paghe conferma il mese in cui sono state applicate; se il dipendente impugna, la sanzione resta sospesa.']],
        ['Archiviazione riservata', ['La pratica con richiesta, chat, lettere, ricevute, giustificazioni e cronologia resta nel programma e la vede solo chi ha il permesso; ogni passaggio è registrato con chi e quando.']]],
    'registrazioni' => [['Pratiche disciplinari (richiesta, lettere, ricevute, giustificazioni, provvedimento, busta paga)', 'Personale → Contestazioni disciplinari', 'Ufficio personale', 'Durata del rapporto e 10 anni; ai fini della recidiva valgono 2 anni'], ['Registro delle contestazioni', 'Personale → Contestazioni disciplinari → Archivio e registro', 'Ufficio personale', 'Permanente']],
    'indicatori' => 'docaz_ind_disciplina'],

'PR-18' => ['titolo' => 'Protezione dei dati personali', 'funzioni' => ['str_dip_sensibili'],
    'input' => 'Trattamenti dei dati, richieste degli interessati, incidenti', 'output' => 'Registro dei trattamenti aggiornato, richieste evase, violazioni gestite',
    'scopo' => 'Definire come l\'azienda tiene aggiornato il registro dei trattamenti, risponde alle richieste degli interessati e gestisce le violazioni dei dati personali.',
    'campo' => 'Tutti i trattamenti di dati personali svolti con il programma e l\'app.',
    'rif' => ['Regolamento (UE) 2016/679, artt. 12-22, 24, 28, 30, 32-34', 'D.Lgs. 196/2003 come modificato dal D.Lgs. 101/2018', 'Allegati B, C e D'],
    'modalita' => [
        ['Registro e misure', ['Il registro dei trattamenti (allegato B) e le misure di sicurezza (allegato C) si generano dalla struttura del programma e si aggiornano a ogni modifica; il titolare li riesamina almeno una volta l\'anno e completa finalità, conservazione e destinatari.',
            'I fornitori che trattano dati per conto dell\'azienda si nominano responsabili del trattamento (art. 28) e la nomina si archivia nella gestione documentale.',
            'Gli utenti del programma sono le persone autorizzate al trattamento, ciascuno nei limiti dei permessi del suo ruolo (PR-16).']]],
    'testi' => ['priv_diritti', 'priv_breach'],
    'registrazioni' => [['Registro dei trattamenti e misure', 'Documentazione aziendale, allegati B e C', 'Titolare', 'Permanente, con le revisioni'], ['Richieste degli interessati e risposte', 'Gestione documentale', 'Titolare', '5 anni'], ['Registro delle violazioni', 'Gestione documentale', 'Titolare', 'Permanente']],
    'indicatori' => 'docaz_ind_privacy'],

'PR-19' => ['titolo' => 'Uso dell\'intelligenza artificiale', 'funzioni' => ['str_disciplinari', 'rda', 'app_rda', 'str_anagrafiche', 'alloggi', 'str_programma', 'str_costi'],
    'input' => 'Richiesta dell\'utente in uno dei punti programmati (pulsante 🤖)', 'output' => 'Proposta (bozza, elenco di articoli, giudizio sui doppioni) che l\'utente accetta, corregge o scarta; registro delle chiamate',
    'scopo' => 'Definire come l\'azienda usa l\'intelligenza artificiale nel programma gestionale: solo come strumento di proposta, su richiesta dell\'utente, nei punti programmati uno per uno, con decisione sempre umana, dati minimi e tracciabilità.',
    'campo' => 'Tutti gli utenti del programma e dell\'app che usano i pulsanti 🤖 e chi amministra l\'intelligenza artificiale.',
    'rif' => ['Regolamento (UE) 2024/1689 (AI Act), in particolare art. 4 (alfabetizzazione) e art. 26 (obblighi di chi usa i sistemi)', 'Legge 23 settembre 2025, n. 132, art. 11 (intelligenza artificiale e lavoro)', 'D.Lgs. 152/1997, art. 1-bis (informazioni sui sistemi automatizzati)', 'Regolamento (UE) 2016/679 e D.Lgs. 196/2003', 'Legge 300/1970, artt. 4 e 7', 'PR-17, PR-18'],
    'modalita' => [
        ['Principio fondamentale: l\'intelligenza artificiale non inventa nulla', ['In ogni suo uso, senza eccezioni, l\'intelligenza artificiale lavora solo sui dati che il programma le fornisce e, quando cerca sul web, solo su quello che trova davvero nelle pagine. Non aggiunge fatti, persone, date, orari, luoghi, numeri, misure, prezzi, codici, norme, sentenze o fonti. Se un dato manca lo dichiara, non lo suppone. Vale in particolare per le contestazioni e i provvedimenti disciplinari.',
            'La regola è scritta dal programma in testa a ogni richiesta all\'intelligenza artificiale, in tutti i punti, e non si può togliere dalle impostazioni.',
            'Il programma controlla ogni risposta prima di mostrarla: nelle bozze disciplinari segnala in rosso ogni data, ora o numero che non sta nei dati della pratica e toglie le fonti che non risultano dalle pagine trovate; dal CCNL tiene solo i valori con le parole esatte del testo; negli articoli propone solo articoli che esistono in anagrafica e scarta le descrizioni con parole che l\'utente non ha scritto; nei pernotti tiene solo strutture con una pagina trovata, prezzi con la pagina da cui vengono, indirizzi e telefoni che si leggono nelle pagine.',
            'Nessun controllo automatico può escludere ogni errore di un modello linguistico: per questo nessuna proposta diventa un dato senza la lettura e il clic di una persona, che ne risponde. Chi trova un\'informazione inventata la scarta e la segnala all\'amministratore (capitolo «Errori e segnalazioni»).']],
        ['Principi', ['Su richiesta: l\'intelligenza artificiale si attiva solo quando l\'utente preme il pulsante 🤖; nessuna chiamata automatica, pianificata o in background. Il programma rifiuta ogni chiamata che non arrivi da un pulsante (richiesta inviata dall\'utente).',
            'Solo nei punti programmati: i punti di utilizzo sono elencati uno per uno nel programma (tabella al capitolo 9); un punto nuovo si aggiunge solo con una nuova versione del programma, documentata nei resoconti, e si accende in Amministrazione → Intelligenza artificiale.',
            'Solo proposte: l\'intelligenza artificiale non salva, non invia, non approva e non cambia dati. Ogni proposta diventa un dato solo quando l\'utente la accetta con un clic, e passa dagli stessi controlli del programma (permessi, campi obbligatori, vincoli del database) come se l\'avesse scritta a mano. Non ha accesso al database: riceve solo il testo che il programma le prepara.',
            'Decisione umana: le decisioni (contestazioni, provvedimenti, acquisti, anagrafiche) restano delle persone e dei ruoli previsti dalle procedure; la proposta va sempre letta e verificata.',
            'Trasparenza: accanto a ogni pulsante un riquadro spiega cosa fa, come funziona, quali dati invia e quanto costa.']],
        ['Dati', ['Si inviano solo i dati necessari al punto. Nei procedimenti disciplinari nome, codice fiscale e indirizzo del lavoratore sono sostituiti da segnaposto, dei testimoni si invia solo il numero; negli articoli non si inviano dati di persone.',
            'Il fornitore (Anthropic, API commerciale) tratta i dati come responsabile del trattamento e non li usa per addestrare i modelli; la nomina si archivia come previsto da PR-18.',
            'Non si inviano categorie particolari di dati (salute, dati sindacali), dati di geolocalizzazione o di videosorveglianza.']],
        ['Amministrazione', ['L\'amministratore imposta in Amministrazione → Intelligenza artificiale la chiave API (cifrata), il modello per ogni punto, l\'interruttore di ogni punto e il limite di spesa mensile, oltre il quale i pulsanti si fermano.',
            'Il registro delle chiamate (chi, quando, punto, pratica, modello, costo, esito, scelta finale dell\'utente) si controlla almeno ogni tre mesi e nel riesame della direzione.']],
        ['Lavoratori e formazione', ['Prima di usare l\'intelligenza artificiale in processi che riguardano il rapporto di lavoro si consegna l\'informativa ai lavoratori e alle rappresentanze sindacali (testo sotto).',
            'Gli utenti dei pulsanti ricevono una breve formazione su come leggere e verificare le proposte e sui limiti dello strumento (errori possibili, fonti da controllare).']],
        ['Errori e segnalazioni', ['Una proposta sbagliata non si accetta: si corregge o si scarta. Errori ripetuti o proposte inappropriate si segnalano all\'amministratore, che può spegnere il punto; i casi rilevanti si trattano come non conformità (PR-13).']]],
    'testi' => ['ia_informativa'],
    'modelli' => 'docaz_mod_ia',
    'registrazioni' => [['Registro delle chiamate all\'intelligenza artificiale', 'Amministrazione → Intelligenza artificiale (tabella ia_chiamate)', 'Programma, automaticamente', '5 anni'], ['Proposte accettate', 'Nelle pratiche e nei documenti in cui sono state usate', 'Utente che le accetta', 'Come il documento'], ['Informativa consegnata', 'Scheda del dipendente', 'Ufficio personale', 'Durata del rapporto']],
    'indicatori' => 'docaz_ind_ia'],
];
const DOCAZ_STATI_RAPPORTINO = ['in_corso' => 'In corso', 'eseguito' => 'Eseguito (PDF caricato)', 'fatturabile' => 'Fatturabile (ore bloccate)', 'fatturato' => 'Fatturato (numero e data fattura)'];
const DOCAZ_STATI_RILEVAZIONE = ['da_inserire' => 'Da inserire', 'inserito' => 'Inserito', 'controllato' => 'Controllato'];

/** Una procedura completa. */
function docaz_procedura(int $az, string $cod, array $p): array
{
    $S = []; $DV = docaz_divisioni($az); $TUTTE = FUNZIONI + FUNZIONI_STRADE;
    $dove = $p['funzioni'] ? array_column(array_filter($DV, fn($d) => array_filter($p['funzioni'], fn($k) => funzione_attiva((int)$d['id'], $d['codice'], $k))), 'nome') : array_column($DV, 'nome');
    $S[] = ['titolo' => '1. Scopo', 'blocchi' => [da_p($p['scopo'])]];
    $S[] = ['titolo' => '2. Campo di applicazione', 'blocchi' => [da_p($p['campo']), da_p($dove ? 'Divisioni in cui il processo è attivo nel programma: ' . implode(', ', $dove) . '.' : 'Il processo non è attivo nel programma per questa azienda.')]];
    $io = []; foreach (DOCAZ_ISTRUZIONI as $ci => $x) if ($x['padre'] === $cod) $io[] = "$ci Istruzione operativa · " . $x['titolo'];
    $S[] = ['titolo' => '3. Riferimenti', 'blocchi' => [da_ul(array_merge([DOCAZ_RIF_SGQ], $io, $p['rif']))]];
    $B = [];
    if ($p['funzioni']) {
        $fl = array_values(array_filter(array_map(fn($f) => $TUTTE[$f][0] ?? null, $p['funzioni'])));
        $B[] = da_p('Funzioni del programma usate nel processo: ' . implode('; ', $fl) . '.');
        $B[] = da_p('Matrice delle responsabilità dalla configurazione dei permessi: M = esegue e registra (responsabile dell\'attività), L = consulta. L\'amministratore generale ha tutti i permessi.');
        foreach ($DV as $d) if (in_array($d['nome'], $dove, true)) { $B[] = da_h($d['nome']); $B[] = docaz_matrice((int)$d['id'], $d['codice'], $p['funzioni']); }
    } else $B[] = da_p($cod === 'PR-15' ? 'Responsabile del sistema informativo: l\'amministratore generale del programma, che autorizza le modifiche, custodisce la chiave delle copie e la chiave di pubblicazione. Sviluppo e assistenza: chi sviluppa il programma per conto dell\'azienda.' : 'Amministratore generale (tutte le aziende) e amministratori d\'azienda (solo le aziende che amministrano): gestiscono utenti, accessi, ruoli e permessi. Ogni utente è responsabile della custodia delle proprie credenziali e del proprio telefono.');
    $S[] = ['titolo' => '4. Responsabilità', 'blocchi' => $B];
    $B = [];
    foreach ($p['modalita'] as [$tit, $passi]) { $B[] = da_h($tit); $B[] = da_ol($passi); }
    foreach ($p['testi'] ?? [] as $k) $B[] = da_txt($az, $k);
    if ($cod === 'PR-09') { $c = ferie_cfg($az); $reg = array_map(fn($r) => 'ferie di ' . docaz_mese((int)($r['mese'] ?? 0)) . ' da chiedere entro il ' . preg_replace('/^(\d\d)-(\d\d)$/', '$2/$1', (string)($r['entro'] ?? '')), (array)($c['regole'] ?? []));
        $B[] = da_p(!empty($c['attivo']) ? 'Scadenze per la richiesta delle ferie in vigore: ' . ($reg ? implode('; ', $reg) : 'nessuna') . '.' : 'Scadenze per la richiesta delle ferie: non attive in questa azienda.'); }
    $S[] = ['titolo' => '5. Modalità operative', 'blocchi' => $B];
    if (!empty($p['stati'])) { $B = [];
        foreach ($p['stati'] as $tit => $c) if (defined($c)) { $B[] = da_h($tit); $B[] = da_p('Stati possibili, nell\'ordine in cui si presentano di solito: ' . implode('; ', array_values(constant($c))) . '. Ogni passaggio è registrato con data e utente.'); }
        $S[] = ['titolo' => '6. Stati', 'blocchi' => $B ?: [da_p('—')]]; }
    if (!empty($p['flusso']) || !empty($p['autorizzazioni'])) { $B = [];
        if (!empty($p['autorizzazioni'])) $B[] = da_p($p['autorizzazioni']);
        if (!empty($p['flusso'])) { $F = docaz_flussi($az, $p['flusso']);
            if (!$F && empty($p['autorizzazioni'])) $B[] = da_p('Nessun flusso autorizzativo configurato.');
            foreach ($F as $f) { $B[] = da_h('Flusso «' . docaz_tipo_flusso($f['tipo']) . '» · ' . $f['dn']); $B[] = docaz_passi($f['passi'], $f['div']);
                if ($f['agg']) $B[] = da_p('Configurato in Amministrazione → Flussi autorizzativi; ultima modifica il ' . docaz_d($f['agg']) . ($f['da'] ? ' da ' . $f['da'] : '') . '.'); } }
        $S[] = ['titolo' => '7. Autorizzazioni', 'blocchi' => $B]; }
    $S[] = ['titolo' => '8. Registrazioni', 'blocchi' => [da_tab(['Registrazione', 'Dove si conserva', 'Chi la produce', 'Conservazione'], $p['registrazioni'])]];
    if (!empty($p['modelli'])) $S[] = ['titolo' => '9. Modelli e moduli', 'blocchi' => ($p['modelli'])($az)];
    if (!empty($p['padre'])) $S[0]['blocchi'][] = da_p('Istruzione operativa della procedura ' . $p['padre'] . ' «' . DOCAZ_PROCEDURE[$p['padre']]['titolo'] . '».');
    if (!empty($p['indicatori'])) { $I = ($p['indicatori'])($az); $S[] = ['titolo' => '10. Indicatori', 'blocchi' => [da_p('Calcolati dal programma alla data del documento.'), da_tab(['Indicatore', 'Valore'], $I, true)]]; }
    $S[] = ['titolo' => '11. Note ed eccezioni', 'blocchi' => [da_txt($az, (str_starts_with($cod, 'IO') ? 'io_' . str_replace('.', '_', substr($cod, 3)) : 'pr_' . substr($cod, 3)) . '_note')]];
    return ['codice' => $cod, 'titolo' => $p['titolo'], 'sezioni' => $S];
}

/* ---------- modelli ---------- */
/** Versioni di un modello (preventivi_modelli / contratti_modelli) o modello di partenza. */
function docaz_mod_versioni(int $az, string $tab, string $file, string $base): array
{
    $V = docaz_righe("SELECT id, valido_dal, nota, modello, creato_da FROM $tab WHERE azienda_id = $az ORDER BY valido_dal");
    if (!$V) { $m = json_decode((string)@file_get_contents(__DIR__ . "/modelli/$file"), true); $V = [['id' => 0, 'valido_dal' => '', 'nota' => 'Modello di partenza del programma', 'modello' => json_encode(is_array($m) ? $m : json_decode($base, true)), 'creato_da' => '']]; }
    return $V;
}
function docaz_mod_sezioni(array $m): string
{
    $T = ['testo' => 'testo', 'offerta' => 'tabella del canone (quantità, importo, totale)', 'tariffe' => 'tabella delle tariffe extra (importo, unità di misura, note)'];
    return implode('; ', array_map(fn($s, $i) => ($i + 1) . '. ' . trim((string)($s['titolo'] ?? '')) . (($s['tipo'] ?? 'testo') !== 'testo' ? ' (' . ($T[$s['tipo']] ?? $s['tipo']) . ')' : ''), $m['sezioni'] ?? [], array_keys($m['sezioni'] ?? [])));
}
function docaz_mod_preventivo(int $az): array
{
    $V = docaz_mod_versioni($az, 'preventivi_modelli', 'preventivo_modello.json', MODELLO_PREVENTIVO_BASE);
    $B = [da_p('Il modello del preventivo ha versioni, ciascuna valida da una data: un preventivo usa la versione in vigore alla sua data e la ricorda, così i preventivi già fatti non cambiano quando il modello si aggiorna. Si gestisce in Commerciale → Modello del preventivo.')];
    $B[] = da_tab(['Versione valida dal', 'Nota', 'Titolo', 'Sezioni'], array_map(function ($v) { $m = json_decode((string)$v['modello'], true) ?: [];
        return [$v['valido_dal'] && $v['valido_dal'] > '2000-01-01' ? docaz_d($v['valido_dal']) : 'dall\'inizio', (string)$v['nota'], (string)($m['titolo'] ?? ''), docaz_mod_sezioni($m)]; }, $V));
    $B[] = da_p('Documenti prodotti: preventivo in Word e PDF con intestazione; allegati del preventivo: copia stampata e firmata, documenti a corredo, PDF inviato.');
    return $B;
}
function docaz_mod_contratto(int $az): array
{
    $V = docaz_mod_versioni($az, 'contratti_modelli', 'contratto_modello.json', MODELLO_CONTRATTO_BASE);
    $B = [da_p('Il modello del contratto ha versioni, ciascuna valida da una data; il contratto usa la versione in vigore alla sua data. Si gestisce in Commerciale → Modello del contratto. Gli articoli si adattano nel singolo contratto senza cambiare il modello.')];
    foreach ($V as $v) { $m = json_decode((string)$v['modello'], true) ?: [];
        $B[] = da_h('Versione ' . ($v['valido_dal'] && $v['valido_dal'] > '2000-01-01' ? 'valida dal ' . docaz_d($v['valido_dal']) : 'di partenza') . ($v['nota'] ? ' · ' . $v['nota'] : ''));
        $B[] = da_tab(['Voce', 'Contenuto'], [['Titolo', (string)($m['titolo'] ?? '')], ['Appaltatore', (string)($m['appaltatoreNome'] ?? '')], ['Firmatario', (string)($m['firmatario'] ?? '')], ['Oggetto proposto', (string)($m['oggetto'] ?? '')],
            ['Articoli', docaz_mod_sezioni($m)], ['Clausole approvate specificamente (artt. 1341-1342 c.c.)', mb_substr(trim(strip_tags((string)($m['clausole'] ?? ''))), 0, 600)]]); }
    $B[] = da_p('Documenti prodotti: contratto in Word e PDF; report del contratto in PDF (solo ore, oppure ore e canone); Excel di canoni, budget e assunzioni.');
    return $B;
}
function docaz_mod_hr(int $az): array
{
    $CC = []; foreach (docaz_righe("SELECT id, nome, variante FROM str_ccnl WHERE azienda_id = $az") as $c) $CC[(int)$c['id']] = $c['nome'] . (trim((string)$c['variante']) !== '' ? ' (' . trim((string)$c['variante']) . ')' : '');
    $G = ['proposta' => 'Proposta di assunzione', 'assunzione' => 'Lettera di assunzione', 'modulo' => 'Modulo'];
    $M = docaz_righe("SELECT genere, nome, ccnl, sempre, contenuto FROM str_hr_modelli WHERE azienda_id = $az AND attivo = 1 ORDER BY FIELD(genere, 'proposta', 'assunzione', 'modulo'), ordine, nome");
    $B = [da_p('I modelli si gestiscono in Personale → Modelli di lettere e moduli e sono collegati ai contratti collettivi. Proposte e lettere hanno titolo, intestazione, articoli numerati con i segnaposto dei dati del contratto, chiusura, accettazione ex art. 1341 c.c. e ricevuta; i moduli sono di testo o PDF e possono essere proposti sempre nell\'assunzione.')];
    $B[] = $M ? da_tab(['Tipo', 'Modello', 'Contratti collettivi', 'Formato', 'Nell\'assunzione'], array_map(function ($m) use ($G, $CC) {
        $ids = array_filter(array_map('intval', explode(',', (string)$m['ccnl']))); $c = json_decode((string)$m['contenuto'], true);
        return [$G[$m['genere']] ?? $m['genere'], $m['nome'], $ids ? implode(', ', array_map(fn($i) => $CC[$i] ?? "n. $i", $ids)) : 'tutti', is_array($c) && isset($c['file']) ? 'PDF' : 'testo', (int)$m['sempre'] ? 'sempre' : ($m['genere'] === 'modulo' ? 'su scelta' : '—')]; }, $M)) : da_p('Nessun modello attivo.');
    $B[] = da_p('Documenti prodotti: proposta e lettera in pagina stampabile (BOZZA finché non autorizzate) e in Word con l\'intestazione; pacchetto ZIP con Word e moduli PDF.');
    return $B;
}
function docaz_mod_magazzino(int $az): array
{
    $C = ['attivo' => 'ciclo attivo (clienti)', 'passivo' => 'ciclo passivo (fornitori)', 'magazzino' => 'magazzino', 'interno' => 'richieste interne'];
    $T = docaz_righe("SELECT codice, nome, ciclo, intestatario, evadibile_da, causali FROM md_tipi WHERE azienda_id = $az AND attivo = 1 AND genere = 'motore' ORDER BY ordine");
    $K = []; foreach (docaz_righe("SELECT id, codice, nome FROM md_causali WHERE azienda_id = $az") as $k) $K[(int)$k['id']] = $k['nome'];
    return [da_p('Tipi di documento configurati (Tabelle → Tipi di documento e causali di magazzino):'), $T ? da_tab(['Codice', 'Documento', 'Ciclo', 'Intestatario', 'Evade i documenti'], array_map(fn($t) => [$t['codice'], $t['nome'], $C[$t['ciclo']] ?? $t['ciclo'], (string)$t['intestatario'] ?: '—', $t['evadibile_da'] ? str_replace(',', ', ', $t['evadibile_da']) : '—'], $T)) : da_p('Nessun tipo configurato.'),
        $K ? da_p('Causali di magazzino: ' . implode('; ', $K) . '.') : da_p('')];
}
function docaz_mod_segnalazioni(int $az): array
{
    $T = docaz_righe("SELECT nome FROM tipi_segnalazione WHERE attivo = 1 ORDER BY ordine, nome");
    return [da_p('Tipi di segnalazione: ' . ($T ? implode(', ', array_column($T, 'nome')) : 'nessuno') . '.'), da_p('Canali: ' . implode(', ', CANALI_SEGNALAZIONE) . '.')];
}

/* ---------- indicatori ---------- */
function docaz_tg(int $az, string $genere): string { return "md_teste t JOIN md_tipi y ON y.id = t.tipo_id AND y.genere = '$genere' WHERE t.azienda_id = $az"; }
function docaz_stati_conta(int $az, string $genere, array $STATI, string $extra = ''): array
{
    $R = []; foreach (docaz_righe("SELECT t.stato, COUNT(*) n FROM " . docaz_tg($az, $genere) . " $extra GROUP BY t.stato") as $r) $R[] = ($STATI[$r['stato']] ?? $r['stato']) . ' ' . $r['n'];
    return $R;
}
const DOCAZ_12M = "AND t.data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
function docaz_ind_preventivi(int $az): array
{
    $tg = docaz_tg($az, 'preventivo'); $acc = docaz_n("SELECT SUM(t.stato = 'accettato') / NULLIF(SUM(t.stato IN ('accettato','non_accettato')), 0) * 100 FROM $tg " . DOCAZ_12M);
    return [['Preventivi negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT t.numero, t.anno) FROM $tg " . DOCAZ_12M))], ['Per stato (ultimi 12 mesi)', implode(', ', docaz_stati_conta($az, 'preventivo', STATI_PREVENTIVO, DOCAZ_12M)) ?: '—'],
        ['Tasso di accettazione (accettati su decisi)', docaz_fmt($acc, 1, ' %')], ['Valore annuo dei preventivi accettati (ultimi 12 mesi)', docaz_fmt(docaz_n("SELECT SUM(p.valore_annuo) FROM preventivi p JOIN md_teste t ON t.id = p.testa_id WHERE t.azienda_id = $az AND t.stato = 'accettato' " . DOCAZ_12M), 2, ' €')]];
}
function docaz_ind_contratti(int $az): array
{
    $tg = docaz_tg($az, 'contratto');
    return [['Contratti in vigore (firmati)', docaz_fmt(docaz_n("SELECT COUNT(*) FROM $tg AND t.stato = 'firmato'"))],
        ['Contratti in vigore che scadono entro 90 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM contratti c JOIN md_teste t ON t.id = c.testa_id WHERE t.azienda_id = $az AND t.stato = 'firmato' AND c.scadenza BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)"))],
        ['Contratti inviati in attesa di firma', docaz_fmt(docaz_n("SELECT COUNT(*) FROM $tg AND t.stato = 'inviato'"))],
        ['Accordi quadro, attuativi e ODL attivi', docaz_fmt(docaz_n("SELECT (SELECT COUNT(*) FROM str_accordi_quadro WHERE azienda_id = $az AND stato = 'attivo') + (SELECT COUNT(*) FROM str_attuativi WHERE azienda_id = $az AND stato = 'attivo') + (SELECT COUNT(*) FROM str_odl WHERE azienda_id = $az AND stato = 'attivo')"))]];
}
function docaz_ind_facility(int $az): array
{
    return [['Rapportini per stato', implode(', ', docaz_stati_conta($az, 'rapportino', DOCAZ_STATI_RAPPORTINO)) ?: '—'], ['Richieste extra per stato (ultimi 12 mesi)', implode(', ', docaz_stati_conta($az, 'richiesta', ['aperta' => 'Aperte', 'chiusa' => 'Chiuse', 'da_controllare' => 'Da controllare'], DOCAZ_12M)) ?: '—'],
        ['Cantieri Facility attivi', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT id) FROM v_cantieri_facility WHERE azienda_id = $az"))]];
}
function docaz_ind_strade(int $az): array
{
    $tg = docaz_tg($az, 'programmazione');
    return [['Squadre programmate negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_prog_squadre s JOIN md_teste t ON t.id = s.testa_id WHERE t.azienda_id = $az AND s.inizio_data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND s.inizio_data <= CURDATE()"))],
        ['di cui prese in carico dal preposto', docaz_fmt(docaz_n("SELECT 100 * SUM(s.presa_il IS NOT NULL) / NULLIF(COUNT(*), 0) FROM str_prog_squadre s JOIN md_teste t ON t.id = s.testa_id WHERE t.azienda_id = $az AND s.inizio_data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND s.inizio_data <= CURDATE() AND s.validata_il IS NOT NULL"), 1, ' % delle validate')],
        ['Prestazioni registrate negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'prestazione') . " AND t.data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"))],
        ['Timbrature negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_timbrature WHERE azienda_id = $az AND annullata = 0 AND quando >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)"))]];
}
function docaz_ind_rda(int $az): array
{
    $t = "rda r JOIN md_teste t ON t.id = r.testa_id WHERE t.azienda_id = $az";
    $R = []; foreach (docaz_righe("SELECT t.stato, COUNT(*) n FROM $t " . DOCAZ_12M . " GROUP BY t.stato") as $x) $R[] = (STATI_RDA[$x['stato']] ?? $x['stato']) . ' ' . $x['n'];
    return [['RdA per stato (ultimi 12 mesi)', $R ? implode(', ', $R) : '—'],
        ['Tempo medio dall\'invio all\'autorizzazione', docaz_fmt(docaz_n("SELECT AVG(TIMESTAMPDIFF(HOUR, i.ts, a.ts)) / 24 FROM (SELECT rda_id, MIN(ts) ts FROM rda_eventi WHERE azione = 'invia' GROUP BY rda_id) i JOIN (SELECT rda_id, MIN(ts) ts FROM rda_eventi WHERE a_stato = 'autorizzata' GROUP BY rda_id) a ON a.rda_id = i.rda_id JOIN rda r ON r.id = i.rda_id JOIN md_teste t ON t.id = r.testa_id WHERE t.azienda_id = $az AND a.ts >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 MONTH)"), 1, ' giorni')],
        ['Listini fornitori in vigore', docaz_fmt(docaz_n("SELECT COUNT(*) FROM md_teste h JOIN md_tipi t ON t.id = h.tipo_id WHERE h.azienda_id = $az AND t.codice = 'LIF' AND h.stato = 'autorizzato' AND h.data <= CURDATE() AND (h.data_fine IS NULL OR h.data_fine >= CURDATE())"))]];
}
function docaz_ind_magazzino(int $az): array
{
    return [['Documenti di magazzino negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'motore') . " AND y.ciclo = 'magazzino' " . DOCAZ_12M))],
        ['Richieste al magazzino da evadere', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'motore') . " AND y.codice = 'RM' AND t.stato IN ('confermato','parziale')"))],
        ['Rettifiche inventariali negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'motore') . " AND y.codice = 'RI' " . DOCAZ_12M))]];
}
function docaz_ind_mezzi(int $az): array
{
    return [['Anomalie aperte o in lavorazione', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_anomalie WHERE azienda_id = $az AND stato <> 'risolta'"))], ['di cui con mezzo fermo', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_anomalie WHERE azienda_id = $az AND stato <> 'risolta' AND fermo = 1"))],
        ['Tempo medio di risoluzione (ultimi 12 mesi)', docaz_fmt(docaz_n("SELECT AVG(TIMESTAMPDIFF(HOUR, creato, gestito_il)) / 24 FROM str_anomalie WHERE azienda_id = $az AND stato = 'risolta' AND gestito_il IS NOT NULL AND creato >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 MONTH)"), 1, ' giorni')],
        ['Mezzi in forza con revisione o assicurazione scaduta', docaz_fmt(docaz_n("SELECT COUNT(*) FROM mezzi WHERE azienda_id = $az AND stato = 'in_forza' AND ((scad_revisione < CURDATE() AND revisione_sospesa = 0) OR scad_assicurazione < CURDATE())"))]];
}
function docaz_ind_hr(int $az): array
{
    return [['Richieste al personale negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_hr_richieste WHERE azienda_id = $az AND richiesto_il >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"))],
        ['Richieste aperte', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_hr_richieste WHERE azienda_id = $az AND stato NOT IN ('chiusa','annullata')"))],
        ['Lettere di assunzione firmate negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_hr_lettere WHERE azienda_id = $az AND genere = 'assunzione' AND stato = 'firmata' AND esito_il >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"))],
        ['Proposte e lettere in attesa di autorizzazione', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_hr_lettere WHERE azienda_id = $az AND stato = 'da_autorizzare'"))]];
}
function docaz_ind_personale(int $az): array
{
    return [['Dipendenti in forza', docaz_fmt(docaz_n("SELECT COUNT(*) FROM dipendenti WHERE azienda_id = $az AND stato = 'in_forza'"))], ['Richieste di ferie per stato (ultimi 12 mesi)', implode(', ', docaz_stati_conta($az, 'ferie', FERIE_STATI, DOCAZ_12M)) ?: '—'],
        ['Richieste di ferie in attesa di autorizzazione', docaz_fmt(docaz_n("SELECT COUNT(*) FROM " . docaz_tg($az, 'ferie') . " AND t.stato = 'richiesta'"))]];
}
function docaz_doc_scaduti(int $az, string $cond): ?float
{
    return docaz_n("SELECT COUNT(*) FROM documenti d JOIN documenti_personale p ON p.documento_id = d.id JOIN dipendenti x ON x.id = p.dipendente_id
        WHERE d.azienda_id = $az AND x.stato = 'in_forza' AND d.scadenza IS NOT NULL AND $cond AND NOT EXISTS (SELECT 1 FROM documenti_personale p2 JOIN documenti d2 ON d2.id = p2.documento_id WHERE p2.dipendente_id = p.dipendente_id AND p2.tipo_id = p.tipo_id AND d2.id <> d.id AND (d2.scadenza IS NULL OR d2.scadenza > d.scadenza))");
}
function docaz_ind_formazione(int $az): array
{
    return [['Documenti del personale in forza scaduti (non rinnovati)', docaz_fmt(docaz_doc_scaduti($az, 'd.scadenza < CURDATE()'))], ['Documenti in scadenza entro 60 giorni', docaz_fmt(docaz_doc_scaduti($az, 'd.scadenza BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)'))],
        ['Corsi e visite svolti negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_eventi WHERE azienda_id = $az AND svolto_il IS NOT NULL AND data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"))],
        ['Partecipazioni registrate negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_evento_part p JOIN str_eventi e ON e.id = p.evento_id WHERE e.azienda_id = $az AND e.data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"))]];
}
function docaz_ind_sicurezza(int $az): array
{
    $N = nomine_elenco($az); $c = array_count_values(array_column($N, 'stato'));
    return [['Nomine attive', (string)(($c['attiva'] ?? 0) + ($c['in_scadenza'] ?? 0))], ['Nomine in scadenza entro 60 giorni', (string)($c['in_scadenza'] ?? 0)], ['Nomine scadute non rinnovate', (string)($c['scaduta'] ?? 0)],
        ['Schede «3 minuti» e checklist negli ultimi 30 giorni', docaz_fmt(docaz_n("SELECT COUNT(*) FROM str_sic_schede WHERE azienda_id = $az AND data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)"))]];
}
function docaz_ind_documenti(int $az): array
{
    return [['Documenti archiviati', docaz_fmt(docaz_n("SELECT COUNT(*) FROM documenti WHERE azienda_id = $az"))], ['Documenti non del personale con scadenza superata', docaz_fmt(docaz_n("SELECT COUNT(*) FROM documenti WHERE azienda_id = $az AND genere NOT IN ('personale') AND scadenza < CURDATE()"))],
        ['Conferme di lettura dei documenti importanti', docaz_fmt(docaz_n("SELECT COUNT(*) FROM app_letture l JOIN dipendenti d ON d.id = l.dipendente_id WHERE d.azienda_id = $az"))]];
}
function docaz_ind_segnalazioni(int $az): array
{
    $tg = "segnalazioni s JOIN md_teste t ON t.id = s.testa_id WHERE t.azienda_id = $az";
    $T = [];
    foreach (docaz_righe("SELECT COALESCE(k.nome, 'senza tipo') n, COUNT(*) c FROM segnalazioni s JOIN md_teste t ON t.id = s.testa_id LEFT JOIN tipi_segnalazione k ON k.id = s.tipo_id WHERE t.azienda_id = $az " . DOCAZ_12M . " GROUP BY 1") as $x) $T[] = $x['n'] . ' ' . $x['c'];
    return [['Segnalazioni negli ultimi 12 mesi per tipo', $T ? implode(', ', $T) : '—'], ['Segnalazioni non risolte', docaz_fmt(docaz_n("SELECT COUNT(*) FROM $tg AND t.stato IN ('aperta','presa_in_carico','in_lavorazione')"))],
        ['Non risolte oltre la scadenza', docaz_fmt(docaz_n("SELECT COUNT(*) FROM $tg AND t.stato IN ('aperta','presa_in_carico','in_lavorazione') AND s.scadenza < CURDATE()"))],
        ['Tempo medio di risoluzione (ultimi 12 mesi)', docaz_fmt(docaz_n("SELECT AVG(DATEDIFF(s.risolta_il, t.data)) FROM $tg AND s.risolta_il IS NOT NULL " . DOCAZ_12M), 1, ' giorni')],
        ['Risolte con causa e azione correttiva registrate', docaz_fmt(docaz_n("SELECT 100 * SUM(TRIM(COALESCE(s.causa,'')) <> '' AND TRIM(COALESCE(s.azione,'')) <> '') / NULLIF(COUNT(*), 0) FROM $tg AND t.stato IN ('risolta','chiusa')"), 1, ' %')]];
}
function docaz_ind_posta(int $az): array
{
    return [['Mail da smistare (tutte le aziende)', docaz_fmt(docaz_n("SELECT COUNT(*) FROM posta_arrivo WHERE stato = 'da_smistare'"))], ['Mail smistate su questa azienda negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) FROM posta_arrivo WHERE azienda_id = $az AND smistata_il >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 MONTH)"))]];
}
function docaz_ind_sistema(int $az): array
{
    $J = docaz_rilasci(); $dir = cartella_allegati() . '/backup_db'; $L = glob("$dir/db_*.sql.gz*") ?: []; rsort($L);
    $ult = array_values(array_filter($J['rilasci'] ?? [], fn($r) => preg_match('#/\d{4}$#', $r['data'])));
    $n30 = count(array_filter($ult, fn($r) => DateTime::createFromFormat('d/m/Y', $r['data']) >= new DateTime('-30 days')));
    return [['Versione del programma', VERSIONE_WEB . ' (schema ' . SCHEMA_VERSIONE . ')'], ['Versioni pubblicate negli ultimi 30 giorni', (string)$n30], ['Copie del database conservate', (string)count($L)], ['Ultima copia del database', $L ? date('d/m/Y H:i', filemtime($L[0])) . ' UTC' : 'nessuna']];
}
function docaz_ind_accessi(int $az): array
{
    return [['Utenti attivi con accesso all\'azienda', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT u.id) FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id JOIN divisioni d ON d.id = a.divisione_id WHERE u.attivo = 1 AND d.azienda_id = $az"))],
        ['Utenti attivi senza accesso negli ultimi 90 giorni', docaz_fmt(docaz_n("SELECT COUNT(DISTINCT u.id) FROM utenti u JOIN utenti_accessi a ON a.utente_id = u.id JOIN divisioni d ON d.id = a.divisione_id WHERE u.attivo = 1 AND d.azienda_id = $az AND (u.ultimo_accesso IS NULL OR u.ultimo_accesso < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 90 DAY))"))],
        ['Telefoni dell\'app collegati', docaz_fmt(docaz_n("SELECT COUNT(*) FROM app_dispositivi WHERE azienda_id = $az AND revocato IS NULL"))], ['Tentativi di accesso falliti nelle ultime 24 ore (tutte le aziende)', docaz_fmt(docaz_n("SELECT COUNT(*) FROM login_tentativi"))]];
}
function docaz_ind_disciplina(int $az): array
{
    if (!tabella_esiste('cd_pratiche')) return [];
    $w = "FROM cd_pratiche p JOIN cd_richieste r ON r.id = p.richiesta_id WHERE r.azienda_id = $az AND r.data_evento >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
    return [['Contestazioni negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) $w AND p.fase NOT IN ('richiesta', 'ritirata')"))], ['Con provvedimento', docaz_fmt(docaz_n("SELECT COUNT(*) $w AND p.sanzione <> ''"))],
        ['Multe e sospensioni ancora da verificare in busta paga', docaz_fmt(docaz_n("SELECT COUNT(*) FROM cd_pratiche p JOIN cd_richieste r ON r.id = p.richiesta_id WHERE r.azienda_id = $az AND p.fase = 'paghe'"))]];
}
function docaz_ind_privacy(int $az): array
{
    $n = 0; foreach (docaz_divisioni($az) as $d) { $P = permessi_div((int)$d['id']); $n += count(array_filter($P, fn($x) => ($x['str_dip_sensibili'] ?? 'N') === 'M')); }
    return [['Trattamenti nel registro', (string)count(DOCAZ_TRATTAMENTI)], ['Ruoli con accesso ai dati sensibili del personale', (string)$n]];
}

/** PR-19: punti di utilizzo dell'intelligenza artificiale, dal programma. */
function docaz_mod_ia(int $az): array
{
    $C = ia_cfg();
    return [da_p('Punti in cui il programma usa l\'intelligenza artificiale (sempre e solo su pulsante dell\'utente), con lo stato attuale.'),
        da_tab(['Punto', 'Dove', 'Cosa fa', 'Dati inviati', 'Modello', 'Attivo'], array_map(fn($k, $p) => [$p['nome'], $p['dove'], $p['cosa'], $p['dati'], ia_modello_nome($C['modelli'][$k]), $C['chiave'] && !empty($C['punti'][$k]) ? 'sì' : 'no'], array_keys(IA_PUNTI), IA_PUNTI))];
}
function docaz_ind_ia(int $az): array
{
    if (!tabella_esiste('ia_chiamate')) return [];
    $w = "FROM ia_chiamate WHERE (azienda_id = $az OR azienda_id IS NULL) AND creato >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 12 MONTH)";
    return [['Chiamate negli ultimi 12 mesi', docaz_fmt(docaz_n("SELECT COUNT(*) $w"))], ['Chiamate con errore', docaz_fmt(docaz_n("SELECT COUNT(*) $w AND esito = 'errore'"))],
        ['Proposte seguite da una scelta dell\'utente', docaz_fmt(docaz_n("SELECT COUNT(*) $w AND scelta <> ''"))], ['Costo stimato (USD)', docaz_fmt(docaz_n("SELECT SUM(costo) $w"), 2)]];
}

