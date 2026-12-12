# Regole fisse di sviluppo e di stile

Indicazioni di Filippo (03/12/2026) da applicare **a tutti gli sviluppi**, presenti e futuri. Chi sviluppa le verifica prima di ogni rilascio. Lo stile completo (testi, numeri, colori, tabelle, moduli, telefono) è in **[STILE_IGSA.md](STILE_IGSA.md)**.

## 1. Testi: niente tutto maiuscolo
- Nei campi di testo è vietato scrivere tutto in maiuscolo: maiuscola solo sulla prima parola (e dopo il punto).
- Nel programma: alla modifica di un campo di testo, il testo tutto maiuscolo viene convertito (`frase()` in assets/app.js, con avviso).
- Restano come scritti: codici, sigle, targhe, codice fiscale, partita IVA, email, numeri (campi con nome di codice, `data-maiusc`, `text-transform:uppercase`), le parole con cifre (A14) e le sigle di 2-3 lettere (SRL, SPA).
- Le etichette, i titoli e i messaggi del programma seguono la stessa regola.
- I dati già salvati sono stati convertiti nella v156 con l'OK di Filippo (valori di prima in `conv_maiuscole`); nomi di persona con l'iniziale maiuscola per parola, ragioni sociali e prodotti con le sigle.

## 2. Leggibilità degli elenchi
- Nelle tabelle con molte righe, righe e colonne alternate leggermente evidenziate (CSS comune per `table.simple` e `table.list`; `table.nostripe` per escluderle), senza coprire i colori di stato.
- Intestazioni delle tabelle fisse in alto quando si scorre; barra di caricamento in alto; messaggio chiaro per gli elenchi vuoti.

## 3. Pulsanti all'inizio e alla fine
- I pulsanti del modulo (Salva, Torna all'elenco, Annulla…) devono essere disponibili sia in cima sia in fondo alla pagina.
- Nel programma: per i moduli lunghi (8 campi o più) i pulsanti finali vengono ripetuti in cima (`azioniDoppie()` in assets/app.js; le copie premono gli originali, i pulsanti di eliminazione restano solo in fondo). Le pagine nuove mettono comunque «← Torna all'elenco» in alto.

## 4. Altre regole approvate (03/12/2026)
- Date gg/mm/aaaa e importi 1.234,56 €.
- Campi obbligatori con l'asterisco (automatico per i campi `required`).
- Avviso per le modifiche non salvate quando si cambia funzione o si chiude la pagina.
- Conferma di ogni eliminazione con il nome di cosa si elimina.
- Funzioni di cantiere usabili dal telefono.

## Regole già in uso
- Resoconto di ogni rilascio in docs/RESOCONTI.md (il più recente in alto), dettagli tecnici in docs/SVILUPPI.md, schema in docs/RIORGANIZZAZIONE_DB.md e docs/DATABASE.md.
- Le migrazioni non distruggono dati; le anagrafiche non si toccano senza OK; credenziali e chiavi solo nelle impostazioni del programma (cifrate), mai nel codice o su GitHub.
- Le funzioni e le visibilità restano diverse tra divisioni e aziende: si uniforma la base dati, non il funzionamento.
- Ogni funzione si prova (test end-to-end) prima della pubblicazione, ripristinando poi i dati locali.
- I documenti di analisi scritti in Claude Docs si copiano in docs/progetti a ogni modifica, con la revisione del documento nell'indice docs/progetti/README.md.
- Moduli nuovi: ogni numero, elenco o scelta che può cambiare è un parametro (valore generale ed eventuale valore per sede); restano nel codice solo le regole di integrità, il significato delle fasi, i calcoli e le regole di sicurezza.
