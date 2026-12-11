# App «IGSA lavoro»: versioni

Ogni versione dell'app (cartella `app/`, numero in `app/app.js`, costante `VERSIONE`) con il rilascio del gestionale in cui è uscita.
Il dettaglio di quello che è stato fatto e spiegato a Filippo è in [RESOCONTI.md](RESOCONTI.md); i dettagli tecnici in [SVILUPPI.md](SVILUPPI.md).
Gli APK di prova sono nelle release di GitHub: `app-prova` (sempre l'ultimo) e, dalla 1.3.0, `app-<versione>` (uno per versione, conservato).

| App | Rilascio | Data | Novità |
|---|---|---|---|
| 1.32.2 | v337 | 11/12/2026 | «Segnala un articolo» e pezzo da riconoscere: si parte da un solo «📷 Inquadra» (codice, «🤖 Riconosci» o «📷 Scatta la foto»); «＋ Foto del pezzo» e «＋ Foto dell'etichetta» solo per aggiungere altre viste, con le miniature |
| 1.32.1 | v337 | 11/12/2026 | «📷 Inquadra» e «Leggi il codice»: pulsanti (codice a mano, OK, chiudi, «🤖 Riconosci») in alto, lontani dai tasti del telefono |
| 1.32.0 | v336 | 11/12/2026 | «📷 Inquadra» al posto di «Leggi il codice» e della foto: codici letti da soli, «🤖 Riconosci» con le proposte dell'IA da toccare, foto che resta se l'articolo non si trova (inventario, richieste d'acquisto, segnalazione) |
| 1.31.0 | v335 | 11/12/2026 | «📷 Segnala un articolo» (foto del pezzo e dell'etichetta, descrizione, codice, articolo se noto); inventario: «❓ Non so cos'è: fotografalo e contalo»; foto di riferimento accanto agli articoli nella ricerca e «🤖 Confronta le foto» nelle richieste d'acquisto |
| 1.30.0 | v314 | 10/12/2026 | 🆘 Chiedi assistenza (Telefono e aiuto): l'ufficio vede la schermata dell'app, manda messaggi e cerchi, fa inviare i dati, ricarica, diagnosi; fascia rossa con «Termina» |
| 1.29.0 | v313 | 10/12/2026 | 🐞 Segnala in alto nell'app (tipo, testo, immagine della schermata, errori, dati da inviare); arriva come aggiornamento automatico delle pagine |
| 1.28.0 | v312 | 10/12/2026 | Aggiornamenti dall'app: pagine scaricate da sole (firmate da IGSA, controllate dal telefono) e applicate alla riapertura o con «Aggiorna ora»; APK nuovo scaricato e installato dall'app; «Cerca aggiornamenti» in Telefono e aiuto. Numero dell'APK dalla versione (12800) |
| 1.27.1 | v309 | 10/12/2026 | Ambiente di prova: l'app si apre «come» un dipendente da «Agisci come» del gestionale di prova (biglietto monouso, senza password) |
| 1.27.0 | v306 | 10/12/2026 | «🏭 Magazzino»: liste di prelievo e carico del furgone, liste di rientro e scarico del furgone, mancanze; «📷 Leggi il codice» (QR e codici a barre) in magazzino, inventario e richieste d'acquisto; barriere sul furgone per codice punzonato nella prestazione |
| 1.26.0 | v305 | 10/12/2026 | «📋 Inventario»: inventari aperti, ricerca dell'articolo, quantità contata, codice punzonato per le barriere, costo per l'inventario iniziale, anche senza rete |
| 1.25.0 | v303 | 10/12/2026 | «📦 DDT ricevuto» per tutti: magazzino o cantiere, foto delle pagine del DDT, controllo di quantità e integrità con nota, anche senza rete; il magazziniere lo registra |
| 1.24.0 | v291 | 09/12/2026 | Preposto: idoneità, limitazioni e formazione dei compagni di squadra solo nei giorni della lavorazione (poi cancellate dal telefono) |
| 1.23.0 | v286 | 09/12/2026 | Visite in cantiere: più visite in corso sul telefono (riprendi o elimina ciascuna), «Invia come bozza» da completare dal programma; ruolo «preposto segnaletica»; orario SIV nella squadra |
| 1.22.0 | v254 | 08/12/2026 | Visite in cantiere: persone presenti scelte dall'anagrafica (anche più di una, con ✕ per toglierle), preposto della visita senza programmazione dall'anagrafica; testo solo per chi non è in anagrafica |
| 1.21.0 | v253 | 08/12/2026 | Squadra: «🛣️ Dal portale Autostrade» con i dati del portale sul tratto (barriere con tipologico, classe, materiale, norma, produttore; opere, interferenze, SIV…) e i documenti dei tipologici delle barriere (scheda, manuale di installazione, disegno) salvati sul telefono quando si aprono; lettura e rilettura dal portale |
| 1.20.0 | v243 | 08/12/2026 | Richieste d'acquisto: avanzamento delle proprie richieste (stato a colori nell'elenco, «a che punto è», tappe con data e persona, quantità pronte in magazzino e da acquistare, storico con le note) |
| 1.19.0 | v242 | 08/12/2026 | Richieste d'acquisto: «✏️ Modifica la richiesta» finché l'ufficio acquisti non chiede l'autorizzazione (l'ufficio viene avvisato), elenco delle modifiche con «vista / non ancora vista» |
| 1.18.0 | v241 | 08/12/2026 | Produzioni attese nella squadra con «Ho compreso l'obiettivo» (obbligatorio prima della presa in carico); lavorazioni eseguite obbligatorie nella prestazione, con il motivo se sotto l'obiettivo |
| 1.17.0 | v237 | 07/12/2026 | Richieste d'acquisto: cantieri di oggi per primi, articoli con ricerca, foto dell'etichetta e aiuto dell'IA solo su pulsante (riquadro «come funziona»), invio agli acquisti con lo stesso flusso del gestionale |
| 1.16.0 | v235 | 07/12/2026 | Visite in cantiere (addetti alla sicurezza): squadre programmate del giorno, checklist del cantiere e di ogni mezzo con NV/C/C-Cs/NC, gravità, nota e foto per voce, suggerimenti dal programma, persone assenti, sospensione dei lavori, firme con il dito del preposto e dell'ispettore; la visita in corso resta sul telefono e senza rete si invia da sola |
| 1.15.0 | v231 | 07/12/2026 | Accessori di sollevamento: QR dalla foto della targhetta o codice, checklist con le misure ed esito calcolato, note e foto, anche senza rete; anomalie su mezzi e attrezzature scelti dall'anagrafica |
| 1.14.0 | v230 | 07/12/2026 | PEC assegnate: elenco con le non lette, lettura registrata, allegati scaricati dalla casella, riscontro con nota, richiesta di risposta con la bozza |
| 1.13.1 | v227 | 07/12/2026 | Ferie da autorizzare: dopo «Autorizza» o «Rifiuta» si torna all'elenco; niente seconda autorizzazione della stessa richiesta; elenchi più veloci |
| 1.13.0 | v223 | 07/12/2026 | Pernotti: chiedi un pernotto (zona, notti, per quale lavoro o corso/visita, persone), le mie richieste con la struttura prenotata (indirizzo, mappa, telefono, codice), autorizzazione della direzione con il numero sulla home |
| 1.12.0 | v221 | 07/12/2026 | Note spese: tipologia con limite, data e ora, importo, pagamento elettronico, documento, campi della tipologia (persone, notti, targa, litri, km), foto del documento e della ricevuta del POS, posizione al salvataggio; anche senza rete (partono da sole); le mie note del mese con esiti, eccedenze, risposta ai chiarimenti, invio all'amministrazione |
| 1.11.0 | v206 | 06/12/2026 | Test di formazione a 20 domande con immagini (schemi, scene, cartelli) e visore a tutto schermo; documenti del committente tradotti raggruppati per codice |
| 1.10.0 | v205 | 06/12/2026 | Formazione sicurezza: test del mese (15 domande in 15 minuti nella lingua scelta, risultato con correzione), schede per committente nei Documenti importanti, report del docente dei refresh (verbale, foto, esiti) |
| 1.9.0 | v198 | 06/12/2026 | Organigramma: aziendale, della sicurezza delle proprie aree e nomine valide (anche senza rete) |
| 1.8.0 | v192 | 05/12/2026 | PIN di 6 cifre (dalla 1.7 si passa scrivendo il vecchio PIN); dati sul telefono cifrati con il PIN (token, programmazione, invii, foto, documenti); il telefono si scollega dopo 30 giorni senza uso |
| 1.7.0 | v188 | 05/12/2026 | Ferie e permessi: calendario a caselle grandi per ferie e permessi a ore, le mie richieste con rettifica e annullamento, autorizzazione dall'app per chi è nel flusso; avviso e blocco dell'inizio lavoro se le ferie non sono chieste entro la scadenza; notifiche |
| 1.6.0 | v187 | 05/12/2026 | Pulsanti Mezzi e Attrezzature: ricerca, scheda con i manuali d'uso e manutenzione del modello e i documenti visibili agli operai, salvati sul telefono per leggerli senza rete |
| 1.5.0 | v185 | 05/12/2026 | Accesso con utente e password (password provvisoria da cambiare, poi PIN); pulsanti secondo il ruolo; Documenti importanti per sezioni con conferma di lettura e blocco delle altre funzioni finché non sono letti; nella programmazione anche i documenti di cantiere, accordo quadro, attuativo e ODL |
| 1.4.1 | v184 | 05/12/2026 | Foto più grandi (due per riga) e visore a schermo intero: tocca una foto per aprirla, due dita o doppio tocco per ingrandire, scorri o frecce per passare alla successiva |
| 1.4.0 | v181 | 05/12/2026 | Prestazione completa: persone, mezzi e attrezzature dall'anagrafica con «chi lo usa», materiali dal furgone con rientro al magazzino, foto dopo i lavori e altre foto, stato provvisoria/definitiva; foto prima dei lavori; avviso di programmazione cambiata dopo la presa in carico |
| 1.3.1 | v180.2 | 05/12/2026 | Il foglio della segnaletica si apre dentro l'app installata (prima apriva il browser) |
| 1.3.0 | v180, v180.1 | 05/12/2026 | Foglio della segnaletica (schemi con i km dei punti, cartelli prima del cantiere sotto lo schema, posizionamento, barriere, indicazioni) al posto dei singoli schemi |
| 1.2.0 | v179, v179.1 | 05/12/2026 | Lingua: italiano o quella della nazionalità (12 lingue, arabo e urdu da destra a sinistra), scelta all'ingresso; correzione dell'attivazione dall'app installata |
| 1.1.0 | v178 | 05/12/2026 | La mia programmazione (giorno, documenti, squadra e mezzi, presa in carico, prestazione guidata); correzione degli invii «senza rete» |
| 1.0.0 | v176, v177 | 04/12/2026 | Prima versione: attivazione con codice e PIN, timbratura guidata con 3 minuti e checklist, funzionamento senza rete, problema a un mezzo, storico, ore notturne |

APK di prova: dal 05/12/2026 firmati sempre con la stessa chiave di prova e numero di versione crescente, quindi si installano sopra la versione precedente.
