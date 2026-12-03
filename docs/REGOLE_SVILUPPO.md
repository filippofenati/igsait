# Regole fisse di sviluppo e di stile

Indicazioni di Filippo (03/12/2026) da applicare **a tutti gli sviluppi**, presenti e futuri. Chi sviluppa le verifica prima di ogni rilascio.

## 1. Testi: niente tutto maiuscolo
- Nei campi di testo è vietato scrivere tutto in maiuscolo: maiuscola solo sulla prima parola (e dopo il punto).
- Nel programma: alla modifica di un campo di testo, il testo tutto maiuscolo viene convertito (`frase()` in assets/app.js, con avviso).
- Restano come scritti: codici, sigle, targhe, codice fiscale, partita IVA, email, numeri (campi con nome di codice, `data-maiusc`, `text-transform:uppercase`), le parole con cifre (A14) e le sigle di 2-3 lettere (SRL, SPA).
- Le etichette, i titoli e i messaggi del programma seguono la stessa regola.
- I dati già salvati non si convertono senza l'OK di Filippo (le anagrafiche non si toccano).

## 2. Leggibilità degli elenchi
- Nelle tabelle con molte righe, righe e colonne alternate leggermente evidenziate (CSS comune per `table.simple` e `table.list`; `table.nostripe` per escluderle), senza coprire i colori di stato.
- Intestazioni delle tabelle lunghe fisse in alto quando si scorre.

## 3. Pulsanti all'inizio e alla fine
- I pulsanti del modulo (Salva, Torna all'elenco, Annulla…) devono essere disponibili sia in cima sia in fondo alla pagina.
- Nel programma: per i moduli lunghi (8 campi o più) i pulsanti finali vengono ripetuti in cima (`azioniDoppie()` in assets/app.js; le copie premono gli originali, i pulsanti di eliminazione restano solo in fondo). Le pagine nuove mettono comunque «← Torna all'elenco» in alto.

## Regole già in uso
- Resoconto di ogni rilascio in docs/RESOCONTI.md (il più recente in alto), dettagli tecnici in docs/SVILUPPI.md, schema in docs/RIORGANIZZAZIONE_DB.md e docs/DATABASE.md.
- Le migrazioni non distruggono dati; le anagrafiche non si toccano senza OK; credenziali e chiavi solo nelle impostazioni del programma (cifrate), mai nel codice o su GitHub.
- Le funzioni e le visibilità restano diverse tra divisioni e aziende: si uniforma la base dati, non il funzionamento.
- Ogni funzione si prova (test end-to-end) prima della pubblicazione, ripristinando poi i dati locali.
