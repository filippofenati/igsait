<?php
/**
 * v258: migrazione della contabilità da Project a Odoo (prova).
 * Passo 1 — tabelle di corrispondenza Project → Odoo, proposte dal programma con regole fisse (non intelligenza artificiale) e confermate dall'amministrazione:
 *   piano dei conti (in Odoo si tengono i codici e le descrizioni di Project; dal mastro il tipo di conto di Odoo), codici IVA (imposte di vendita e d'acquisto),
 *   registri IVA (giornali) e pagamenti (termini di pagamento).
 * Le proposte si calcolano ogni volta dalla copia di Project (prj_rec) e dalle imposte del database Odoo della migrazione: si salva solo la decisione dell'amministrazione
 *   (odoo_mig_mappa), nessuna copia dei dati. Su Odoo in questo passo si legge soltanto.
 * Database Odoo della migrazione: impostazioni odoo_mig_url / odoo_mig_db (di prova), separato dal collegamento normale (odoo_url / odoo_db).
 */
if (!defined('PREVISTO')) exit;

const OM_TIPI = ['conto' => 'Piano dei conti', 'iva' => 'Codici IVA', 'registro' => 'Registri IVA', 'pagamento' => 'Pagamenti', 'soggetto' => 'Clienti e fornitori'];
/** v258 (fase 2): archivi di Project per la migrazione, mandati dall'agente 1.5.1 solo con i campi e le righe che servono (prima nota dal 2026, scadenze tutte). */
const OM_DAL = '2026-01-01';
const OM_PRJ = [
    'teste' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_DOC', 'ESERCIZIO', 'NUMMOV', 'DATAREG', 'DATACOMP', 'DATACOMIVA', 'DATARIF', 'NUMRIF', 'TIPODOC', 'PROTOCOLLO', 'DESCRIZION', 'CAUSALE', 'TIPOCAU',
        'CODREGIVA', 'CODPAG', 'CODICECF', 'IMPORTOLIT', 'IMPONIBILE', 'TOTIVA', 'TOTINDED', 'PROVVISOR', 'CANTIERE', 'ID_FE', 'CODVALUTA'], 'filtro' => [['DATAREG', 'da', OM_DAL]]],
    'righe' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_TESTA', 'NUMRIGA', 'TIPORIGA', 'CODCONTO', 'CODICECF', 'DAREFLAG', 'IMPORTOLIT', 'CODREG', 'PARTANNO', 'PARTNUM', 'IDSCAD', 'CODIVA',
        'IMPONIBILE', 'SOLOIVA', 'CAUSALE', 'TIPOCAU', 'DATAREG', 'ESREG', 'DATACOMP', 'DATACOMIVA', 'PROVVISOR', 'CANTIERE'], 'filtro' => [['DATAREG', 'da', OM_DAL]]],
    'scadenze' => ['min' => '1.5.1', 'campi' => ['ID', 'ID_PNOTA', 'ID_RIGAPN', 'CODPAG', 'DATAFATT', 'NUMFATT', 'DATASCAD', 'CODCF', 'TIPO', 'PAGATO', 'GIAPAGATA', 'INSOLUTO', 'IMPEFF', 'IMPTOTFATT',
        'IMPORTOPAG', 'DATAPAG', 'PARTANNO', 'PARTNUM', 'CODBANCA', 'CANTIERE'], 'filtro' => []]];
const OM_TIPI_CONTO = ['asset_receivable' => 'Crediti v/clienti (partitario)', 'asset_cash' => 'Banca e cassa', 'asset_current' => 'Attivo circolante', 'asset_non_current' => 'Immobilizzazioni (non correnti)',
    'asset_prepayments' => 'Ratei e risconti attivi', 'asset_fixed' => 'Immobilizzazioni materiali', 'liability_payable' => 'Debiti v/fornitori (partitario)', 'liability_credit_card' => 'Carta di credito',
    'liability_current' => 'Passività correnti', 'liability_non_current' => 'Passività non correnti', 'equity' => 'Patrimonio netto', 'equity_unaffected' => 'Utile dell\'esercizio in corso',
    'equity_retained' => 'Utili portati a nuovo', 'income' => 'Ricavi', 'income_other' => 'Altri ricavi e proventi', 'expense' => 'Costi', 'expense_other' => 'Altri costi e oneri',
    'expense_depreciation' => 'Ammortamenti', 'expense_direct_cost' => 'Costo del venduto', 'off_balance' => 'Conti d\'ordine (fuori bilancio)'];

