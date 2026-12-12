<?php
/**
 * Lavori pianificati (da riga di comando): promemoria degli eventi del calendario personale (7, 3 e 1 giorno prima)
 * e scaricamento dei viaggi dei mezzi dal GPS Record (se il collegamento è attivo); controlli del collegamento Project (giri mancati, interrotti, agente assente).
 * Su Hostinger: hPanel → Avanzate → Cron Job, ogni ora:  /usr/bin/php /home/<utente>/public_html/lib/cron.php
 * Senza cron i promemoria partono comunque, al massimo una volta l'ora, quando qualcuno usa il programma.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Solo da riga di comando.\n"); }
define('PREVISTO', 1);
require __DIR__ . '/core.php';
aggiorna_schema();
echo json_encode(['ora' => gmdate('c'), 'promemoria' => ev_promemoria(true), 'record' => rec_automatico(true), 'statiDipendenti' => str_dip_stati_giro(), 'project' => prj_controlli(), 'contratti' => flu_promemoria(true), 'formazione' => fi_assegna_tutte(), 'officina' => function_exists('off_solleciti') ? off_solleciti() : [], 'portali' => function_exists('por_giro') ? por_giro() : []], JSON_UNESCAPED_UNICODE), "\n";
