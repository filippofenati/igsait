<?php
/**
 * v331 (schema 201): analitica e ore di Project per l'avvio (gennaio–ottobre 2026, Strade).
 * Fase 1: copia dalla cartella di Project dei movimenti di analitica (canteste, canrighe) e delle ore di persone e mezzi
 * (manmov, mezmov, registrazioni dell'app cell_manmov, cell_mezmov), solo i campi che servono e solo le registrazioni dal 2025
 * (una riga registrata nel 2025 può avere competenza 2026; il 2025 servirà anche per i confronti con l'anno prima).
 * L'importazione nel gestionale (tabelle di frontiera, mensilizzazione, prestazioni) arriva dopo aver visto i dati copiati.
 */
if (!defined('PREVISTO')) exit;

const AP_DAL = '2025-01-01';
const AP_PRJ = [
    'canteste' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_PNOTA', 'ID_DOC', 'ID_RATEO', 'CODCAU', 'DATAREG', 'SEGNO', 'IMPORTOTOT', 'MOVTYPE', 'ID_MAN', 'ID_MEZ', 'TIPOANA', 'ID_PNOTAR', 'ID_DOCR'],
        'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'canrighe' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_TESTA', 'CODCAU', 'CODVDS', 'CODCDC', 'CODCOM', 'CODMAG', 'DATAREG', 'DATACOMP', 'DATACOMF', 'SEGNO', 'IMPORTO', 'QUANTITA',
        'IDPARENT', 'CDCFROM', 'CODART', 'ID_RIGADOC', 'ID_CANPN', 'U_DATACOMF', 'U_QUANTITA'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'manmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'CODVDS', 'DIPENDENTE', 'COSTO', 'ORE', 'COSTORARIO', 'IMPORTO', 'SEGNO', 'QUALIFICA', 'CAUANA', 'ID_MEZ', 'MEZZO',
        'TIPOLAV', 'CORMEZ', 'IMPMEZ', 'OREMEZ'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'mezmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'CODVDS', 'MEZZO', 'TIPO', 'QUANTITA', 'COSTORARIO', 'IMPORTO', 'SEGNO', 'CAUANA', 'DATACOMP', 'DATACOMF', 'ORE', 'KM',
        'ID_DOC', 'CANTPROV', 'ID_PN', 'ID_MAN'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'cell_manmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'DIPENDENTE', 'COSTO', 'ORE', 'MEZZO', 'TIPOLAV', 'OREMEZ', 'ID_MANMOV', 'ID_MEZMOV', 'ID_MANMOV2', 'APPROVATO', 'KM',
        'INIZIOH', 'INIZIOM', 'FINEH', 'FINEM', 'U_IDMEZ2'], 'filtro' => [['DATAREG', 'da', AP_DAL]]],
    'cell_mezmov' => ['min' => '1.5.1', 'campi' => ['ID', 'DATAREG', 'CODCDC', 'MEZZO', 'TIPO', 'QUANTITA', 'ORE', 'KM', 'DIPENDENTE', 'COSTODIP', 'OREDIP', 'ID_MANMOV', 'ID_MEZMOV', 'APPROVATO', 'U_IDMEZ2'],
        'filtro' => [['DATAREG', 'da', AP_DAL]]],
];

/** Schema 201: le tabelle sopra entrano nella copia di Project (chiave ID). */
function ap_201(PDO $pdo): void
{
    $pdo->exec("UPDATE prj_sync_tab SET attiva = 1, chiave = 'ID', note = 'v331: analitica e ore di Project per l\\'avvio (registrazioni dal 2025)' WHERE tabella IN ('" . implode("', '", array_keys(AP_PRJ)) . "')");
}