function om_tabelle(PDO $pdo, string $T): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS odoo_mig_mappa (azienda_id INT NOT NULL, tipo VARCHAR(12) NOT NULL, codice VARCHAR(30) NOT NULL, decisione TEXT NULL, stato VARCHAR(12) NOT NULL DEFAULT 'confermata',
        nota VARCHAR(500) NOT NULL DEFAULT '', aggiornato DATETIME NOT NULL, aggiornato_da VARCHAR(120) NOT NULL DEFAULT '', PRIMARY KEY (azienda_id, tipo, codice),
        CONSTRAINT fk_om_az FOREIGN KEY (azienda_id) REFERENCES aziende(id) ON DELETE CASCADE, CONSTRAINT ck_om_tipo CHECK (tipo IN ('conto', 'iva', 'registro', 'pagamento', 'soggetto')),
        CONSTRAINT ck_om_stato CHECK (stato IN ('confermata', 'da_decidere'))) $T");
}
/** v258 fase 2 (schema 167): clienti e fornitori nelle decisioni; prima nota 2026 e scadenze di Project nella copia (agente 1.5.1). */
function om_167(PDO $pdo): void
{
    if (tabella_esiste('odoo_mig_mappa')) { try { $pdo->exec('ALTER TABLE odoo_mig_mappa DROP CONSTRAINT ck_om_tipo'); } catch (Throwable $e) {}
        $pdo->exec("ALTER TABLE odoo_mig_mappa ADD CONSTRAINT ck_om_tipo CHECK (tipo IN ('conto', 'iva', 'registro', 'pagamento', 'soggetto'))"); }
    $pdo->exec("UPDATE prj_sync_tab SET attiva = 1, chiave = 'ID' WHERE tabella IN ('teste', 'righe', 'scadenze')");
}
/** Database Odoo della migrazione (di prova): le chiamate di questo file vanno lì. */
function om_odoo(): array
{
    $u = rtrim(impostazione('odoo_mig_url', ''), '/'); if ($u === '') throw new RuntimeException('Indica prima il database Odoo della migrazione (di prova).');
    $GLOBALS['ODOO_ALT'] = ['url' => $u, 'db' => impostazione('odoo_mig_db', '') ?: strtolower(preg_replace('#^https://([a-z0-9\-]+)\..*$#i', '$1', $u))];
    return $GLOBALS['ODOO_ALT'];
}
function om_righe(string $tab): array
{
    $st = db()->prepare("SELECT dati FROM prj_rec WHERE tabella = ? AND eliminato IS NULL"); $st->execute([$tab]);
    return array_map(fn($r) => json_decode($r['dati'], true) ?: [], $st->fetchAll());
}
/** Livello del conto di Project (codice a 11 cifre: gruppo, sezione, mastro, sottomastro, conto). 5 = conto movimentabile. */
function om_livello(string $c): int { return substr($c, 8) !== '000' ? 5 : (substr($c, 6, 2) !== '00' ? 4 : (substr($c, 4, 2) !== '00' ? 3 : (substr($c, 2, 2) !== '00' ? 2 : 1))); }

