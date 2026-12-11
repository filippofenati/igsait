<?php
/* ================= Collaudo e segnalazioni sul programma (v313) =================
 * - 🐞 Segnala: da ogni pagina del gestionale e dall'app. Si raccolgono da soli pagina, utente («amministratore>utente» durante un «come»),
 *   ambiente (prova o produzione), versione, azienda e divisione, ultimi errori e, se si vuole, l'immagine della schermata.
 * - Piano di collaudo: voci per modulo (cosa fare, cosa deve succedere), assegnate agli utenti; ognuno le segna ✅ / ❌ / 📝.
 *   Un ❌ apre una segnalazione collegata alla voce.
 * - Prova e produzione: ogni ambiente salva nel suo database. La pagina della produzione mostra anche le segnalazioni e gli esiti della prova
 *   (letti dal database della prova) e prima di ogni copia della produzione nella prova li importa, così non si perdono.
 *   Le voci del piano e le assegnazioni si gestiscono in produzione (la copia le porta nella prova).
 */
defined('PREVISTO') or exit;

function col_guide(): array { static $g = null; return $g ??= (json_decode((string)@file_get_contents(__DIR__ . '/modelli/collaudo_guide.json'), true) ?: []); }
const COL_TIPI = ['errore' => 'Non funziona', 'miglioria' => 'Miglioria', 'domanda' => 'Domanda'];
const COL_STATI = ['aperta' => 'Aperta', 'in_lavorazione' => 'In lavorazione', 'risolta' => 'Risolta', 'non_errore' => 'Non è un errore', 'doppia' => 'Già segnalata'];

function col_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS col_voci (id INT AUTO_INCREMENT PRIMARY KEY, modulo VARCHAR(60) NOT NULL, funzione VARCHAR(120) NOT NULL DEFAULT '', titolo VARCHAR(200) NOT NULL,
        passi TEXT NOT NULL, atteso TEXT NOT NULL, ruoli VARCHAR(200) NOT NULL DEFAULT '', link VARCHAR(80) NOT NULL DEFAULT '', ordine INT NOT NULL DEFAULT 0, attiva TINYINT(1) NOT NULL DEFAULT 1,
        origine VARCHAR(10) NOT NULL DEFAULT 'manuale', creato DATETIME NOT NULL, creato_da VARCHAR(60) NOT NULL DEFAULT '', KEY k_colv (modulo, ordine)) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS col_assegnazioni (voce_id INT NOT NULL, utente_id INT NOT NULL, assegnato_da VARCHAR(60) NOT NULL DEFAULT '', creato DATETIME NOT NULL,
        PRIMARY KEY (voce_id, utente_id), KEY k_cola_u (utente_id),
        CONSTRAINT fk_cola_v FOREIGN KEY (voce_id) REFERENCES col_voci(id) ON DELETE CASCADE, CONSTRAINT fk_cola_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE CASCADE) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS col_segnalazioni (id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL, ambiente VARCHAR(10) NOT NULL DEFAULT 'produzione', origine VARCHAR(10) NOT NULL DEFAULT 'gestionale',
        tipo VARCHAR(12) NOT NULL DEFAULT 'errore', testo VARCHAR(4000) NOT NULL, pagina VARCHAR(200) NOT NULL DEFAULT '', titolo_pagina VARCHAR(200) NOT NULL DEFAULT '', utente VARCHAR(60) NOT NULL DEFAULT '',
        utente_id INT NULL, versione VARCHAR(20) NOT NULL DEFAULT '', contesto MEDIUMTEXT NULL, foto VARCHAR(120) NOT NULL DEFAULT '', voce_id INT NULL, stato VARCHAR(14) NOT NULL DEFAULT 'aperta',
        risposta VARCHAR(2000) NOT NULL DEFAULT '', risolta_in VARCHAR(20) NOT NULL DEFAULT '', creato DATETIME NOT NULL, aggiornato DATETIME NULL, aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
        UNIQUE KEY uk_cols (uuid), KEY k_cols (stato, creato), CONSTRAINT fk_cols_v FOREIGN KEY (voce_id) REFERENCES col_voci(id) ON DELETE SET NULL,
        CONSTRAINT fk_cols_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL,
        CONSTRAINT ck_cols_t CHECK (tipo IN ('errore', 'miglioria', 'domanda')), CONSTRAINT ck_cols_s CHECK (stato IN ('aperta', 'in_lavorazione', 'risolta', 'non_errore', 'doppia'))) $T");
    $pdo->exec("CREATE TABLE IF NOT EXISTS col_esiti (id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL, voce_id INT NOT NULL, utente_id INT NULL, utente VARCHAR(60) NOT NULL DEFAULT '',
        ambiente VARCHAR(10) NOT NULL DEFAULT 'produzione', esito VARCHAR(4) NOT NULL, nota VARCHAR(1000) NOT NULL DEFAULT '', segnalazione_uuid CHAR(36) NULL, creato DATETIME NOT NULL,
        UNIQUE KEY uk_cole (uuid), KEY k_cole (voce_id, utente_id, creato), CONSTRAINT fk_cole_v FOREIGN KEY (voce_id) REFERENCES col_voci(id) ON DELETE CASCADE,
        CONSTRAINT fk_cole_u FOREIGN KEY (utente_id) REFERENCES utenti(id) ON DELETE SET NULL, CONSTRAINT ck_cole_e CHECK (esito IN ('ok', 'ko', 'nota'))) $T");
    if ((int)$pdo->query('SELECT COUNT(*) FROM col_voci')->fetchColumn()) return;   // v193: le voci base esistenti si aggiornano in col_193
    $ins = $pdo->prepare("INSERT INTO col_voci (modulo, funzione, titolo, passi, atteso, ruoli, link, ordine, origine, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'base', UTC_TIMESTAMP(), 'aggiornamento')");
    foreach (COL_VOCI_BASE as $i => $v) $ins->execute([$v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $i + 1]);
}

