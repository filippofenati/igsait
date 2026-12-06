<?php
/**
 * Fatture ai clienti del Facility (v216): documenti FT del motore, uno per cliente di fatturazione,
 * - dalle rate dei canoni (Contabilità → Rate da fatturare): una riga per rata; la rata fatturata (rate_fatturazione) punta alla riga della fattura;
 * - dagli extra (rapportini fatturabili), sempre in una fattura a parte: una riga per richiesta extra (valore delle righe rendicontate o importo
 *   della richiesta, meno quanto già fatturato); i rapportini puntano alla riga e diventano «fatturati».
 * La fattura è un documento interno con il suo numero; il numero fiscale lo darà Project (rilascio della consegna a Project).
 * Prima: numero e data della fattura scritti a mano su rate e rapportini (colonne tolte, i dati sono diventati fatture).
 */
declare(strict_types=1);

/** Tipo FT dell'azienda (creato se manca, come nel motore dello stradale). */
function ft_tipo(int $az): array
{
    db()->prepare("INSERT IGNORE INTO md_tipi (azienda_id, codice, nome, ciclo, intestatario, causali, valorizzato, evadibile_da, ordine, destinazione) VALUES (?, 'FT', 'Fattura a cliente', 'attivo', 'cliente', '', 1, 'OC,DDT,SAL', 30, '')")->execute([$az]);
    return md_tipo($az, 'FT');
}
/** Divisione Facility dell'azienda (per la testata delle fatture). */
function ft_div_facility(int $az): ?int { $x = db()->query("SELECT id FROM divisioni WHERE azienda_id = $az AND codice = 'facility' ORDER BY id LIMIT 1")->fetchColumn(); return $x ? (int)$x : null; }
/** Crea la fattura FT confermata con le righe; ritorna [id testata, id delle righe nell'ordine]. */
function ft_crea(int $az, int $cliente, string $data, array $R, string $note, string $chi, string $riferimento = ''): array
{
    ft_tipo($az);
    $id = md_crea($az, 'FT', ['data' => $data, 'cliente_id' => $cliente, 'note' => $note, 'riferimento' => $riferimento, 'stato' => 'bozza'], $R, $chi);
    db()->prepare('UPDATE md_teste SET divisione_id = ? WHERE id = ?')->execute([ft_div_facility($az), $id]);
    md_conferma($id, $chi, true);
    return [$id, array_map('intval', db()->query("SELECT id FROM md_righe WHERE testa_id = $id ORDER BY ordine")->fetchAll(PDO::FETCH_COLUMN))];
}
/** Toglie una riga dalla fattura (annullo della rata o dell'extra); se la fattura resta vuota la elimina. */
function ft_togli_riga(int $riga): void
{
    $t = (int)db()->query("SELECT testa_id FROM md_righe WHERE id = $riga")->fetchColumn(); if (!$t) return;
    db()->exec("DELETE FROM md_righe WHERE id = $riga");
    if (!(int)db()->query("SELECT COUNT(*) FROM md_righe WHERE testa_id = $t")->fetchColumn()) db()->exec("DELETE FROM md_teste WHERE id = $t"); else md_totale($t);
}
/** Valore della richiesta extra: righe rendicontate (quantità × prezzo) oppure importo della richiesta. */
function ext_valore(int $ric): ?float
{
    $v = db()->query("SELECT SUM(quantita * prezzo) FROM richiesta_righe WHERE richiesta_id = $ric AND prezzo IS NOT NULL")->fetchColumn();
    if ($v !== null && $v !== false) return round((float)$v, 2);
    $i = db()->query("SELECT importo FROM richieste_extra WHERE id = $ric")->fetchColumn();
    return $i === null || $i === false ? null : (float)$i;
}
/** Già fatturato della richiesta extra (righe di fattura collegate ai suoi rapportini). */
function ext_fatturato(int $ric): float
{
    return (float)db()->query("SELECT COALESCE(SUM(x.importo), 0) FROM md_righe x WHERE x.id IN (SELECT DISTINCT p.md_riga_id FROM rapportini p WHERE p.richiesta_id = $ric AND p.md_riga_id IS NOT NULL)")->fetchColumn();
}