/* ---------- piano dei conti ---------- */
function om_tipo_conto(array $d): array
{
    $c = (string)$d['CODICE']; $m = substr($c, 0, 6); $s = substr($c, 0, 4); $ds = mb_strtolower((string)$d['DESCRIZION']); $t = (string)($d['TIPOCONTO'] ?? '');
    if ($t === 'C') return ['asset_receivable', 'conto clienti di Project (partitario per cliente)', 0];
    if ($t === 'F') return ['liability_payable', 'conto fornitori di Project (partitario per fornitore)', 0];
    if ($c[0] . $c[1] === '05') return [null, 'conto di riepilogo o di apertura/chiusura: in Odoo non serve, apre e chiude gli esercizi da solo', 0];
    if ($c[0] . $c[1] === '03') return ['off_balance', 'conto d\'ordine', 0];
    if ($m === '011530') return preg_match('/banca|unicredit|credem|mps|bper|cassa|c\/c|conto ordinario/', $ds) ? ['asset_cash', 'disponibilità liquide: in Odoo avrà il suo giornale di banca o cassa', 0] : ['asset_current', 'tra le disponibilità liquide ma non è un conto di banca o cassa', 1];
    if ($s === '0105') return ['asset_current', 'crediti verso soci', 0];
    if ($m === '011010') return ['asset_fixed', 'immobilizzazioni materiali', 0];
    if ($m === '011005' || $m === '011015') return ['asset_non_current', 'immobilizzazioni immateriali o finanziarie', 0];
    if ($s === '0115') return ['asset_current', 'attivo circolante', 0];
    if ($s === '0120') return ['asset_prepayments', 'ratei e risconti attivi', 0];
    if ($m === '020540') return ['equity_retained', 'utili portati a nuovo', 0];
    if ($m === '020545') return ['equity', 'utile (perdita) d\'esercizio: in Odoo il risultato dell\'anno è calcolato; il conto serve per la destinazione dell\'utile', 1];
    if ($s === '0205') return ['equity', 'patrimonio netto', 0];
    if ($s === '0210' || $s === '0215') return ['liability_non_current', 'fondi rischi e TFR', 0];
    if ($s === '0220') return ['asset_fixed', 'fondo ammortamento: in Odoo sta tra le immobilizzazioni, in diminuzione (in Project è tra le passività)', 1];
    if ($m === '022515') return preg_match('/mutuo|finanziament/', $ds) ? ['liability_non_current', 'mutuo o finanziamento bancario', 1] : ['liability_current', 'debiti verso banche (conti anticipi)', 0];
    if ($s === '0225' || $s === '0230') return ['liability_current', $s === '0230' ? 'ratei e risconti passivi' : 'debiti', 0];
    if ($m === '040560') return ['expense_depreciation', 'ammortamenti e svalutazioni', 0];
    if (in_array($m, ['040580', '040585', '040590', '040595'], true)) return ['expense_other', 'oneri finanziari, rettifiche, straordinari o imposte', 0];
    if ($s === '0405') return ['expense', 'costi', 0];
    if ($m === '041005') return ['income', 'ricavi delle vendite e prestazioni', 0];
    if (in_array($m, ['041025', '041030', '041035', '041040'], true)) return ['income_other', 'altri ricavi, proventi finanziari o straordinari', 0];
    if ($s === '0410') return ['income', 'variazioni delle rimanenze e lavori interni', 1];
    return [null, 'mastro non riconosciuto dalle regole', 1];
}
function om_conti(int $az): array
{
    $D = om_decisioni($az, 'conto'); $G = []; $O = [];
    foreach (om_righe('conti') as $d) if (om_livello((string)$d['CODICE']) < 5) $G[(string)$d['CODICE']] = (string)$d['DESCRIZION'];
    foreach (om_righe('conti') as $d) {
        $c = (string)$d['CODICE']; if (om_livello($c) < 5) continue;
        [$tipo, $perche, $dubbio] = om_tipo_conto($d);
        $p = ['azione' => $tipo ? 'crea' : 'ignora', 'codice' => $c, 'nome' => trim((string)$d['DESCRIZION']), 'tipo' => $tipo, 'riconciliabile' => in_array($tipo, ['asset_receivable', 'liability_payable'], true) ? 1 : 0];
        $O[] = ['codice' => $c, 'descrizione' => trim((string)$d['DESCRIZION']), 'mastro' => $G[substr($c, 0, 6) . '00000'] ?? '', 'sottomastro' => $G[substr($c, 0, 8) . '000'] ?? '',
            'tipoProject' => (string)($d['TIPOCONTO'] ?? ''), 'nascosto' => !empty($d['NASCOSTO']) ? 1 : 0, 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[$c] ?? null, $p, $dubbio);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- codici IVA ---------- */
/** Imposte del database Odoo della migrazione (anche quelle non attive). */
function om_imposte(): array
{
    om_odoo(); static $T = null; if ($T !== null) return $T;
    $T = odoo_exec('account.tax', 'search_read', [[]], ['fields' => ['name', 'amount', 'amount_type', 'type_tax_use', 'active', 'l10n_it_exempt_reason'], 'context' => ['active_test' => false]]);
    return $T;
}
function om_trova(array $T, string $uso, float $al, string $nome): ?array
{
    foreach ($T as $t) if ($t['type_tax_use'] === $uso && abs((float)$t['amount'] - $al) < 0.001 && $t['name'] === $nome) return ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']];
    return null;
}
function om_trova_natura(array $T, string $uso, string $nat): ?array
{
    foreach ($T as $t) if ($t['type_tax_use'] === $uso && (float)$t['amount'] == 0.0 && $t['l10n_it_exempt_reason'] === $nat && !str_contains($t['name'], 'EU') && !str_contains($t['name'], 'EX') && !str_contains($t['name'], 'OSS')) return ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']];
    return null;
}
/** Proposta per un codice IVA di Project: imposta di vendita e d'acquisto di Odoo da usare o da creare. */
function om_iva_proposta(array $d, array $T): array
{
    $al = round((float)($d['ALIQUOTA'] ?? 0), 2); $ds = (string)($d['DESCRIZION'] ?? ''); $dl = mb_strtolower($ds); $nat = (string)($d['PA_NATURA'] ?? ''); $n = (int)$al;
    $crea = fn(string $uso, string $come) => ['azione' => 'crea', 'uso' => $uso, 'aliquota' => $al, 'natura' => $nat, 'nome' => trim($d['CODICE'] . ' ' . $ds), 'come' => $come];
    $usa = fn(?array $x, string $uso, string $come) => $x ? ['azione' => 'usa', 'id' => $x['id'], 'nome' => $x['nome'], 'attivare' => $x['attiva'] ? 0 : 1, 'uso' => $uso, 'come' => $come] : $crea($uso, $come);
    $ind = preg_match('/indet\.?\s*(\d+)%/', $dl, $m) ? (int)$m[1] : 0;
    if (!empty($d['SPLIT_PAY']) || str_contains($dl, 'split payment')) return [$usa(om_trova($T, 'sale', 0, "$n% SP"), 'sale', 'scissione dei pagamenti (split payment)'), null, 0, 'split payment: solo vendite'];
    if (preg_match('/lato vend|vend\.\s*art|_ven$/', $dl) || (str_starts_with((string)$d['CODICE'], '¥') && str_starts_with($nat, 'N6')) || preg_match('/^0[6]\d$/', (string)$d['CODICE'])) {
        $nn = $nat ?: (preg_match('/^0?6(\d)$/', ltrim((string)$d['CODICE'], '¥0'), $mm) ? 'N6.' . $mm[1] : '');
        $x = null; foreach ($T as $t) if ($t['type_tax_use'] === 'sale' && $t['l10n_it_exempt_reason'] === $nn && str_contains($t['name'], 'RC')) { $x = ['id' => (int)$t['id'], 'nome' => $t['name'], 'attiva' => (int)$t['active']]; break; }
        return [$x ? $usa($x, 'sale', "inversione contabile lato vendita ($nn)") : $crea('sale', "inversione contabile lato vendita ($nn)"), null, $x ? 0 : 1, "inversione contabile, vendite ($nn)"]; }
    if (preg_match('/invers\.?\s*cont\.?\s*acq|reverse charge/', $dl)) {
        $nn = preg_match('/art\.?\s*74/', $dl) ? 'N6.1' : (preg_match('/subap/', $dl) ? 'N6.3' : (preg_match('/lett\.?\s*c|elett/', $dl) ? 'N6.5' : (preg_match('/manut/', $dl) ? 'N6.7' : '')));
        if (preg_match('/cee/', $dl)) return [null, $usa(om_trova($T, 'purchase', $al, "$n% G RC"), 'purchase', 'acquisto intracomunitario con inversione contabile'), 1, 'acquisti CEE: verificare se beni (G) o servizi (S)'];
        $x = $nn ? om_trova($T, 'purchase', $al, "$n% RC $nn") : null;
        return [null, $x ? $usa($x, 'purchase', "inversione contabile acquisti ($nn)") : $crea('purchase', 'inversione contabile acquisti' . ($nn ? " ($nn)" : '')), $x ? 0 : 1, 'inversione contabile, acquisti']; }
    if ($al > 0 && ($ind || preg_match('/deroga|beni strument|leasing|monofase|extra ue|12,6/', $dl) || !in_array($n, [4, 5, 10, 22], true) || $al != $n))
        return [null, $crea('purchase', $ind ? "IVA $n% indetraibile al $ind%" : 'come ' . $n . '% acquisti, con la particolarità «' . $ds . '»'), 1, 'imposta particolare: va creata in Odoo; la commercialista indica come trattarla'];
    if ($al > 0) return [$usa(om_trova($T, 'sale', $al, "$n%"), 'sale', "IVA $n% vendite"), $usa(om_trova($T, 'purchase', $al, "$n% G"), 'purchase', "IVA $n% acquisti (beni)"), 0, 'aliquota ordinaria; per gli acquisti di servizi Odoo ha anche la versione «S»'];
    if ($nat !== '') { $vs = om_trova_natura($T, 'sale', $nat); $ac = om_trova_natura($T, 'purchase', $nat);
        return [$usa($vs, 'sale', "operazione $nat"), $usa($ac, 'purchase', "operazione $nat"), $vs && $ac ? 0 : 1, "natura $nat della fattura elettronica" . ($vs && $ac ? '' : ': in Odoo manca, va creata con la natura e il riferimento di legge')]; }
    return [null, null, 1, 'aliquota 0 senza natura della fattura elettronica: da decidere'];
}
function om_iva(int $az): array
{
    $D = om_decisioni($az, 'iva'); $T = om_imposte(); $O = [];
    foreach (om_righe('aliquote') as $d) {
        [$v, $a, $dubbio, $perche] = om_iva_proposta($d, $T); $p = ['vendita' => $v, 'acquisto' => $a];
        $O[] = ['codice' => (string)$d['CODICE'], 'descrizione' => trim((string)$d['DESCRIZION']), 'aliquota' => (float)($d['ALIQUOTA'] ?? 0), 'natura' => (string)($d['PA_NATURA'] ?? ''),
            'nascosto' => !empty($d['NASCOSTO']) ? 1 : 0, 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[(string)$d['CODICE']] ?? null, $p, $dubbio);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- registri IVA ---------- */
function om_registri(int $az): array
{
    $D = om_decisioni($az, 'registro'); $O = [];
    $R = ['RV' => [['azione' => 'usa', 'giornale' => 'INV', 'nome' => 'Vendite (Sales)'], 0, 'registro vendite → giornale delle vendite'],
        'RA' => [['azione' => 'usa', 'giornale' => 'BILL', 'nome' => 'Acquisti (Purchases)'], 0, 'registro acquisti → giornale degli acquisti'],
        'RL' => [['azione' => 'usa', 'giornale' => 'TAX', 'nome' => 'Liquidazioni IVA (Tax Returns)'], 0, 'liquidazione IVA → giornale delle liquidazioni'],
        'RE' => [['azione' => 'crea', 'tipo' => 'purchase', 'giornale' => 'ACEE', 'nome' => 'Acquisti CEE'], 1, 'in Odoo gli acquisti CEE si distinguono dalle imposte: un registro sezionale serve solo se la commercialista lo vuole'],
        'RS' => [['azione' => 'crea', 'tipo' => 'purchase', 'giornale' => 'AEST', 'nome' => 'Acquisti servizi estero'], 1, 'come sopra, per i servizi dall\'estero'],
        'RC' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'ACEEV', 'nome' => 'Integrazione IVA acquisti CEE'], 1, 'lato vendite degli acquisti CEE (integrazione): Odoo lo fa con le imposte in inversione contabile; il sezionale serve solo se richiesto'],
        'RM' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'RCV', 'nome' => 'Integrazione IVA inversione contabile'], 1, 'lato vendite dell\'inversione contabile interna: come sopra'],
        'RT' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'ESTV', 'nome' => 'Integrazione IVA servizi estero'], 1, 'lato vendite dei servizi dall\'estero: come sopra'],
        '01' => [['azione' => 'crea', 'tipo' => 'sale', 'giornale' => 'RIC', 'nome' => 'Ricevute'], 1, 'registro delle ricevute: da capire se si usa ancora']];
    foreach (om_righe('registri') as $d) { $c = (string)$d['CODICE']; [$p, $dubbio, $perche] = $R[$c] ?? [['azione' => 'ignora'], 1, 'registro non previsto dalle regole'];
        $O[] = ['codice' => $c, 'descrizione' => trim((string)$d['DESCRIZION']), 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[$c] ?? null, $p, $dubbio); }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- pagamenti ---------- */
