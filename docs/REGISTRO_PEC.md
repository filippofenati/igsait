# Registro PEC e conservazione sostitutiva

Requisiti di Filippo (07/12/2026) e scelte di progetto. Prima parte in v230; la conservazione in IX (Able Tech) si collega quando arrivano le loro API.

## Requisiti
- Una casella PEC per azienda; circa 10 PEC ricevute e 10 inviate al giorno (notifiche escluse). La casella si usa anche da Outlook.
- Lo smistatore legge le PEC in entrata e in uscita come in un programma di posta, compila i campi di ricerca (accordo quadro, attuativo, ODL, documento/rapportino, persone, mezzi, fornitore, committente…), l'ufficio competente (organigramma) e le persone a cui mostrarla, se monitorare la lettura e se serve un riscontro.
- Il destinatario vede la PEC solo dopo lo smistamento (gestionale e app). Se serve rispondere chiede allo smistatore, con la bozza; lo smistatore risponde e la risposta eredita i campi.
- Ricevute di accettazione e consegna come stato della PEC e come albero sotto la PEC.
- Le PEC (e le risposte) vanno in conservazione sostitutiva in IX con l'id del gestionale, per cercare nel gestionale e recuperare in IX.
- Niente PEC né allegati salvati su Hostinger.

## Scelte
- **Spazio**: la casella del gestore è la fonte. Il programma la legge in IMAP (lettura, senza cancellare né segnare come letta: Outlook continua a funzionare) e salva solo la scheda: busta, testo trascritto, elenco degli allegati con impronta SHA-256, posizione nella casella (cartella, UIDVALIDITY, UID, Message-ID). Circa 5–10 KB a PEC. Gli allegati si leggono dalla casella quando si aprono (copia temporanea di 15 minuti per aprirne più di uno). Quando la casella sarà svuotata, i messaggi conservati si recupereranno da IX.
- **Invio**: SMTP del gestore e copia nella cartella «Inviata» in IMAP, così la vede anche Outlook. Le PEC inviate da Outlook sono lette dalla cartella «Inviata» e vanno smistate.
- **Ricevute**: agganciate con `X-Riferimento-Message-ID`; la consegna si calcola dalle ricevute (accettata, consegnata, in parte, mancata, non accettata). Le PEC dei corrispondenti che rispondono a una nostra si collegano da sole (`In-Reply-To`).
- **Registro**: numero progressivo per anno e verso (E/U), assegnato allo smistamento (entrata: così la posta ordinaria o la pubblicità si scartano senza numero) e all'invio (uscita).
- **Collegamenti**: una tabella unica (`pec_collegamenti`: tipo + id), non una colonna per tipo: più collegamenti dello stesso tipo, tipi nuovi senza cambiare il database, ricerca per indice.
- **Proposte senza intelligenza artificiale**: mittente riconosciuto in fornitori e committenti (PEC o email), codici di ODL, attuativi e accordi quadro nell'oggetto, ufficio e persone dell'ultima PEC dello stesso mittente; nelle risposte tutto dalla PEC originale.
- **Ricerca**: indice FULLTEXT su oggetto, testo, mittente e destinatari; per collegamento; per numero di registro.
- **Lettura della casella**: ogni 5 minuti mentre qualcuno usa il gestionale (dopo la risposta della campanella, senza attese), subito con «Leggi la casella».
- **Conservazione**: entrata smistata → «da conservare»; uscita → «da conservare» con l'esito della consegna (o dopo 24 ore con la sola accettazione, se il destinatario non è PEC), così il pacchetto contiene messaggio e ricevute.
- **Tracciabilità**: `pec_eventi` registra smistamento, letture, apertura degli allegati, riscontri, richieste e risposte.

## Conservazione in IX (Able Tech) — da fare con le loro API
Da chiedere ad Able Tech:
1. documentazione delle Web API di IX-CE, credenziali e ambiente di prova;
2. una classe documentale «PEC» con i nostri metadati: id del gestionale (ricercabile), numero e data di registro, verso (E/U), mittente, destinatari, oggetto, impronta, collegamenti (tipo e codice), ufficio;
3. conferma che il file .eml del gestore (firmato S/MIME) basta come firma, altrimenti firma remota del pacchetto;
4. API per scaricare e cercare per identificativo (per aprire gli allegati quando la casella sarà svuotata);
5. tempi di chiusura dei pacchetti ed esito restituito (per mostrare «Conservata» solo a conservazione avvenuta).

Invio previsto: per ogni PEC «da conservare» il server legge dalla casella il file .eml completo (busta del gestore con postacert.eml, daticert.xml e firma; per l'uscita anche le ricevute) e lo passa a IX in streaming con i metadati (Allegato 5 delle Linee guida AgID: tipologia di flusso, tipo registro, numero e data di registrazione, soggetti, oggetto, impronta) e i nostri campi; IX restituisce il suo identificativo, salvato in `pec_messaggi.cons_id`.