/** v216 (schema 137): collegamenti alle righe di fattura, fatture dai numeri scritti a mano, colonne tolte. */
function fatture_tabelle(PDO $pdo, string $T): void
{
    $fk = fn(string $t, string $n) => (bool)$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND CONSTRAINT_NAME = '$n'")->fetchColumn();
    if (!colonna_esiste('rate_fatturazione', 'md_riga_id')) $pdo->exec('ALTER TABLE rate_fatturazione ADD md_riga_id INT NULL, ADD UNIQUE KEY uk_rata_riga (md_riga_id), ADD CONSTRAINT fk_rata_riga FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE CASCADE');
    if (!colonna_esiste('rapportini', 'md_riga_id')) $pdo->exec('ALTER TABLE rapportini ADD md_riga_id INT NULL, ADD KEY k_rap_riga (md_riga_id), ADD CONSTRAINT fk_rap_riga FOREIGN KEY (md_riga_id) REFERENCES md_righe(id) ON DELETE SET NULL');
    $arch = [];
    // rate con numero di fattura → fatture (una per azienda, cliente, numero e data)
    if (colonna_esiste('rate_fatturazione', 'numero_fattura')) {
        $L = $pdo->query('SELECT r.*, k.nome kn FROM rate_fatturazione r LEFT JOIN v_cantieri_facility k ON k.id = r.cantiere_id WHERE r.md_riga_id IS NULL ORDER BY r.azienda_id, r.cliente_fatt_id, r.numero_fattura, r.data_fattura, r.id')->fetchAll(); $arch['rate_fatturazione'] = $L;
        $G = []; foreach ($L as $r) $G[$r['azienda_id'] . '|' . $r['cliente_fatt_id'] . '|' . $r['numero_fattura'] . '|' . $r['data_fattura']][] = $r;
        foreach ($G as $E) { $r0 = $E[0]; if (!$r0['azienda_id'] || !$r0['cliente_fatt_id']) continue;
            $R = array_map(fn($r) => ['descrizione' => mb_substr('Canone ' . ($r['kn'] ?? '') . ' · ' . date('d/m/Y', strtotime($r['periodo_dal'])) . '–' . date('d/m/Y', strtotime($r['periodo_al'])), 0, 255), 'um' => '', 'quantita' => 1,
                'prezzo' => (float)$r['importo'], 'cantiere_id' => $r['cantiere_id'], 'data_inizio' => $r['periodo_dal'], 'data_fine' => $r['periodo_al'], 'note' => ''], $E);
            [, $ids] = ft_crea((int)$r0['azienda_id'], (int)$r0['cliente_fatt_id'], $r0['data_fattura'] ?: substr((string)$r0['creato'], 0, 10), $R, 'Fattura registrata sulle rate prima della v216', $r0['creato_da'] ?: 'aggiornamento', (string)$r0['numero_fattura']);
            foreach ($E as $i => $r) $pdo->exec("UPDATE rate_fatturazione SET md_riga_id = {$ids[$i]} WHERE id = {$r['id']}"); }
        $pdo->exec('DELETE FROM rate_fatturazione WHERE md_riga_id IS NULL');
        $pdo->exec('ALTER TABLE rate_fatturazione DROP COLUMN numero_fattura, DROP COLUMN data_fattura, DROP COLUMN importo');
    }
    // rapportini fatturati → fatture extra (una per azienda, cliente, numero e data; una riga per richiesta)
    if (colonna_esiste('rapportini', 'riferimento_fattura')) {
        $L = $pdo->query("SELECT p.*, h.azienda_id, h.stato, COALESCE(q.cliente_fatt_id, k.cliente_fatt_id, k.cliente_id, qh.cliente_id) cli, qh.cantiere_id, qh.anno qa, qh.numero qn, qh.oggetto FROM rapportini p JOIN md_teste h ON h.id = p.testa_id
            JOIN richieste_extra q ON q.id = p.richiesta_id JOIN md_teste qh ON qh.id = q.testa_id LEFT JOIN cantieri k ON k.id = qh.cantiere_id WHERE h.stato = 'fatturato' AND p.md_riga_id IS NULL ORDER BY h.azienda_id, p.riferimento_fattura, p.id")->fetchAll(); $arch['rapportini'] = $L;
        $G = []; foreach ($L as $p) $G[$p['azienda_id'] . '|' . $p['cli'] . '|' . $p['riferimento_fattura'] . '|' . $p['data_fattura']][] = $p;
        foreach ($G as $E) { $p0 = $E[0]; $cli = (int)$p0['cli']; if (!$cli) continue;
            $Q = []; foreach ($E as $p) $Q[(int)$p['richiesta_id']][] = $p;
            $R = []; foreach ($Q as $q => $P) $R[] = ['descrizione' => mb_substr("Richiesta extra {$P[0]['qa']}/{$P[0]['qn']} · " . $P[0]['oggetto'], 0, 255), 'um' => '', 'quantita' => 1, 'prezzo' => ext_valore($q) ?? 0, 'cantiere_id' => $P[0]['cantiere_id'], 'note' => ''];
            [, $ids] = ft_crea((int)$p0['azienda_id'], $cli, $p0['data_fattura'] ?: substr((string)($p0['fatturato_il'] ?: gmdate('Y-m-d')), 0, 10), $R, 'Fattura extra registrata sui rapportini prima della v216', $p0['fatturato_da'] ?: 'aggiornamento', (string)$p0['riferimento_fattura']);
            $i = 0; foreach ($Q as $q => $P) { foreach ($P as $p) $pdo->exec("UPDATE rapportini SET md_riga_id = {$ids[$i]} WHERE id = {$p['id']}"); $i++; } }
        $pdo->exec('ALTER TABLE rapportini DROP COLUMN riferimento_fattura, DROP COLUMN data_fattura, DROP COLUMN fatturato_il, DROP COLUMN fatturato_da');
        riorg_vista_genere($pdo, 'rapportino');   // la vista v_rapportini segue le colonne
    }
    if ($arch) {
        $dir = cartella_allegati() . '/archivio'; @mkdir($dir, 0750, true); if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\n");
        if (file_put_contents("$dir/fatture_facility_v216.json", json_encode($arch, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Copia di rate e rapportini non riuscita: aggiornamento annullato.');
        require_once __DIR__ . '/backup_cifra.php'; try { backup_cifra_file("$dir/fatture_facility_v216.json"); } catch (Throwable $e) { }
    }
}
/** Rate fatturate con la riga e la fattura (importo dalla riga della fattura). */
const RATA_SQL = "SELECT r.*, x.importo, h.id fid, h.anno fa, h.numero fn, h.riferimento frif, h.data fdata FROM rate_fatturazione r JOIN md_righe x ON x.id = r.md_riga_id JOIN md_teste h ON h.id = x.testa_id";
function rata_fattura_txt(array $f): string { return 'FT ' . $f['fa'] . '/' . $f['fn'] . ($f['frif'] !== '' ? ' · n. ' . $f['frif'] : '') . ' del ' . date('d/m/Y', strtotime($f['fdata'])); }