const OM_MODO = ['B' => 'bonifico', 'R' => 'ricevuta bancaria', 'D' => 'rimessa diretta', 'V' => 'vaglia/contanti', 'G' => 'carta', 'A' => 'assegno', 'E' => 'effetto'];
/** Termine di pagamento di Odoo dai dati della condizione di Project: rate, giorni dalla data fattura o fine mese, giorno fisso. Confronto con i giorni scritti nella descrizione. */
function om_pagamento_proposta(array $d): array
{
    $n = max(1, (int)($d['NUMERORA'] ?? 1)); $g1 = (int)($d['GGPRIMARA'] ?? 0); $ogni = (int)($d['OGNINGIOR'] ?? 0); $fm = ($d['PARTENZA'] ?? '') === 'F'; $fisso = (int)($d['GIORNOF1'] ?? 0);
    $acc = (float)($d['ACCONTO'] ?? 0); $righe = []; $gg = [];
    if ($acc > 0) $righe[] = ['percentuale' => $acc, 'giorni' => 0, 'fineMese' => 0, 'giorno' => 0];
    $quota = round((100 - $acc) / $n, 4);
    for ($i = 0; $i < $n; $i++) { $g = $g1 + $i * $ogni; $gg[] = $g; $righe[] = ['percentuale' => $i === $n - 1 ? round(100 - $acc - $quota * ($n - 1), 4) : $quota, 'giorni' => $g, 'fineMese' => $fm ? 1 : 0, 'giorno' => $fisso]; }
    preg_match_all('/(\d{1,3})\s*(?=\/|gg|g\.g|giorni|\s*gg)/i', (string)$d['DESCRIZION'], $m); $scritti = array_map('intval', $m[1] ?? []);
    if (!$scritti && preg_match_all('/\b(\d{2,3})\b(?!\s*%)/', (string)$d['DESCRIZION'], $m2)) $scritti = array_map('intval', $m2[1]);
    $scritti = array_values(array_filter($scritti, fn($x) => $x >= 7 && $x <= 365));
    $dubbio = $scritti && $scritti !== $gg ? 1 : 0;
    if (preg_match('/acconto\s*(\d+)%/i', (string)$d['DESCRIZION'], $ma) && (float)$ma[1] != $acc) $dubbio = 1;
    $accVuoto = !empty($d['ACCPERC']) && $acc <= 0; if ($accVuoto) $dubbio = 1;
    $nome = trim((string)$d['DESCRIZION']);
    return [['azione' => 'crea', 'nome' => $nome, 'righe' => $righe, 'modo' => OM_MODO[$d['TIPOPAG'] ?? ''] ?? (string)($d['TIPOPAG'] ?? ''), 'codiceFE' => (string)($d['PA_CODPAG'] ?? '')],
        $dubbio, $accVuoto && !$scritti ? 'in Project è segnato un acconto in percentuale ma senza la percentuale: quanto è l\'acconto?' : ($dubbio ? 'la descrizione (' . implode('/', $scritti) . ' gg' . (isset($ma[1]) ? ', acconto ' . $ma[1] . '%' : '') . ') non coincide con i dati di Project (' . implode('/', $gg) . ' gg' . ($fm ? ' fine mese' : '') . ($acc ? ", acconto $acc%" : '') . '): quali sono giusti?' . ($accVuoto ? ' (in Project l\'acconto in percentuale non ha il valore)' : '')
            : 'dai dati di Project: ' . ($acc ? "acconto $acc%, " : '') . $n . ($n === 1 ? ' rata a ' : ' rate a ') . implode('/', $gg) . ' gg' . ($fm ? ' fine mese' : ' data fattura') . ($fisso ? ", il giorno $fisso" : ''))];
}
function om_pagamenti(int $az): array
{
    $D = om_decisioni($az, 'pagamento'); $O = [];
    foreach (om_righe('pagament') as $d) { [$p, $dubbio, $perche] = om_pagamento_proposta($d);
        if (!empty($d['NASCOSTO']) || !empty($d['BLOCCO'])) { $p = ['azione' => 'ignora'] + $p; $perche = 'nascosto o bloccato in Project: non si porta'; $dubbio = 0; }
        $O[] = ['codice' => (string)$d['CODICE'], 'descrizione' => trim((string)$d['DESCRIZION']), 'proposta' => $p, 'perche' => $perche, 'dubbio' => $dubbio] + om_stato($D[(string)$d['CODICE']] ?? null, $p, $dubbio); }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}

