# Strumenti Excel e di supporto IGSA

Strumenti nati prima e accanto al gestionale web IgsaFacility (la cartella principale di questo repository).

| Cartella | Contenuto |
|---|---|
| `previsto-excel/` | `PrevistiConsuntivi.xlsm` e il modulo VBA `ModPrevisto.bas` (**Genera previsto**): trasforma il mese teorico di 28 giorni (1 = lunedì) delle righe P (budget) e A (assunzioni) del foglio DB nel calendario reale del mese scelto, con le regole dei festivi. È la logica poi portata nel gestionale web (rilevazione ore). |
| `project-analitica/` | `copia_tabelle_analitica.bat`: copia (senza modificarli) i file .DBF della contabilità analitica di Project Edilizia, per importarli nel gestionale. |
| `esempi/` | File di esempio per le importazioni: costi orari ed export delle ore per le paghe. |