/* Voci iniziali: solo funzioni che esistono e come funzionano oggi (dai rilasci documentati); le altre si aggiungono dalla pagina. */
const COL_VOCI_BASE = [
    ['1. Accesso e ambiente', 'Accesso', 'Entrare nel programma con il codice via email', "Apri https://prova.igsait.com, scrivi utente e password, poi il codice di 6 cifre arrivato via email.", "Entri nel programma; in alto c'è la fascia gialla «Ambiente di prova».", 'tutti', '', ],
    ['1. Accesso e ambiente', 'Azienda e divisione', 'Scegliere azienda e divisione', "Dopo l'accesso scegli l'azienda e la divisione in cui lavori (se ne hai più di una).", "Il menu mostra solo le funzioni del tuo ruolo in quella divisione.", 'tutti', ''],
    ['1. Accesso e ambiente', 'Segnalazioni', 'Inviare una segnalazione con 🐞', "Su una pagina qualsiasi premi 🐞 in basso a sinistra, scegli il tipo, descrivi cosa hai fatto e cosa non va, lascia la spunta sull'immagine e invia.", "Compare «Segnalazione inviata». Nella risposta dell'amministratore vedrai lo stato.", 'tutti', ''],
    ['1. Accesso e ambiente', 'Vedi come / Agisci come', 'Lavorare come un altro utente (solo amministratore)', "Menu utente › «Agisci come…» (in prova) o «Vedi come…» (in produzione), scegli una persona; poi «Torna a…».", "Il menu e i permessi diventano quelli della persona scelta; in produzione non si può salvare nulla; il registro scrive «amministratore>utente».", 'admin', ''],
    ['1. Accesso e ambiente', 'Posta di prova', 'Controllare che email e PEC non partano dalla prova', "In prova fai un'operazione che manda una email o una PEC, poi apri Amministrazione › 📬 Posta di prova.", "Il messaggio è nella posta di prova e non è arrivato al destinatario vero.", 'admin', '#postaprova'],
    ['2. Amministrazione', 'Da fare', 'Usare il «Da fare» generale', "Amministrazione › 📝 Da fare: aggiungi una voce, segnala fatta con una nota, riaprila, eliminala.", "Ogni passaggio resta con nome e data; le voci fatte si vedono con il filtro «fatte».", 'admin', '#dafare'],
    ['2. Amministrazione', 'Utenti', 'Assegnare un ruolo a un utente', "Amministrazione › Utenti e accessi: apri un utente, dagli un ruolo in una divisione, salva; poi controlla con «Agisci come».", "L'utente vede le funzioni del nuovo ruolo.", 'admin', '#utenti'],
    ['2. Amministrazione', 'Permessi', 'Cambiare i permessi di un ruolo', "Amministrazione › Ruoli e permessi: cambia un permesso (N, L, M) di una funzione per un ruolo, salva e verifica con «Agisci come».", "Con L la funzione si vede ma non si modifica; con N sparisce dal menu.", 'admin', '#permessi'],
    ['3. Anagrafiche', 'Fornitori', 'Creare e modificare un fornitore', "Anagrafiche › Fornitori: «+ Nuovo fornitore» con ragione sociale, partita IVA e indirizzo, salva; riaprilo e cambia un dato.", "Il fornitore si trova con la ricerca; le modifiche restano nello storico.", 'acquisti, amministrazione', '#fornitori'],
    ['3. Anagrafiche', 'Articoli', 'Creare un articolo e collegare il codice del fornitore', "Anagrafiche › Articoli: «+ Nuovo articolo» (categoria, unità di misura), aggiungi un fornitore con il suo codice articolo, salva.", "L'articolo compare nella ricerca anche con il codice del fornitore.", 'acquisti, magazzino', '#articoli'],
    ['4. Magazzino', 'Ricevimento merce', 'Registrare un DDT ricevuto in magazzino', "Operativo › Ricevimento merce (DDT): «📦 DDT ricevuto», fornitore, ordine se c'è, righe con quantità, controllo integrità; registra.", "La merce entra nel magazzino scelto; il DDT risulta registrato con l'esito dei controlli.", 'magazzino', '#strricevimento'],
    ['4. Magazzino', 'Ricevimento merce', 'Ricevere merce con riserva o difforme', "In un ricevimento segna una riga con quantità diversa o merce danneggiata, con nota, e registra.", "La riga resta con riserva e si può aprire una non conformità del fornitore.", 'magazzino', '#strricevimento'],
    ['4. Magazzino', 'Leggi il DDT con l\'IA', 'Proporre le righe del DDT con il pulsante 🤖', "In un ricevimento carica la foto o il PDF di un DDT vero e premi «🤖 Leggi il DDT».", "Compaiono le righe proposte da controllare; nulla si salva finché non registri tu.", 'magazzino', '#strricevimento'],
    ['4. Magazzino', 'Non conformità', 'Aprire e chiudere una non conformità del fornitore', "Acquisti › Non conformità e valutazione fornitori: apri una NC (dal ricevimento o con «+ Non conformità»), prepara la PEC (anche con la bozza dell'IA), inviala, poi chiudi la NC con l'esito.", "La NC segue gli stati fino alla chiusura; in prova la PEC finisce nella posta di prova.", 'magazzino, acquisti', '#strnc'],
    ['4. Magazzino', 'Valutazione fornitori', 'Vedere la valutazione dei fornitori', "Acquisti › Non conformità e valutazione fornitori › scheda «Valutazione fornitori»: controlla punteggio e classe di un fornitore con consegne e NC.", "Il punteggio tiene conto di NC, ritardi e tracciabilità; sotto le consegne minime il fornitore è «non valutabile».", 'acquisti', '#strnc'],
    ['4. Magazzino', 'Registro di magazzino', 'Controllare il registro e il costo medio ponderato', "Operativo › Registro di magazzino: scegli anno e articolo, guarda carichi, scarichi, giacenza e costo medio.", "Il costo medio si aggiorna a ogni carico; i movimenti interni non entrano nel registro.", 'magazzino, amministrazione', '#strregistro'],
    ['4. Magazzino', 'Inventario', 'Fare un inventario di un magazzino o di un furgone', "Operativo › Inventario: «+ Inventario», conta gli articoli (anche dall'app), chiudi.", "Le differenze diventano rettifiche di magazzino; il registro si aggiorna.", 'magazzino', '#strinventario'],
    ['4. Magazzino', 'Riconoscere gli articoli', 'Segnalare un articolo dall\'app e validarlo', "App › «📷 Segnala un articolo»: foto del pezzo e dell'etichetta, due parole, codice letto se c'è, articolo se lo sai. Poi Magazzino › Riconoscere gli articoli: abbina o conferma.", "Dopo la conferma la foto compare accanto all'articolo nelle ricerche e il testo lo fa trovare.", 'magazzino', '#strindizi'],
    ['4. Magazzino', 'Riconoscere gli articoli', 'Contare in inventario un pezzo che non si sa cos\'è', "App › Inventario › «❓ Non so cos'è: fotografalo e contalo»: foto, descrizione, quantità. Poi Magazzino › Riconoscere gli articoli: abbina l'articolo.", "Finché il pezzo non è abbinato l'inventario non si conferma; dopo, il conteggio è sull'articolo.", 'magazzino', '#strindizi'],
    ['4. Magazzino', 'Riconoscere gli articoli', 'Confrontare le foto quando la ricerca non è sicura', "Richiesta d'acquisto › riga › «🤖 Aiutami a trovarlo» con la foto: se nessuna proposta è sicura compare «🤖 Confronta le foto».", "L'IA confronta la foto con le foto di riferimento dei candidati e propone quello uguale; scegli tu.", 'acquisti', '#rda'],
    ['4. Magazzino', 'Riconoscere gli articoli', 'Inquadrare un articolo con l\'app', "App › Inventario (o richiesta d'acquisto) › «📷 Inquadra»: inquadra il codice; se non c'è, premi «🤖 Riconosci» e tocca l'articolo proposto.", "Con un codice conosciuto l'articolo si scrive da solo; se l'IA non lo trova, la foto resta e si descrive il pezzo.", 'magazzino', '#strindizi'],
    ['4. Magazzino', 'Riconoscere gli articoli', 'Impostare chi crea, abbina e valida e i parametri', "Amministrazione › Permessi: «Articoli: creare», «abbinare», «validare». Magazzino › Riconoscere gli articoli › ⚙ Parametri.", "Solo chi ha «creare» vede «+ Nuovo articolo»; i parametri cambiano il comportamento descritto accanto.", 'amministrazione', '#strindizi'],
    ['4. Magazzino', 'Etichette QR', 'Stampare le etichette QR', "Operativo › Inventario › «🏷 Etichette QR»: scegli articoli o furgoni e stampa su A4.", "Le etichette lette con l'app riconoscono l'articolo o il furgone.", 'magazzino', '#strinventario'],
    ['4. Magazzino', 'Barriere', 'Gestire i codici punzonati delle barriere', "Operativo › Codici punzonati e tracciabilità: cerca un codice, guarda i suoi movimenti e il cantiere in cui si trova.", "Ogni codice ha la sua storia di carichi, scarichi e montaggi.", 'magazzino', '#strlotti'],
    ['4. Magazzino', 'Mancanze', 'Chiedere l\'acquisto delle mancanze di una lista di prelievo', "In una lista di prelievo con articoli mancanti premi «🛒 Chiedi l'acquisto delle mancanze».", "Nasce la RdA con le quantità mancanti e i capi cantiere dell'area ricevono l'avviso.", 'magazzino', ''],
    ['5. App', 'Accesso', 'Entrare nell\'app e scegliere il PIN', "Sul telefono apri l'app (o https://prova.igsait.com/app/), entra con utente e password, scegli il PIN.", "Vedi la pagina iniziale con le funzioni del tuo ruolo.", 'operai, capisquadra', ''],
    ['5. App', 'Magazzino', 'Caricare il furgone da una lista di prelievo', "App › 🏭 Magazzino: apri la lista, scegli o leggi il QR del furgone, indica le quantità prelevate (anche con «Tutto»), «Carica il furgone».", "Il carico del furgone viene creato e la lista si chiude, anche in parte.", 'magazzino, capisquadra', ''],
    ['5. App', 'Magazzino', 'Scaricare il furgone con una lista di rientro', "App › 🏭 Magazzino: apri la lista di rientro, indica cosa rientra, «Scarica il furgone».", "Nasce il reso al magazzino e la lista si chiude.", 'magazzino, capisquadra', ''],
    ['5. App', 'Lettura codici', 'Leggere un QR o un codice a barre', "In magazzino, inventario o richieste d'acquisto premi «📷 Leggi il codice» e inquadra un'etichetta o un codice a barre.", "L'articolo viene riconosciuto; un codice sconosciuto si associa una volta e poi resta.", 'magazzino', ''],
    ['5. App', 'DDT ricevuto', 'Registrare un DDT dal telefono', "App › 📦 DDT ricevuto: magazzino o cantiere, foto delle pagine del DDT, quantità e integrità, invia.", "Il DDT arriva al magazziniere; funziona anche senza rete e parte quando torna.", 'tutti con l\'app', ''],
    ['5. App', 'Inventario', 'Contare un inventario dall\'app', "App › 📋 Inventario: scegli l'inventario aperto, cerca o leggi l'articolo, scrivi la quantità contata.", "Il conteggio arriva nell'inventario del gestionale con origine «app».", 'magazzino', ''],
    ['5. App', 'Aggiornamenti', 'Aggiornare l\'app', "App › Telefono e aiuto › «Cerca aggiornamenti».", "Dice se l'app è aggiornata, se c'è un aggiornamento pronto («Aggiorna ora») o un APK da installare.", 'tutti con l\'app', ''],
    ['5. App', 'Segnalazioni', 'Segnalare un problema dall\'app', "Nell'app premi 🐞 in alto, descrivi il problema e invia.", "Compare «Segnalazione inviata»; con la segnalazione parte l'immagine della schermata.", 'tutti con l\'app', ''],
    // v317: programmazione, personale, contratti e cantieri, mezzi, Facility, acquisti (con le prove guidate)
    ['6. Programmazione', 'Programmazione squadre', 'Preparare e validare la programmazione del giorno', 'Operativo › Programmazione squadre: scegli il giorno con ‹ ›, se serve «Copia dal giorno prima», componi le squadre, poi «Valida tutte».', 'Prima di validare il programma dice quante squadre sono in bozza e le incongruenze; dopo la conferma le squadre risultano validate.', 'capo cantiere', '#strprog'],
    ['6. Programmazione', 'Programmazione squadre', 'Inviare il programma ai centri e scaricare il programma giornaliero', 'In Programmazione squadre, a fine programmazione premi «📧 Invia ai centri»; poi «📊 Programma giornaliero» per l\'Excel dei referenti.', 'Parte una email per centro di esercizio con le squadre provvisorie (in prova resta nella Posta di prova); l\'Excel contiene le attività programmate del giorno e quelle eseguite il giorno prima.', 'capo cantiere', '#strprog'],
    ['6. Programmazione', 'Squadre tipo', 'Preparare una squadra tipo', 'Operativo › Squadre tipo: «+ Squadra tipo», scegli il tipo di lavorazione e l\'area, poi le persone (titolari), i sostituti e i mezzi.', 'In programmazione la squadra tipo viene proposta per il tipo di lavorazione del cantiere, con i titolari o, se mancano quel giorno, i sostituti.', 'capo cantiere', '#strsqtipo'],
    ['6. Programmazione', 'La mia giornata', 'Vedere la propria giornata e il documento prestazione', 'Operativo › La mia giornata: scegli il giorno, apri «📝 Documento prestazione di oggi».', 'Vedi il programma del giorno; il documento prestazione si apre per il giorno scelto.', 'capo cantiere, caposquadra', '#strgiornata'],
    ['6. Programmazione', 'Documenti prestazione', 'Cercare e creare un documento prestazione', 'Operativo › Documenti prestazione: imposta il periodo, cerca per cantiere o rapportino, oppure «+ Nuovo documento».', 'L\'elenco mostra i documenti del periodo; il nuovo documento si apre per essere compilato.', 'capo cantiere, magazzino', '#strprestazioni'],
    ['6. Programmazione', 'Produzioni', 'Confrontare produzioni attese ed eseguite', 'Operativo › Produzioni: obiettivo ed eseguito: imposta il periodo e il capo, poi «Scarica Excel» se serve.', 'Per ogni lavorazione vedi l\'obiettivo e l\'eseguito del periodo.', 'capo cantiere, titolare', '#strobiettivi'],
    ['7. Personale', 'Anagrafica dipendenti', 'Cercare un dipendente e i documenti in scadenza', 'Personale › Anagrafica dipendenti: cerca per nome, matricola o codice fiscale; filtra «con documenti scaduti» o «scaduti o entro 60 giorni».', 'L\'elenco mostra solo i dipendenti filtrati; aprendo un dipendente vedi la sua scheda con i documenti.', 'personale, titolare', '#strpersonale'],
    ['7. Personale', 'Ferie e permessi', 'Chiedere ferie o un permesso', 'Personale › Ferie e permessi › «📅 Calendario e richiesta»: scegli ferie (giornata) o permesso (ore), segna i giorni sul calendario o con «Aggiungi il periodo», scrivi una nota e «Richiedi».', 'La richiesta compare in «Le mie richieste» e, per chi autorizza, in «Da autorizzare».', 'tutti (le proprie); personale, titolare (tutte)', '#strferie'],
    ['7. Personale', 'Calendario formazione e visite', 'Inserire un evento nel calendario del personale', 'Personale › Calendario formazione e visite: «+ Nuovo evento», poi guarda il giorno, la settimana o il mese e stampa se serve.', 'L\'evento compare nel calendario nel giorno scelto.', 'personale, titolare', '#strcalendario'],
    ['7. Personale', 'Formazione interna', 'Assegnare i test di formazione del mese', 'Personale › Formazione interna › «Test del mese»: scegli il mese e premi «Assegna i test del mese»; filtra per stato ed esito.', 'Il programma dice quanti test ha assegnato o che tutti hanno già il test del mese.', 'titolare, sicurezza', '#strformazione'],
    ['7. Personale', 'Richieste all\'ufficio personale', 'Chiedere una valutazione di un CV o una ricerca di personale', 'Personale › Richieste all\'ufficio personale: «+ Valutazione di un CV» o «+ Ricerca e selezione», compila e invia.', 'La richiesta compare nell\'elenco «in corso» con il suo stato.', 'capo cantiere, titolare', '#strrichieste'],
    ['8. Contratti e cantieri', 'Accordi quadro, attuativi e ODL', 'Cercare un contratto e aggiungere un cantiere', 'Anagrafiche › Accordi quadro, attuativi e ODL: scegli la scheda (accordo quadro, attuativo, ODL), filtra per committente o cerca per codice, descrizione o CIG.', 'L\'elenco mostra i contratti filtrati; da un accordo quadro si aggiunge un cantiere con «+ Cantiere».', 'gare e contratti', '#strcontratti'],
    ['8. Contratti e cantieri', 'Cantieri', 'Cercare un cantiere per stato', 'Anagrafiche › Cantieri: filtra per committente, area e stato (da programmare, programmato, in corso, concluso), cerca per codice o descrizione.', 'L\'elenco mostra i cantieri filtrati; «anche non attivi» mostra anche quelli disattivati.', 'gare e contratti, titolare', '#strcantieri'],
    ['8. Contratti e cantieri', 'Scadenze dei contratti', 'Controllare le scadenze dei contratti', 'Qualità, legale, assicurazioni › Scadenze dei contratti: guarda la scheda «Scadenze», poi «Giorni e solleciti», «Modelli di lettera» e «Destinatari interni».', 'Vedi le scadenze dei contratti; nelle altre schede ci sono le regole dei solleciti, i modelli e chi riceve gli avvisi.', 'titolare', '#strscadctr'],
    ['9. Mezzi e logistica', 'Mezzi e attrezzature', 'Cercare un mezzo e i documenti in scadenza', 'Mezzi e logistica › Mezzi e attrezzature: scegli «Mezzi» o «Attrezzature», cerca per targa, codice o modello, spunta «scadenze entro 30 giorni»; «📄 Riepilogo documenti» per la vista dei documenti.', 'L\'elenco mostra i mezzi filtrati; il riepilogo mostra documenti e scadenze per tipo (libretto, bollo, revisione…).', 'magazzino, acquisti, titolare', '#strrisorse'],
    ['9. Mezzi e logistica', 'Calendario mezzi', 'Inserire un evento nel calendario dei mezzi', 'Mezzi e logistica › Calendario mezzi e attrezzature: «+ Nuovo evento», poi guarda giorno, settimana o mese.', 'L\'evento compare nel calendario del mezzo o dell\'attrezzatura.', 'magazzino, titolare', '#strcalmezzi'],
    ['9. Mezzi e logistica', 'Anomalie', 'Segnalare e seguire un\'anomalia di un mezzo', 'Mezzi e logistica › Anomalie mezzi e attrezzature: «+ Segnala», poi segui lo stato (aperta, in lavorazione, risolta).', 'L\'anomalia compare nell\'elenco con il suo stato.', 'capo cantiere, magazzino, titolare, controlroom, sicurezza', '#stranomalie'],
    ['9. Mezzi e logistica', 'Gasolio', 'Controllare il registro del gasolio', 'Mezzi e logistica › Gasolio › «Registro»: imposta il periodo e il tipo di movimento, spunta «solo con anomalie», «Cerca»; «+ Movimento» per registrarne uno.', 'L\'elenco mostra i movimenti del periodo; con «solo con anomalie» restano quelli da controllare.', 'magazzino, titolare', '#strgasolio'],
    ['10. Facility', 'Contratti', 'Cercare un contratto del Facility e fare il report ore', 'Nella divisione Facility Management: Operativo › Contratti (canoni, budget ore, assunzioni): filtra per stato e cliente, spunta «Solo in scadenza»; seleziona dei contratti e «Report ore dei selezionati».', 'L\'elenco mostra i contratti filtrati; il report riguarda solo i contratti selezionati.', 'direttore tecnico, amministrazione', '#contratti'],
    ['10. Facility', 'Preventivi', 'Cercare e creare un preventivo', 'Nella divisione Facility Management: Operativo › Preventivi: filtra per stato e cliente («Solo ultima revisione» è già spuntato), oppure «+ Nuovo preventivo».', 'L\'elenco mostra i preventivi filtrati; il nuovo preventivo si apre per essere compilato.', 'direttore tecnico, amministrazione', '#preventivi'],
    ['10. Facility', 'Segnalazioni', 'Registrare e seguire una segnalazione del cliente', 'Nella divisione Facility Management: Operativo › Segnalazioni: «+ Nuova segnalazione», poi filtra per stato, tipo, priorità e responsabile; «Solo scadute» per quelle in ritardo.', 'La segnalazione compare nell\'elenco «Da risolvere» con tipo, priorità e responsabile.', 'direttore tecnico, gestore', '#segnalazioni'],
    ['10. Facility', 'Richieste extra', 'Registrare una richiesta extra del cliente', 'Nella divisione Facility Management: Operativo › Richieste extra: «+ Nuova richiesta» oppure dalla «Posta in arrivo»; filtra per cliente e stato.', 'La richiesta compare tra le aperte.', 'amministrazione', '#richieste'],
    ['10. Facility', 'Rapportini', 'Fatturare gli extra dai rapportini', 'Nella divisione Facility Management: Operativo › Rapportini: filtra per stato (in corso, lavoro eseguito, fatturabile, fatturato), spunta i rapportini da fatturare e premi «Genera le fatture degli extra».', 'Il pulsante conta i rapportini spuntati; le fatture si generano solo per quelli.', 'amministrazione, direttore tecnico', '#rapportini'],
    ['10. Facility', 'Rilevazione ore', 'Inserire le ore del mese e segnarle come inserite', 'Nella divisione Facility Management: Rilevazione ore › Rilevazione ore: scegli il mese, filtra per cliente e stato, scrivi le ore nelle caselle dei giorni, poi «Segna Inserito» sul cantiere.', 'Il cantiere passa a «Inserito»; con «Solo A > P» restano i cantieri con giorni in cui le ore superano il previsto.', 'direttore tecnico, gestore', '#previsto'],
    ['10. Facility', 'Rate da fatturare', 'Generare la fattura dalle rate', 'Nella divisione Facility Management: Contabilità › Rate da fatturare: scegli anno e cliente, lascia «Includi rate arretrate non fatturate», seleziona le rate e premi «Genera la fattura».', 'Il pulsante conta le rate selezionate e genera la fattura solo per quelle.', 'amministrazione', '#rate'],
    ['11. Acquisti', 'Richieste d\'acquisto', 'Creare una richiesta d\'acquisto e seguire le proprie', 'Acquisti › Richieste d\'acquisto: «+ Nuova richiesta»; con «solo mie» e «da fare da me» vedi le tue e quelle che toccano a te.', 'La richiesta compare nell\'elenco con il suo stato (bozza, inserita, materiale disponibile, da acquistare…).', 'capo cantiere, magazzino, acquisti, titolare', '#rda'],
];