/* ---------- clienti e fornitori ---------- */
/** Saldi di Project (archivio saldi: esercizio, mese 0 = apertura, 1-12, 13 = chiusura; dare/avere per conto e per cliente o fornitore). */
function om_saldi(): array { static $S = null; return $S ??= om_righe('saldi'); }
function om_piva_ok(string $p): bool
{
    if (!preg_match('/^\d{11}$/', $p)) return false; $s = 0;
    for ($i = 0; $i < 11; $i++) { $c = (int)$p[$i]; if ($i % 2) { $c *= 2; if ($c > 9) $c -= 9; } $s += $c; }
    return $s % 10 === 0;
}
function om_soggetti(int $az): array
{
    $D = om_decisioni($az, 'soggetto'); $U = []; $AP = [];
    foreach (om_saldi() as $x) { $cf = (string)($x['CLIFOR'] ?? ''); if ($cf === '' || !in_array((string)($x['ESERCIZIO'] ?? ''), ['2025', '2026'], true)) continue; $U[$cf] = 1;
        if ($x['ESERCIZIO'] === '2026' && (int)$x['MESE'] === 0) $AP[$cf] = ($AP[$cf] ?? 0) + (float)$x['DARER'] - (float)$x['AVERER']; }
    foreach (om_righe('scadenze') as $x) if (empty($x['PAGATO']) && !empty($x['CODCF'])) $U[(string)$x['CODCF']] = 1;
    $PAG = []; foreach (om_righe('pagament') as $p) $PAG[(string)$p['CODICE']] = (string)$p['DESCRIZION'];
    $IB = []; foreach (om_righe('banclist') as $b) if (!empty($b['CODICECF']) && !isset($IB[$b['CODICECF']])) $IB[$b['CODICECF']] = trim(($b['ISO'] ?? 'IT') . ($b['CIN_UE'] ?? '') . ($b['CIN'] ?? '') . ($b['ABICAB'] ?? '') . ($b['CONTOCORR'] ?? ''));
    $A = []; foreach (om_righe('anagrafe') as $d) if (isset($U[(string)$d['CODICE']])) $A[(string)$d['CODICE']] = $d;
    $chiave = fn($d) => ($p = preg_replace('/^IT/i', '', preg_replace('/\s+/', '', (string)($d['PARTIVA'] ?? '')))) !== '' ? 'p' . $p : (($c = strtoupper(trim((string)($d['CODFISCALE'] ?? '')))) !== '' ? 'c' . $c : 'k' . $d['CODICE']);
    $G = []; foreach ($A as $c => $d) $G[$chiave($d)][] = $c;
    $O = [];
    foreach ($A as $c => $d) {
        $iso = strtoupper((string)($d['ISOSTATO'] ?? $d['CODICEISO'] ?? 'IT')) ?: 'IT'; $it = $iso === 'IT';
        $piva = preg_replace('/^IT/i', '', preg_replace('/\s+/', '', (string)($d['PARTIVA'] ?? ''))); $cfisc = strtoupper(trim((string)($d['CODFISCALE'] ?? '')));
        $cli = $c[0] === 'C'; $sdi = strtoupper(trim((string)($d['PA_UFFICIO'] ?? ''))); $pec = trim((string)($d['EMAILPEC'] ?? ''));
        $gr = $G[$chiave($d)]; $princ = $gr[0];
        $prob = [];
        if (!$piva && !$cfisc) $prob[] = 'senza partita IVA né codice fiscale';
        if ($piva && $it && !om_piva_ok($piva)) $prob[] = "partita IVA $piva non valida (cifra di controllo)";
        if ($cfisc && $it && !preg_match('/^([A-Z0-9]{16}|\d{11})$/', $cfisc)) $prob[] = "codice fiscale $cfisc non valido";
        if ($cli && $it && $sdi === '' && $pec === '') $prob[] = 'cliente senza codice destinatario né PEC per la fattura elettronica';
        if (trim((string)($d['INDIRIZZO'] ?? '')) === '' || trim((string)($d['LOCALITA'] ?? '')) === '') $prob[] = 'indirizzo incompleto';
        if (!empty($d['PAG']) && !isset($PAG[$d['PAG']])) $prob[] = "pagamento {$d['PAG']} non trovato tra i pagamenti";
        $nome = trim(trim((string)$d['DESCRIZION']) . ' ' . trim((string)($d['SUPRAGSOC'] ?? '')));
        $p = ['azione' => $princ === $c ? 'crea' : 'unisci', 'in' => $princ, 'nome' => $nome, 'piva' => $piva ? ($it ? 'IT' : '') . $piva : '', 'cf' => $cfisc, 'personaFisica' => !empty($d['PERSFIS']) ? 1 : 0,
            'via' => trim((string)($d['INDIRIZZO'] ?? '')), 'cap' => (string)($d['CAP'] ?? ''), 'citta' => trim((string)($d['LOCALITA'] ?? '')), 'prov' => (string)($d['PROV'] ?? ''), 'nazione' => $iso,
            'email' => trim((string)($d['EMAIL'] ?? '')), 'pec' => $pec, 'sdi' => $sdi, 'telefono' => trim((string)($d['TELEFONO'] ?? '')), 'pagamento' => (string)($d['PAG'] ?? ''),
            'conto' => (string)($d['CONTRPART'] ?? ''), 'iban' => $IB[$c] ?? '', 'ruolo' => $cli ? 'cliente' : 'fornitore'];
        $perche = ($princ !== $c ? "stessa partita IVA o codice fiscale di $princ: in Odoo un solo contatto, cliente e fornitore insieme" . ($prob ? '; ' : '') : '') . ($prob ? implode('; ', $prob) : ($princ === $c ? 'dati completi' : ''));
        $O[] = ['codice' => $c, 'descrizione' => $nome, 'ruolo' => $p['ruolo'], 'piva' => $piva, 'cf' => $cfisc, 'fe' => $sdi !== '' ? "codice $sdi" : ($pec !== '' ? 'PEC' : ''), 'pagamento' => $p['pagamento'] ? $p['pagamento'] . ' ' . ($PAG[$p['pagamento']] ?? '') : '',
            'apertura' => round($AP[$c] ?? 0, 2), 'proposta' => $p, 'perche' => $perche, 'dubbio' => $prob ? 1 : 0] + om_stato($D[$c] ?? null, $p, $prob ? 1 : 0);
    }
    usort($O, fn($a, $b) => strcmp($a['codice'], $b['codice']));
    return $O;
}
/* ---------- quadrature: situazione di partenza di Project ---------- */
/** Saldi di apertura 2026 e movimenti 2026 per conto (dall'archivio saldi di Project): il riferimento che Odoo dovrà ritrovare. */
function om_quadrature(): array
{
    $N = []; foreach (om_righe('conti') as $d) $N[(string)$d['CODICE']] = trim((string)$d['DESCRIZION']);
    $C = []; $M = array_fill(0, 13, ['dare' => 0.0, 'avere' => 0.0]); $P = [];
    foreach (om_saldi() as $x) { if (($x['ESERCIZIO'] ?? '') !== '2026') continue; $k = (string)$x['CODCONTO']; $m = (int)$x['MESE']; if ($m < 0 || $m > 12) continue;
        $C[$k] ??= ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0, 'partner' => []];
        $d = (float)$x['DARER']; $a = (float)$x['AVERER'];
        if ($m === 0) $C[$k]['apertura'] += $d - $a; else { $C[$k]['dare'] += $d; $C[$k]['avere'] += $a; }
        $M[$m]['dare'] += $d; $M[$m]['avere'] += $a;
        if (!empty($x['CLIFOR'])) $C[$k]['partner'][$x['CLIFOR']] = 1; }
    ksort($C); $O = []; $tot = ['apertura' => 0.0, 'dare' => 0.0, 'avere' => 0.0];
    foreach ($C as $k => $v) { $O[] = ['conto' => $k, 'descrizione' => $N[$k] ?? '', 'apertura' => round($v['apertura'], 2), 'dare' => round($v['dare'], 2), 'avere' => round($v['avere'], 2),
        'saldo' => round($v['apertura'] + $v['dare'] - $v['avere'], 2), 'partner' => count($v['partner'])];
        $tot['apertura'] += $v['apertura']; $tot['dare'] += $v['dare']; $tot['avere'] += $v['avere']; }
    $prj = []; foreach (['teste', 'righe', 'scadenze'] as $t) { $st = db()->prepare("SELECT righe, sincronizzato FROM prj_sync_tab WHERE tabella = ?"); $st->execute([$t]); $prj[$t] = $st->fetch() ?: null; }
    return ['conti' => $O, 'totali' => array_map(fn($x) => round($x, 2), $tot), 'mesi' => array_map(fn($x) => ['dare' => round($x['dare'], 2), 'avere' => round($x['avere'], 2)], $M), 'archivi' => $prj];
}

