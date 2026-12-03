# Stile IGSA

Lo stile del programma IGSA (igsait.com): aspetto, testi e comportamento comuni a tutte le funzioni, divisioni e aziende. È una **regola fissa**, approvata da Filippo il 03/12/2026: ogni nuovo sviluppo la rispetta e ogni rilascio la verifica (vedi anche [REGOLE_SVILUPPO.md](REGOLE_SVILUPPO.md)).

## 1. Testi
- **Mai tutto maiuscolo.** Maiuscola solo sulla prima parola (e dopo il punto): «Manutenzione ordinaria del mezzo».
- **Nomi di persona:** iniziale maiuscola per ogni parola («Rossi Gian Marco», «D'Angelo»).
- **Ragioni sociali, marche e modelli:** iniziale maiuscola per parola, parole minori in minuscolo («Autostrade per l'Italia S.P.A.», «Decespugliatore EFCO OM BCF550»).
- **Restano come sono:** codici, sigle (fino a 3 lettere e quelle note: ANAS, IGSA, ENEL, SNAM, ASPI, EFCO), targhe, codice fiscale, partita IVA, IBAN, email, parole con cifre (A14, BCF550).
- Il programma applica la regola da solo quando si scrive un testo tutto maiuscolo (`frase()`, `nomeProprio()`, `ragione()` in assets/app.js; `maiusc_frase()`, `maiusc_nome()`, `maiusc_ragione()` in lib/core.php). Un campo si esclude con `data-maiusc`.
- Etichette, titoli, pulsanti e messaggi: in italiano, frasi brevi, maiuscola solo all'inizio; i messaggi dicono cosa è successo e cosa fare («Documento salvato: ora puoi allegare i file.»).
- I testi già salvati tutti in maiuscolo sono stati convertiti nella v156 (dipendenti, committenti e clienti, fornitori, mezzi, attrezzature); i valori di prima sono nella tabella `conv_maiuscole` e si possono ripristinare.

## 2. Numeri e date
- Date sempre **gg/mm/aaaa** (`itDate`), data e ora «gg/mm/aa, hh:mm» (`itDateTime`); nei campi data il calendario del browser in italiano.
- Importi con la virgola decimale e il punto delle migliaia: **1.234,56 €**; quantità e ore con la virgola (`fmtQ`); allineati a destra nelle tabelle (`td.num`).
- Percentuali con il simbolo: 12,5 %.

## 3. Colori e caratteri
| Uso | Variabile | Chiaro | Scuro |
|---|---|---|---|
| Sfondo pagina | `--bg` | #f3f5f6 | #0f171b |
| Superfici (schede, tabelle) | `--surface` | #ffffff | #16222a |
| Testo | `--ink` | #16232b | #e4ecef |
| Testo secondario | `--muted` | #5d6b73 | #93a4ad |
| Linee | `--line` | #d9e0e4 | #2a3a43 |
| Colore IGSA (pulsanti principali, link, evidenze) | `--accent` | #0f4c5c | #5fb3c6 |
| Barra in alto | `--head` | #14313b | #0b2129 |
| Errore / scaduto | `--bad` / `--bad-soft` | #b3261e / #fde3e1 | |
| Corretto / valido | `--ok` / `--ok-soft` | #1d6b3f / #dff1e6 | |

- Stati delle scadenze: rosso = scaduto, arancio = entro 60 giorni, verde = valido, blu = da fare.
- Carattere: IBM Plex Sans (testi), IBM Plex Sans Condensed (griglie numeriche). Tema chiaro e scuro automatici.
- Si usano solo le variabili: niente colori nuovi scritti a mano, salvo gli stati sopra.

## 4. Elenchi e tabelle
- Righe e colonne alternate leggermente evidenziate (`table.simple`, `table.list`; `table.nostripe` per escludere), senza coprire i colori di stato.
- Intestazioni fisse in alto quando si scorre.
- Clic sulla riga per aprire la scheda (`tr.click`); filtri sopra l'elenco, con il conteggio «N di M».
- Elenco vuoto: messaggio chiaro («Nessun documento.», «Nessun risultato.»); durante il caricamento la barra sottile in alto (dopo 0,3 secondi).
- Esportazione in Excel dove serve lavorare i dati.

## 5. Schede e moduli
- In alto il titolo e «← Torna all'elenco»; i pulsanti del modulo (**Salva**, Annulla, Torna all'elenco) **sia in cima sia in fondo** (nei moduli lunghi il programma li ripete in cima da solo, `azioniDoppie()`); **Elimina** solo in fondo, rosso.
- Campi obbligatori con l'**asterisco rosso** (automatico per i campi `required`); il messaggio di errore indica il campo.
- **Modifiche non salvate:** se si cambia funzione o si chiude la pagina con un modulo modificato e non salvato, il programma chiede conferma.
- **Eliminazioni:** sempre con la conferma che dice cosa si elimina («Eliminare il documento con i suoi file?»); i dati collegati non si eliminano (si disattiva o si segna cessato).
- Sotto la scheda «Ultima modifica gg/mm/aa, hh:mm utente».
- Documenti e allegati con la stessa organizzazione ovunque: tipo → documento attuale → storico, file sotto il documento.

## 6. Telefono e tablet
- Le funzioni di cantiere (la mia giornata, timbratura, prestazione, anomalie, schede di sicurezza) devono funzionare dal telefono: un campo per riga, pulsanti grandi, niente tabelle larghe.
- Le altre pagine restano usabili dal tablet (tabelle con scorrimento orizzontale).

## 7. Verifica prima di ogni rilascio
- Testi senza tutto maiuscolo; date e importi nel formato italiano.
- Pulsanti in cima e in fondo, asterischi, conferme di eliminazione, messaggi per elenchi vuoti.
- Righe alternate e colori di stato leggibili, in chiaro e in scuro.
- Prova dal telefono per le funzioni di cantiere.