/** v193: «Prova guidata» per le voci (passi con fumetto sul vero schermo): colonna guida (JSON) e percorsi dei menu corretti nelle voci base. */
function col_193(PDO $pdo): void
{
    if (!colonna_esiste('col_voci', 'guida')) $pdo->exec('ALTER TABLE col_voci ADD guida TEXT NULL AFTER atteso');
    $up = $pdo->prepare("UPDATE col_voci SET guida = ? WHERE titolo = ? AND origine = 'base'");
    foreach (col_guide() as $t => $g) $up->execute([json_encode($g, JSON_UNESCAPED_UNICODE), $t]);
    $pp = $pdo->prepare("UPDATE col_voci SET passi = ? WHERE titolo = ? AND origine = 'base'");
    foreach (COL_VOCI_BASE as $v) $pp->execute([$v[3], $v[2]]);
}
/** v317: voci base nuove (aggiunte a COL_VOCI_BASE) con la loro prova guidata; quelle già presenti con lo stesso titolo non si toccano. */
function col_194(PDO $pdo): void
{
    $c = $pdo->prepare('SELECT COUNT(*) FROM col_voci WHERE titolo = ?'); $g = col_guide();
    $ins = $pdo->prepare("INSERT INTO col_voci (modulo, funzione, titolo, passi, atteso, guida, ruoli, link, ordine, origine, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'base', UTC_TIMESTAMP(), 'aggiornamento')");
    $ord = (int)$pdo->query('SELECT COALESCE(MAX(ordine), 0) FROM col_voci')->fetchColumn();
    foreach (COL_VOCI_BASE as $v) {
        $c->execute([$v[2]]); if ((int)$c->fetchColumn()) continue;
        $ins->execute([$v[0], $v[1], $v[2], $v[3], $v[4], isset($g[$v[2]]) ? json_encode($g[$v[2]], JSON_UNESCAPED_UNICODE) : null, $v[5], $v[6], ++$ord]);
    }
}
function col_ambiente(): string { return amb_prova() ? 'prova' : 'produzione'; }
function col_uuid(): string { $b = random_bytes(16); $b[6] = chr(ord($b[6]) & 0x0f | 0x40); $b[8] = chr(ord($b[8]) & 0x3f | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }
/** Avviso agli amministratori generali (nel database dove nasce la segnalazione). */
function col_avvisa_admin(string $testo): void
{
    $ins = db()->prepare("INSERT INTO notifiche (utente_id, ts, link, testo) VALUES (?, UTC_TIMESTAMP(), '#collaudo', ?)");
    foreach (db()->query("SELECT id FROM utenti WHERE ruolo = 'admin' AND attivo = 1")->fetchAll(PDO::FETCH_COLUMN) as $id) $ins->execute([(int)$id, mb_substr($testo, 0, 500)]);
}
/** Salva l'immagine della schermata (JPEG o PNG in base64, al massimo 3 MB) e restituisce il percorso relativo. */
function col_foto_salva(string $b64, string $uuid): string
{
    if ($b64 === '') return '';
    if (preg_match('#^data:image/(jpeg|png);base64,#', $b64, $m)) $b64 = substr($b64, strlen($m[0]));
    $bin = base64_decode($b64, true); if ($bin === false || strlen($bin) > 3 * 1048576) return '';
    $ext = str_starts_with($bin, "\x89PNG") ? 'png' : (str_starts_with($bin, "\xFF\xD8") ? 'jpg' : ''); if ($ext === '') return '';
    $rel = 'segnalazioni/' . gmdate('Y') . "/$uuid.$ext"; $p = cartella_allegati() . '/' . $rel;
    if (!is_dir(dirname($p))) @mkdir(dirname($p), 0750, true);
    return file_put_contents($p, $bin) === false ? '' : $rel;
}
/** Nuova segnalazione (gestionale o app). $u = utente (null dall'app: si usa $chi). */
function col_segnala(array $in, ?array $u, string $origine, string $chi = ''): array
{
    $tipo = array_key_exists($in['tipo'] ?? '', COL_TIPI) ? $in['tipo'] : 'errore';
    $testo = trim((string)($in['testo'] ?? '')); if (mb_strlen($testo) < 5) errore('Descrivi il problema (almeno qualche parola).');
    $uuid = col_uuid(); $voce = (int)($in['voceId'] ?? 0) ?: null;
    if ($voce && !db()->query('SELECT 1 FROM col_voci WHERE id = ' . $voce)->fetchColumn()) $voce = null;
    $ctx = is_array($in['contesto'] ?? null) ? $in['contesto'] : [];
    $ctx['agente'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
    if ($u) { $ctx['azienda'] = nome_azienda((int)($_SESSION['azienda'] ?? 0)); $ctx['divisione'] = (string)(divisione_corrente()['nome'] ?? ''); $ctx['ruolo'] = (string)($u['ruolo'] ?? ''); }
    $foto = col_foto_salva((string)($in['foto'] ?? ''), $uuid);
    $pdo = db();
    $pdo->prepare('INSERT INTO col_segnalazioni (uuid, ambiente, origine, tipo, testo, pagina, titolo_pagina, utente, utente_id, versione, contesto, foto, voce_id, creato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$uuid, col_ambiente(), $origine, $tipo, mb_substr($testo, 0, 4000), mb_substr((string)($in['pagina'] ?? ''), 0, 200), mb_substr((string)($in['titolo'] ?? ''), 0, 200),
            mb_substr($u ? chi_scrive() : $chi, 0, 60), $u ? (int)$u['id'] : (($in['utenteId'] ?? null) ?: null), mb_substr((string)($in['versione'] ?? ''), 0, 20),
            json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $foto, $voce]);
    col_avvisa_admin('🐞 ' . (COL_TIPI[$tipo]) . ($origine === 'app' ? ' dall\'app' : '') . ' da ' . ($u ? ($u['nome'] ?: $u['username']) : $chi) . ': ' . mb_substr($testo, 0, 200));
    return ['ok' => true, 'uuid' => $uuid];
}
/** Segnalazioni: quelle di questo database e, in produzione, anche quelle della prova (sola lettura del database della prova). */
function col_elenco(array $f = []): array
{
    $leggi = function (PDO $p, string $da) use ($f): array {
        if (!$p->query("SHOW TABLES LIKE 'col_segnalazioni'")->fetchColumn()) return [];
        $w = []; $a = [];
        if (!empty($f['stato'])) { $w[] = 's.stato = ?'; $a[] = $f['stato']; }
        if (!empty($f['aperte'])) $w[] = "s.stato IN ('aperta', 'in_lavorazione')";
        if (!empty($f['utenteId'])) { $w[] = 's.utente_id = ?'; $a[] = (int)$f['utenteId']; }
        $st = $p->prepare('SELECT s.*, v.titolo voce, v.modulo FROM col_segnalazioni s LEFT JOIN col_voci v ON v.id = s.voce_id' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY s.id DESC LIMIT 500');
        $st->execute($a);
        return array_map(fn($r) => ['uuid' => $r['uuid'], 'db' => $da, 'ambiente' => $r['ambiente'], 'origine' => $r['origine'], 'tipo' => $r['tipo'], 'testo' => $r['testo'], 'pagina' => $r['pagina'],
            'titoloPagina' => $r['titolo_pagina'], 'utente' => $r['utente'], 'utenteId' => (int)$r['utente_id'], 'versione' => $r['versione'], 'contesto' => json_decode((string)$r['contesto'], true) ?: [],
            'foto' => $r['foto'] !== '', 'voceId' => (int)$r['voce_id'], 'voce' => (string)($r['voce'] ?? ''), 'modulo' => (string)($r['modulo'] ?? ''), 'stato' => $r['stato'], 'risposta' => $r['risposta'],
            'risoltaIn' => $r['risolta_in'], 'creato' => $r['creato'], 'aggiornato' => $r['aggiornato'], 'aggiornatoDa' => $r['aggiornato_da']], $st->fetchAll());
    };
    $L = $leggi(db(), 'qui'); $err = '';
    if (!amb_prova() && !empty($f['conProva']) && prova_cfg()['db_nome'] !== '') {
        $P = prova_db_lettura();
        if (!$P) $err = 'database della prova non raggiungibile';
        else try { $gia = array_flip(array_column($L, 'uuid')); foreach ($leggi($P, 'prova') as $r) if (!isset($gia[$r['uuid']])) $L[] = $r; } catch (Throwable $e) { $err = $e->getMessage(); }
    }
    usort($L, fn($a, $b) => strcmp($b['creato'], $a['creato']));
    return ['segnalazioni' => $L, 'erroreProva' => $err];
}
/** Aggiorna stato e risposta (nel database dove sta la segnalazione) e avvisa chi l'ha fatta. */
function col_aggiorna(array $in, string $chi): void
{
    $uuid = (string)($in['uuid'] ?? ''); $stato = (string)($in['stato'] ?? '');
    if (!preg_match('/^[0-9a-f-]{36}$/', $uuid) || !array_key_exists($stato, COL_STATI)) errore('Dati non validi.');
    $p = ($in['db'] ?? 'qui') === 'prova' && !amb_prova() ? prova_db_lettura() : db(); if (!$p) errore('Database della prova non raggiungibile.');
    $st = $p->prepare('SELECT * FROM col_segnalazioni WHERE uuid = ?'); $st->execute([$uuid]); $r = $st->fetch(); if (!$r) errore('Segnalazione non trovata.', 404);
    $p->prepare('UPDATE col_segnalazioni SET stato = ?, risposta = ?, risolta_in = ?, aggiornato = UTC_TIMESTAMP(), aggiornato_da = ? WHERE uuid = ?')
        ->execute([$stato, mb_substr(trim((string)($in['risposta'] ?? '')), 0, 2000), mb_substr(trim((string)($in['risoltaIn'] ?? '')), 0, 20), mb_substr($chi, 0, 60), $uuid]);
    if ($r['utente_id'] && ($stato !== $r['stato'] || trim((string)($in['risposta'] ?? '')) !== $r['risposta']))
        $p->prepare("INSERT INTO notifiche (utente_id, ts, link, testo) VALUES (?, UTC_TIMESTAMP(), '#mycollaudo', ?)")->execute([(int)$r['utente_id'], mb_substr('🐞 La tua segnalazione «' . mb_substr($r['testo'], 0, 60) . '…» è ' . mb_strtolower(COL_STATI[$stato]) . ($in['risposta'] ?? '' ? ': ' . $in['risposta'] : ''), 0, 500)]);
}
/** Piano di collaudo: voci, assegnazioni ed esiti (ultimo esito per voce e utente); in produzione anche gli esiti dati in prova. */
function col_piano(bool $conProva = true): array
{
    $V = db()->query('SELECT * FROM col_voci ORDER BY CAST(modulo AS UNSIGNED), modulo, ordine, id')->fetchAll();
    $A = []; foreach (db()->query('SELECT a.voce_id, a.utente_id, u.nome, u.username FROM col_assegnazioni a JOIN utenti u ON u.id = a.utente_id') as $r) $A[(int)$r['voce_id']][] = ['id' => (int)$r['utente_id'], 'nome' => $r['nome'] ?: $r['username']];
    $E = [];
    $leggiE = function (PDO $p) use (&$E): void { if (!$p->query("SHOW TABLES LIKE 'col_esiti'")->fetchColumn()) return;
        foreach ($p->query('SELECT * FROM col_esiti ORDER BY creato, id') as $r) $E[$r['uuid']] = $r; };
    $leggiE(db()); $err = '';
    if ($conProva && !amb_prova() && prova_cfg()['db_nome'] !== '') { $P = prova_db_lettura(); if (!$P) $err = 'database della prova non raggiungibile'; else try { $leggiE($P); } catch (Throwable $e) { $err = $e->getMessage(); } }
    $ult = []; uasort($E, fn($a, $b) => strcmp($a['creato'], $b['creato']));
    foreach ($E as $r) $ult[(int)$r['voce_id']][(int)$r['utente_id'] . '|' . $r['utente']] = ['esito' => $r['esito'], 'nota' => $r['nota'], 'utente' => $r['utente'], 'utenteId' => (int)$r['utente_id'], 'ambiente' => $r['ambiente'], 'quando' => $r['creato'], 'segnalazione' => $r['segnalazione_uuid']];
    return ['voci' => array_map(fn($v) => ['id' => (int)$v['id'], 'modulo' => $v['modulo'], 'funzione' => $v['funzione'], 'titolo' => $v['titolo'], 'passi' => $v['passi'], 'atteso' => $v['atteso'], 'ruoli' => $v['ruoli'],
        'link' => $v['link'], 'guida' => json_decode((string)($v['guida'] ?? ''), true) ?: [], 'ordine' => (int)$v['ordine'], 'attiva' => (int)$v['attiva'], 'assegnati' => $A[(int)$v['id']] ?? [], 'esiti' => array_values($ult[(int)$v['id']] ?? [])], $V), 'erroreProva' => $err];
}
/** Le voci assegnate a me, con il mio ultimo esito. */
function col_mie(array $u): array
{
    $st = db()->prepare('SELECT v.* FROM col_voci v JOIN col_assegnazioni a ON a.voce_id = v.id WHERE a.utente_id = ? AND v.attiva = 1 ORDER BY CAST(v.modulo AS UNSIGNED), v.modulo, v.ordine, v.id'); $st->execute([(int)$u['id']]);
    $E = []; $se = db()->prepare('SELECT * FROM col_esiti WHERE utente_id = ? ORDER BY creato, id'); $se->execute([(int)$u['id']]); foreach ($se as $r) $E[(int)$r['voce_id']] = $r;
    return array_map(fn($v) => ['id' => (int)$v['id'], 'modulo' => $v['modulo'], 'funzione' => $v['funzione'], 'titolo' => $v['titolo'], 'passi' => $v['passi'], 'atteso' => $v['atteso'], 'link' => $v['link'],
        'guida' => json_decode((string)($v['guida'] ?? ''), true) ?: [], 'esito' => isset($E[(int)$v['id']]) ? ['esito' => $E[(int)$v['id']]['esito'], 'nota' => $E[(int)$v['id']]['nota'], 'quando' => $E[(int)$v['id']]['creato']] : null], $st->fetchAll());
}
/** Quante voci assegnate a me non hanno ancora un esito (per il menu). */
function col_mie_da_fare(int $uid): int
{
    if (!tabella_esiste('col_assegnazioni')) return 0;
    return (int)db()->query("SELECT COUNT(*) FROM col_assegnazioni a JOIN col_voci v ON v.id = a.voce_id AND v.attiva = 1 WHERE a.utente_id = $uid AND NOT EXISTS (SELECT 1 FROM col_esiti e WHERE e.voce_id = a.voce_id AND e.utente_id = a.utente_id)")->fetchColumn();
}
/** Prima di copiare la produzione nella prova: segnalazioni ed esiti della prova entrano nella produzione (con le immagini), così non si perdono. */
function col_importa_da_prova(): array
{
    $p = prova_db(); $n = ['segnalazioni' => 0, 'esiti' => 0];
    if (!$p->query("SHOW TABLES LIKE 'col_segnalazioni'")->fetchColumn()) return $n;
    $V = array_flip(array_map('intval', db()->query('SELECT id FROM col_voci')->fetchAll(PDO::FETCH_COLUMN)));
    $U = array_flip(array_map('intval', db()->query('SELECT id FROM utenti')->fetchAll(PDO::FETCH_COLUMN)));
    $cols = 'uuid, ambiente, origine, tipo, testo, pagina, titolo_pagina, utente, utente_id, versione, contesto, foto, voce_id, stato, risposta, risolta_in, creato, aggiornato, aggiornato_da';
    $ins = db()->prepare("INSERT IGNORE INTO col_segnalazioni ($cols) VALUES (" . implode(', ', array_fill(0, 19, '?')) . ')');
    $dirP = prova_cartella() . '/allegati';
    foreach ($p->query("SELECT $cols FROM col_segnalazioni")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['voce_id'] = $r['voce_id'] !== null && isset($V[(int)$r['voce_id']]) ? $r['voce_id'] : null; $r['utente_id'] = $r['utente_id'] !== null && isset($U[(int)$r['utente_id']]) ? $r['utente_id'] : null;
        $ins->execute(array_values($r)); if ($ins->rowCount()) { $n['segnalazioni']++;
            if ($r['foto'] !== '' && !str_contains($r['foto'], '..') && is_file("$dirP/{$r['foto']}")) { $d = cartella_allegati() . '/' . $r['foto']; if (!is_dir(dirname($d))) @mkdir(dirname($d), 0750, true); @copy("$dirP/{$r['foto']}", $d); } }
    }
    $ce = 'uuid, voce_id, utente_id, utente, ambiente, esito, nota, segnalazione_uuid, creato';
    $ie = db()->prepare("INSERT IGNORE INTO col_esiti ($ce) VALUES (" . implode(', ', array_fill(0, 9, '?')) . ')');
    foreach ($p->query("SELECT $ce FROM col_esiti")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (!isset($V[(int)$r['voce_id']])) continue; $r['utente_id'] = $r['utente_id'] !== null && isset($U[(int)$r['utente_id']]) ? $r['utente_id'] : null;
        $ie->execute(array_values($r)); $n['esiti'] += $ie->rowCount();
    }
    $V2 = $V; $ia = db()->prepare('INSERT IGNORE INTO col_assegnazioni (voce_id, utente_id, assegnato_da, creato) VALUES (?, ?, ?, ?)');   // v315: anche le assegnazioni fatte in prova
    foreach ($p->query('SELECT voce_id, utente_id, assegnato_da, creato FROM col_assegnazioni')->fetchAll(PDO::FETCH_NUM) as $r) if (isset($V2[(int)$r[0]], $U[(int)$r[1]])) $ia->execute($r);
    return $n;
}
/** v315: assegnazioni uguali in produzione e in prova (unione: quelle fatte in un ambiente vanno anche nell'altro). Solo dalla produzione. */
function col_sincronizza_assegnazioni(): array
{
    $P = prova_db_lettura(); if (!$P || !$P->query("SHOW TABLES LIKE 'col_assegnazioni'")->fetchColumn()) return ['ok' => false, 'motivo' => 'prova non raggiungibile'];
    $V = array_flip(array_map('intval', db()->query('SELECT id FROM col_voci')->fetchAll(PDO::FETCH_COLUMN))); $U = array_flip(array_map('intval', db()->query('SELECT id FROM utenti')->fetchAll(PDO::FETCH_COLUMN)));
    $VP = array_flip(array_map('intval', $P->query('SELECT id FROM col_voci')->fetchAll(PDO::FETCH_COLUMN))); $UP = array_flip(array_map('intval', $P->query('SELECT id FROM utenti')->fetchAll(PDO::FETCH_COLUMN)));
    $n = ['allaProva' => 0, 'dallaProva' => 0];
    $q = 'SELECT voce_id, utente_id, assegnato_da, creato FROM col_assegnazioni';
    $iP = $P->prepare('INSERT IGNORE INTO col_assegnazioni (voce_id, utente_id, assegnato_da, creato) VALUES (?, ?, ?, ?)');
    foreach (db()->query($q)->fetchAll(PDO::FETCH_NUM) as $r) if (isset($VP[(int)$r[0]], $UP[(int)$r[1]])) { $iP->execute($r); $n['allaProva'] += $iP->rowCount(); }
    $iQ = db()->prepare('INSERT IGNORE INTO col_assegnazioni (voce_id, utente_id, assegnato_da, creato) VALUES (?, ?, ?, ?)');
    foreach ($P->query($q)->fetchAll(PDO::FETCH_NUM) as $r) if (isset($V[(int)$r[0]], $U[(int)$r[1]])) { $iQ->execute($r); $n['dallaProva'] += $iQ->rowCount(); }
    return ['ok' => true] + $n;
}
/** Immagine di una segnalazione (dal database e dalla cartella dove sta). */
function col_foto(string $uuid, string $da): void
{
    if (!preg_match('/^[0-9a-f-]{36}$/', $uuid)) errore('Non trovata.', 404);
    $prova = $da === 'prova' && !amb_prova(); $p = $prova ? prova_db_lettura() : db(); if (!$p) errore('Database della prova non raggiungibile.', 404);
    $st = $p->prepare('SELECT foto FROM col_segnalazioni WHERE uuid = ?'); $st->execute([$uuid]); $f = (string)$st->fetchColumn();
    if ($f === '' || str_contains($f, '..')) errore('Nessuna immagine.', 404);
    $path = ($prova ? prova_cartella() . '/allegati' : cartella_allegati()) . '/' . $f; if (!is_file($path)) errore('Immagine non trovata.', 404);
    header('Content-Type: ' . (str_ends_with($f, '.png') ? 'image/png' : 'image/jpeg')); header('Cache-Control: private, max-age=3600'); readfile($path); exit;
}

/* v315: manuali illustrati (pagine HTML con le immagini delle prove guidate), generati da chi fa i rilasci e caricati con aggiorna.php */
function man_dir(): string { $d = cartella_allegati() . '/manuali'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function man_elenco(): array { return json_decode(impostazione('manuali', ''), true) ?: []; }
function man_carica(array $in): array
{
    $slug = (string)($in['slug'] ?? ''); if (!preg_match('/^[a-z0-9-]{2,60}$/', $slug)) throw new RuntimeException('Nome non valido.');
    $p = (int)($in['parte'] ?? 0); $n = (int)($in['parti'] ?? 0); $dati = base64_decode((string)($in['dati'] ?? ''), true);
    if ($n < 1 || $n > 100 || $p < 1 || $p > $n || $dati === false) throw new RuntimeException('Pezzo non valido.');
    $f = man_dir() . "/$slug.html"; if ($p === 1) @unlink("$f.part"); elseif (!is_file("$f.part")) throw new RuntimeException('Manca il pezzo precedente.');
    file_put_contents("$f.part", $dati, FILE_APPEND); if ($p < $n) return ['ok' => true];
    if (!hash_equals((string)($in['sha256'] ?? ''), hash_file('sha256', "$f.part"))) { @unlink("$f.part"); throw new RuntimeException('File incompleto.'); }
    rename("$f.part", $f);
    $L = array_values(array_filter(man_elenco(), fn($m) => $m['slug'] !== $slug)); $L[] = ['slug' => $slug, 'titolo' => mb_substr((string)($in['titolo'] ?? $slug), 0, 120), 'per' => mb_substr((string)($in['per'] ?? ''), 0, 200), 'byte' => filesize($f), 'aggiornato' => gmdate('Y-m-d H:i:s')];
    usort($L, fn($a, $b) => strcmp($a['titolo'], $b['titolo']));
    db()->prepare("INSERT INTO impostazioni (chiave, valore) VALUES ('manuali', ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)")->execute([json_encode($L, JSON_UNESCAPED_UNICODE)]);
    return ['ok' => true, 'manuali' => count($L)];
}

function col_api(string $a): void
{
    $u = richiedi();
    switch ($a) {
        case 'col_segnala':
            if (come_sola_visione()) errore('In «Vedi come» non si inviano segnalazioni: torna al tuo utente.');
            json_out(col_segnala(input(), $u, 'gestionale'));
        case 'col_mie':
            json_out(['voci' => col_mie($u), 'segnalazioni' => col_elenco(['utenteId' => (int)$u['id']])['segnalazioni'], 'ambiente' => col_ambiente()]);
        case 'col_esito':
            if (come_sola_visione()) errore('In «Vedi come» non si salva nulla.');
            $in = input(); $v = (int)($in['voceId'] ?? 0); $e = (string)($in['esito'] ?? '');
            if (!in_array($e, ['ok', 'ko', 'nota'], true)) errore('Esito non valido.');
            $st = db()->prepare('SELECT 1 FROM col_assegnazioni WHERE voce_id = ? AND utente_id = ?'); $st->execute([$v, (int)$u['id']]);
            if (!$st->fetchColumn() && !aziende_amministrate($u)) errore('Questa voce non ti è assegnata.', 403);
            $nota = trim((string)($in['nota'] ?? '')); if ($e !== 'ok' && $nota === '' && empty($in['segnalazione'])) errore('Scrivi cosa non va o la nota.');
            db()->prepare('INSERT INTO col_esiti (uuid, voce_id, utente_id, utente, ambiente, esito, nota, segnalazione_uuid, creato) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
                ->execute([col_uuid(), $v, (int)$u['id'], chi_scrive(), col_ambiente(), $e, mb_substr($nota, 0, 1000), preg_match('/^[0-9a-f-]{36}$/', (string)($in['segnalazione'] ?? '')) ? $in['segnalazione'] : null]);
            json_out(['ok' => true]);
        case 'man_elenco':
            json_out(['manuali' => man_elenco()]);
        case 'man_apri':
            $s = (string)($_GET['slug'] ?? ''); if (!preg_match('/^[a-z0-9-]{2,60}$/', $s) || !is_file(man_dir() . "/$s.html")) errore('Manuale non trovato.', 404);
            header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, max-age=600'); header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'");
            readfile(man_dir() . "/$s.html"); exit;
        case 'col_foto':
            if (!aziende_amministrate($u)) { $st = db()->prepare('SELECT 1 FROM col_segnalazioni WHERE uuid = ? AND utente_id = ?'); $st->execute([(string)($_GET['uuid'] ?? ''), (int)$u['id']]); if (!$st->fetchColumn()) errore('Non hai accesso.', 403); }
            col_foto((string)($_GET['uuid'] ?? ''), (string)($_GET['db'] ?? 'qui'));
    }
    richiedi_amministratore(); $chi = chi_scrive();
    switch ($a) {
        case 'col_elenco':
            json_out(col_elenco(['stato' => (string)($_GET['stato'] ?? ''), 'conProva' => true]) + ['tipi' => COL_TIPI, 'stati' => COL_STATI, 'ambiente' => col_ambiente()]);
        case 'col_aggiorna':
            col_aggiorna(input(), $chi); registra('col_aggiorna', (string)(input()['uuid'] ?? '')); json_out(['ok' => true]);
        case 'col_piano':
            json_out(col_piano() + ['utenti' => db()->query("SELECT id, nome, username FROM utenti WHERE attivo = 1 AND ruolo <> 'admin' ORDER BY nome, username")->fetchAll(), 'ambiente' => col_ambiente()]);
        case 'col_voce_salva':
            $in = input(); $id = (int)($in['id'] ?? 0);
            $V = [testo($in['modulo'] ?? '', 60, true, 'Modulo'), testo($in['funzione'] ?? '', 120, false, 'Funzione'), testo($in['titolo'] ?? '', 200, true, 'Titolo'), testo($in['passi'] ?? '', 4000, true, 'Cosa fare'),
                testo($in['atteso'] ?? '', 4000, true, 'Cosa deve succedere'), testo($in['ruoli'] ?? '', 200, false, 'Ruoli')];
            $l = (string)($in['link'] ?? ''); if ($l !== '' && !preg_match('/^#[a-z0-9]{2,40}$/', $l)) $l = ''; $V[] = $l; $V[] = !empty($in['attiva']) || !isset($in['attiva']) ? 1 : 0;
            if ($id) db()->prepare('UPDATE col_voci SET modulo = ?, funzione = ?, titolo = ?, passi = ?, atteso = ?, ruoli = ?, link = ?, attiva = ? WHERE id = ?')->execute([...$V, $id]);
            else { db()->prepare("INSERT INTO col_voci (modulo, funzione, titolo, passi, atteso, ruoli, link, attiva, ordine, creato, creato_da) VALUES (?, ?, ?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(x.ordine), 0) + 1 FROM col_voci x), UTC_TIMESTAMP(), ?)")->execute([...$V, $chi]); $id = (int)db()->lastInsertId(); }
            registra('col_voce_salva', "voce $id"); json_out(['ok' => true, 'id' => $id]);
        case 'col_voce_elimina':
            $id = (int)(input()['id'] ?? 0); db()->prepare('DELETE FROM col_voci WHERE id = ?')->execute([$id]); registra('col_voce_elimina', "voce $id"); json_out(['ok' => true]);
        case 'col_assegna':   // assegna (o toglie) un insieme di voci a un insieme di utenti
            $in = input(); $V = array_map('intval', (array)($in['voci'] ?? [])); $U = array_map('intval', (array)($in['utenti'] ?? [])); $togli = !empty($in['togli']);
            if (!$V || !$U) errore('Scegli voci e persone.');
            $pdo = db(); $q = $togli ? $pdo->prepare('DELETE FROM col_assegnazioni WHERE voce_id = ? AND utente_id = ?') : $pdo->prepare('INSERT IGNORE INTO col_assegnazioni (voce_id, utente_id, assegnato_da, creato) VALUES (?, ?, ?, UTC_TIMESTAMP())');
            $n = 0; foreach ($V as $v) foreach ($U as $x) { $q->execute($togli ? [$v, $x] : [$v, $x, $chi]); $n += $q->rowCount(); }
            if (!$togli && $n) { $ins = $pdo->prepare("INSERT INTO notifiche (utente_id, ts, link, testo) VALUES (?, UTC_TIMESTAMP(), '#mycollaudo', ?)"); foreach ($U as $x) $ins->execute([$x, '📋 Hai nuove prove da fare nel collaudo del programma (' . count($V) . ' voci).']); }
            if (!amb_prova() && ($P = prova_db_lettura())) try {   // v315: le stesse assegnazioni anche nella prova, dove si fanno le prove (con l'avviso)
                $qp = $togli ? $P->prepare('DELETE FROM col_assegnazioni WHERE voce_id = ? AND utente_id = ?') : $P->prepare('INSERT IGNORE INTO col_assegnazioni (voce_id, utente_id, assegnato_da, creato) VALUES (?, ?, ?, UTC_TIMESTAMP())');
                foreach ($V as $v) foreach ($U as $x) $qp->execute($togli ? [$v, $x] : [$v, $x, $chi]);
                if (!$togli) { $np = $P->prepare("INSERT INTO notifiche (utente_id, ts, link, testo) VALUES (?, UTC_TIMESTAMP(), '#mycollaudo', ?)"); foreach ($U as $x) $np->execute([$x, '📋 Hai nuove prove da fare nel collaudo del programma (' . count($V) . ' voci).']); }
            } catch (Throwable $e) { }
            registra('col_assegna', ($togli ? 'tolte ' : '') . "$n assegnazioni"); json_out(['ok' => true, 'n' => $n]);
    }
}