/* ---------- decisioni ---------- */
function om_decisioni(int $az, string $tipo): array
{
    $st = db()->prepare('SELECT * FROM odoo_mig_mappa WHERE azienda_id = ? AND tipo = ?'); $st->execute([$az, $tipo]); $O = [];
    foreach ($st as $r) $O[$r['codice']] = $r; return $O;
}
/** Stato di una riga: proposta (non ancora vista), confermata (decisione salvata) o da decidere (dubbio o rimandata). */
function om_stato(?array $d, array $p, int $dubbio): array
{
    if (!$d) return ['stato' => $dubbio ? 'da_decidere' : 'proposta', 'decisione' => $p, 'nota' => '', 'chi' => ''];
    return ['stato' => $d['stato'], 'decisione' => $d['decisione'] !== null ? (json_decode($d['decisione'], true) ?: $p) : $p, 'nota' => $d['nota'], 'chi' => $d['aggiornato_da'] . ' ' . $d['aggiornato']];
}
function om_elenco(int $az, string $tipo): array
{
    return ['conto' => 'om_conti', 'iva' => 'om_iva', 'registro' => 'om_registri', 'pagamento' => 'om_pagamenti', 'soggetto' => 'om_soggetti'][$tipo]($az);
}
/** Salva decisioni: [{codice, decisione (null = la proposta), stato, nota}]. */
function om_salva(int $az, string $tipo, array $righe, string $chi): int
{
    if (!isset(OM_TIPI[$tipo])) errore('Tipo non valido.');
    $ok = array_column(om_elenco($az, $tipo), null, 'codice'); $n = 0;
    $st = db()->prepare('INSERT INTO odoo_mig_mappa (azienda_id, tipo, codice, decisione, stato, nota, aggiornato, aggiornato_da) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE decisione = VALUES(decisione), stato = VALUES(stato), nota = VALUES(nota), aggiornato = VALUES(aggiornato), aggiornato_da = VALUES(aggiornato_da)');
    foreach ($righe as $r) {
        $c = (string)($r['codice'] ?? ''); if (!isset($ok[$c])) continue;
        $stato = ($r['stato'] ?? '') === 'da_decidere' ? 'da_decidere' : 'confermata';
        $dec = $r['decisione'] ?? null;
        if ($tipo === 'conto' && is_array($dec)) { $t = (string)($dec['tipo'] ?? ''); if ($t !== '' && !isset(OM_TIPI_CONTO[$t])) errore("Tipo di conto non valido per $c.");
            $dec = ['azione' => $t === '' ? 'ignora' : 'crea', 'codice' => $c, 'nome' => mb_substr(trim((string)($dec['nome'] ?? $ok[$c]['descrizione'])), 0, 120) ?: $ok[$c]['descrizione'], 'tipo' => $t ?: null,
                'riconciliabile' => in_array($t, ['asset_receivable', 'liability_payable'], true) || !empty($dec['riconciliabile']) ? 1 : 0]; }
        $st->execute([$az, $tipo, $c, $dec === null ? null : json_encode($dec, JSON_UNESCAPED_UNICODE), $stato, mb_substr(trim((string)($r['nota'] ?? '')), 0, 500), $chi]); $n++;
    }
    return $n;
}
function om_riepilogo(int $az): array
{
    $O = [];
    foreach (array_keys(OM_TIPI) as $t) { try { $L = om_elenco($az, $t); $c = array_count_values(array_column($L, 'stato')); $O[$t] = ['totale' => count($L)] + $c; } catch (Throwable $e) { $O[$t] = ['errore' => $e->getMessage()]; } }
    return $O;
}
function om_api(string $a): void
{
    $u = richiedi_amministratore(); $az = AZ();
    switch ($a) {
        case 'om_dati':
            $t = (string)($_GET['tipo'] ?? '');
            $cfg = ['url' => impostazione('odoo_mig_url', ''), 'db' => impostazione('odoo_mig_db', '')];
            if ($t === '') json_out(['cfg' => $cfg, 'tipi' => OM_TIPI, 'tipiConto' => OM_TIPI_CONTO, 'riepilogo' => $cfg['url'] ? om_riepilogo($az) : null]);
            if ($t === 'quadra') json_out(om_quadrature());
            if (!isset(OM_TIPI[$t])) errore('Tipo non valido.');
            try { json_out(['righe' => om_elenco($az, $t), 'imposte' => $t === 'iva' ? array_map(fn($x) => ['id' => (int)$x['id'], 'nome' => $x['name'] . ' (' . ($x['type_tax_use'] === 'sale' ? 'vendite' : ($x['type_tax_use'] === 'purchase' ? 'acquisti' : $x['type_tax_use'])) . ')' . ($x['active'] ? '' : ' · non attiva'), 'uso' => $x['type_tax_use']], om_imposte()) : null]); }
            catch (RuntimeException $e) { errore($e->getMessage()); }
        case 'om_cfg':
            $in = input(); $url = rtrim(trim((string)($in['url'] ?? '')), '/'); $url = preg_replace('#/odoo$#', '', $url);
            if ($url !== '' && !preg_match('#^https://[a-z0-9\-]+\.odoo\.com$#i', $url)) errore('Indirizzo non valido: per esempio https://nome-prova.odoo.com');
            if ($url !== '' && $url === rtrim(impostazione('odoo_url', ''), '/')) errore('Per la prova usa un database diverso da quello del collegamento normale.');
            $set = db()->prepare('INSERT INTO impostazioni (chiave, valore) VALUES (?, ?) ON DUPLICATE KEY UPDATE valore = VALUES(valore)');
            $set->execute(['odoo_mig_url', $url]); $set->execute(['odoo_mig_db', $url === '' ? '' : strtolower(preg_replace('#^https://([a-z0-9\-]+)\..*$#i', '$1', $url))]);
            registra('om_cfg', $url); json_out(['ok' => true]);
        case 'om_salva':
            $in = input(); $n = om_salva($az, (string)($in['tipo'] ?? ''), (array)($in['righe'] ?? []), $u['username']); registra('om_salva', ($in['tipo'] ?? '') . ": $n"); json_out(['ok' => true, 'salvate' => $n]);
    }
}
