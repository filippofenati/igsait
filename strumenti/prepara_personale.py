#!/usr/bin/env python3
"""Legge il foglio «SOLO PERSONALE IN FORZA» e prepara il JSON per l'importazione del personale Strade (scarta i valori non interpretabili)."""
import openpyxl, re, json, sys, datetime, collections
from openpyxl.utils import get_column_letter as L, column_index_from_string as C
src, out = sys.argv[1], sys.argv[2]
wb = openpyxl.load_workbook(src); ws = wb['SOLO PERSONALE IN FORZA']
scarti = collections.Counter(); esempi = collections.defaultdict(list); tutti = []; corrente = {}
def scarta(col, v):
    scarti[col] += 1; tutti.append([corrente.get('cp', ''), corrente.get('nome', ''), col, str(v)])
    if len(esempi[col]) < 5: esempi[col].append(str(v)[:60])
def d(v):
    if isinstance(v, datetime.datetime):
        return v.strftime('%Y-%m-%d') if 1900 <= v.year <= 2100 else None
    if isinstance(v, str):
        m = re.fullmatch(r'\s*(\d{1,2})/(\d{1,2})/(\d{4})\s*', v)
        if m and 1900 <= int(m.group(3)) <= 2100:
            try: return datetime.date(int(m.group(3)), int(m.group(2)), int(m.group(1))).isoformat()
            except ValueError: return None
    return None
def serial(v):   # numeri di pratica salvati da Excel come date: si torna al numero
    return str((v - datetime.datetime(1899, 12, 30)).days) if isinstance(v, datetime.datetime) and v.year > 2100 else None
def t(v): return '' if v is None else re.sub(r'\s+', ' ', str(v)).strip()
def area(v): return re.sub(r'\s+', ' ', re.sub(r'\s*-\s*', ' ', v.upper())).strip()
def man(v): v = t(v); return v[:1].upper() + v[1:].lower() if v else ''
def liv(tc, u):
    q = 'Operaio' if re.match(r'^op', u, re.I) else ('Impiegato' if re.match(r'^imp', u, re.I) else ('Quadro' if u.lower().startswith('quadro') else ''))
    uu = u.replace('°', ' ')
    m = re.search(r'\b([A-D]\d)\b', u) or re.search(r'(\d+)\s*livello', uu, re.I) or re.search(r'livello\s*(\w+)', uu, re.I) or re.match(r'(\d[A-Z])\b', u) or re.search(r'livello\s+([A-Z])\b', u, re.I)
    ter = re.search(r'\b(RA|BO|VI|VA|VCO|TN|FE|FC|MO|RE|PR|PD|VR)\b', u)
    return {'ccnl': tc, 'variante': ter.group(1) if ter else '', 'livello': m.group(1).upper() if m else '', 'qualifica': q, 'originale': u}
TR = {'AH': 'generale_specifica', 'AI': 'dirigenti', 'AJ': 'segnaletica_di', 'AK': 'segnaletica_di_preposto', 'AL': 'segnaletica_cantieri', 'AM': 'primo_soccorso', 'AN': 'antincendio',
      'AO': 'preposto', 'AP': 'rls', 'AQ': 'ple', 'AR': 'mmt', 'AS': 'carrelli', 'AT': 'gru_autocarro', 'AU': 'trattori', 'AV': 'decespugliatori', 'AW': 'funi_catene', 'AX': 'scaffalature',
      'AY': 'spazzaneve', 'AZ': 'irroratrici', 'BA': 'spargisale', 'BB': 'lame', 'BC': 'speed_brine', 'BD': 'ponteggi', 'BE': 'quota_dpi3', 'BF': 'funi', 'BG': 'diisocianati',
      'BH': 'spazi_confinati', 'BI': 'cam', 'BJ': 'amianto', 'BK': 'saldatura', 'BL': 'fitosanitari'}
MAP = {'81023431': '058.000', '1100001024': '055.000', '1100000475': '056.005', '81025406': '057.000', '81024859': '070.001', '81025407': '019.000', '81023443': '066.001', '1000007957': '065.001',
       '81022560': '024.000', '81026703': '068.001', '81024869': '012.000', '81023645': '061.000', '81024107': '011.000', '81026399': '062.001', '81026396': '013.000', '81024849': '030.000',
       'AQ.026/BO/2019': '009.000', '81026056': '081.000', '81025924': '031.000', '81029910': '063.000'}
# contratti dei permessi a manovre (coppie di colonne da BM)
contratti = []
for c in range(C('BM'), C('DZ') + 1, 2):
    raw = t(ws.cell(6, c).value); cod = raw.split(' ')[0].lstrip('0') if raw else ''
    nota = raw[len(raw.split(' ')[0]):].strip()
    b = t(ws.cell(7, c + 1).value); m = re.search(r'(\d{5,})', b); sc = re.search(r'(\d{2}/\d{2}/\d{4})', b)
    conv = t(ws.cell(3, c + 1).value or ws.cell(4, c + 1).value or ws.cell(3, c).value or ws.cell(4, c).value)
    contratti.append({'col': c, 'contratto': cod, 'nota': nota, 'igsa': MAP.get(cod, ''), 'convalidatore': conv, 'baw': m.group(1) if m else '', 'scadenza': d(sc.group(1)) if sc else None})
dip = []
for r in range(8, ws.max_row + 1):
    g = lambda col: ws.cell(r, C(col)).value
    if not t(g('C')): continue
    cp = g('A'); cp = str(cp).zfill(4) if isinstance(cp, (int, float)) else t(cp)
    corrente['cp'] = cp; corrente['nome'] = (t(g('C')) + ' ' + t(g('D'))).upper()
    D = {'codice_project': cp or None, 'cognome': t(g('C')).upper(), 'nome': t(g('D')).upper(), 'sesso': {'U': 'M', 'D': 'F'}.get(t(g('B')).upper(), ''),
         'area': area(t(g('E'))), 'email': t(g('G')).lower(), 'telefono': t(g('H')) if not isinstance(g('H'), float) else str(int(g('H'))),
         'codice_fiscale': t(g('N')).upper() if re.fullmatch(r'[A-Z0-9]{16}', t(g('N')).upper()) else '', 'data_nascita': d(g('O')), 'luogo_nascita': t(g('P')).upper(), 'cittadinanza': t(g('Q')).upper(),
         'mansione': man(g('AA')), 'dettagli': sorted(set(x.strip().capitalize() for x in re.split(r'[/_]', t(g('AB'))) if x.strip() and x.strip() not in ('--',))), 'docs': [], 'note': ''}
    if t(g('N')) and not D['codice_fiscale']: scarta('N codice fiscale', g('N'))
    al = t(g('F')).upper(); mm = re.match(r"(.+?)\s+(DALL'|FINO AL)", al)
    if al and al not in ('SI', 'NO'): D['alloggio'] = (mm.group(1) if mm else al).strip()
    elif al: scarta('F alloggio', al)
    if t(g('R')) and t(g('R')) != '/': D['note'] = 'In trasferta a: ' + t(g('R'))
    # patente (+ CQC)
    pt = t(g('I')).upper()
    if pt and pt != '/':
        cat = [{'cat': x} for x in sorted(set(re.findall(r'\b(AM|A1|A2|A|B|BE|C1|C|CE|D1|D|DE)\b', pt)))]
        if 'CQC' in pt: cat.append({'cat': 'CQC merci', 'scadenza': d(g('L'))})
        if 'ADR' in pt: cat.append({'cat': 'ADR'})
        st = 'ritirata' if 'RITIRATA' in pt else ('da convertire' if 'CONVERTIRE' in pt or 'MAROCCHINA' in pt else ('non può guidare' if "NON PUO" in pt else 'valida'))
        D['docs'].append({'tipo': 'patente', 'numero': t(g('J')) if t(g('J')) != '/' else '', 'scadenza': d(g('K')), 'categorie': cat, 'stato': st, 'note': t(g('I')) if st != 'valida' else None})
    elif d(g('L')): D['docs'].append({'tipo': 'patente', 'categorie': [{'cat': 'CQC merci', 'scadenza': d(g('L'))}], 'stato': 'valida'})
    # safety car
    sc = g('M'); s = t(sc)
    if d(sc): D['docs'].append({'tipo': 'safety_car', 'scadenza': d(sc)})
    elif re.match(r'^x\s', s, re.I): D['docs'].append({'tipo': 'safety_car', 'stato': 'da fare', 'note': 'previsto ' + s[1:].strip()})
    elif s and s != '/': scarta('M safety car', s)
    # permesso di soggiorno
    ps = g('S'); s = t(ps)
    if isinstance(ps, datetime.datetime) and ps.year == 2099: D['docs'].append({'tipo': 'permesso_soggiorno', 'stato': 'illimitato'})
    elif d(ps): D['docs'].append({'tipo': 'permesso_soggiorno', 'scadenza': d(ps), 'stato': 'valido'})
    elif re.search(r'\d{2}/\d{2}/\d{4}', s) and re.search(r'RINNOV|RIC\.', s, re.I): D['docs'].append({'tipo': 'permesso_soggiorno', 'stato': 'in rinnovo', 'note': s})
    elif re.search(r'\d{2}/\d{2}/\d{4}', s) and re.search(r'APPUNTAMENTO', s, re.I): D['docs'].append({'tipo': 'permesso_soggiorno', 'stato': 'appuntamento', 'note': s})
    elif s and s != '/': scarta('S permesso di soggiorno', s)
    # assunzione (CCNL, livello, data, termine, anzianità)
    tc, u = t(g('T')), t(g('U'))
    if d(g('W')) or (tc and tc != '/'):
        term = g('X'); ind = isinstance(term, datetime.datetime) and term.year >= 2099
        tipo = 'collaboratore' if tc.lower().startswith('collab') else ('indeterminato' if ind else ('otd' if tc == 'Agricoltura' and d(term) else ('determinato' if d(term) else '')))
        note = [x for x in [('Anzianità: ' + t(g('V'))) if t(g('V')) else '', ('Documentazione firmata: ' + t(g('Y'))) if t(g('Y')) else ''] if x]
        D['docs'].append({'tipo': 'assunzione', 'data': d(g('W')), 'scadenza': None if ind else d(term), 'tipo_contratto': tipo, 'ccnl': liv(tc, u) if tc and tc != '/' and not re.match(r'^op', tc, re.I) else None, 'note': '; '.join(note) or None})
    if t(g('Z')): D['docs'].append({'tipo': 'categorie_protette', 'descrizione': t(g('Z'))})
    # visita medica e ordine di servizio
    lim = [x.strip() for x in str(g('AE') or '').split('\n') if x.strip() and x.strip() != '/']
    vacc = [x for x in lim if re.search(r'ANT+I?T+ETANICA|ANTTETANICA', x, re.I)]; lim = [x for x in lim if x not in vacc]
    if d(g('AC')) or d(g('AD')):
        D['docs'].append({'tipo': 'visita_medica', 'data': d(g('AC')), 'scadenza': d(g('AD')), 'limitazioni': '\n'.join(lim) or None, 'note': 'Vaccinazione antitetanica' if vacc else None})
    elif t(g('AC')) not in ('', '/') or t(g('AD')) not in ('', '/'): scarta('AC/AD visita medica', t(g('AC')) or t(g('AD')))
    if lim: D['docs'].append({'tipo': 'ordine_servizio', 'data': d(g('AC')), 'limitazioni': '\n'.join(lim)})
    # induction e ASPI Ri-formiamoci (tronco e data)
    for col, cod in (('AF', 'induction'), ('AG', 'aspi_riformiamoci')):
        v = g(col); s = t(v); m = re.fullmatch(r'(DT\d)\s+(\d{1,2})/(\d{1,2})/(\d{4})', s, re.I)
        if d(v): D['docs'].append({'tipo': cod, 'data': d(v)})
        elif s.lower() == 'x': D['docs'].append({'tipo': cod, 'stato': 'da fare'})
        elif m: D['docs'].append({'tipo': cod, 'tronco': m.group(1).upper(), 'data': d(f'{int(m.group(2)):02d}/{int(m.group(3)):02d}/{m.group(4)}')})
        elif s and s != '/': scarta(col + ' ' + cod, s)
    # formazioni e abilitazioni: scadenza; «x» = da fare
    for col, cod in TR.items():
        v = g(col); s = t(v)
        if d(v): D['docs'].append({'tipo': cod, 'scadenza': d(v)}); continue
        if not s or s == '/': continue
        if s.lower() == 'x': D['docs'].append({'tipo': cod, 'stato': 'da fare'}); continue
        m = re.fullmatch(r'(\d{2}/\d{2}/\d{4})\s+LIV\.?\s*(\d)', s, re.I)
        if m: D['docs'].append({'tipo': cod, 'scadenza': d(m.group(1)), 'livello': m.group(2)}); continue
        m = re.fullmatch(r'(\d{2}/\d{2}/\d{4})\s+x\s+(\d{1,2}/\d{1,2}.*)', s, re.I)
        if m: D['docs'].append({'tipo': cod, 'scadenza': d(m.group(1)), 'note': 'rinnovo previsto ' + m.group(2)}); continue
        m = re.fullmatch(r'x\s+(.+)', s, re.I)
        if m and re.search(r'\d', m.group(1)): D['docs'].append({'tipo': cod, 'stato': 'da fare', 'note': 'previsto ' + m.group(1)}); continue
        scarta(col + ' ' + cod, s)
    # permessi a manovre
    for k in contratti:
        num, val = ws.cell(r, k['col']).value, ws.cell(r, k['col'] + 1).value
        sn = serial(num) or t(num); sv = t(val)
        if isinstance(val, (int, float)) and 40000 < val < 60000: val = datetime.datetime(1899, 12, 30) + datetime.timedelta(days=int(val)); sv = val.strftime('%d/%m/%Y')
        if sn in ('', '-') and sv in ('', '-'): continue
        scad = d(val)
        if not scad:
            m = re.search(r'(\d{2})[/-](\d{2})[/-](\d{4})', sv); scad = d(f'{m.group(1)}/{m.group(2)}/{m.group(3)}') if m else None
        stato = 'rigettato' if 'rigett' in sv.lower() else ''
        numero = sn if re.fullmatch(r'\d{4,}', sn) else ''
        if not numero and not scad and not stato: scarta('permesso ' + k['contratto'], f'{sn} | {sv}'); continue
        if sn and not numero and sn != '-': scarta('permesso ' + k['contratto'] + ' (numero)', sn)
        D['docs'].append({'tipo': 'permesso_manovre', 'numero': numero, 'scadenza': scad, 'contratto': k['contratto'], 'igsa': k['igsa'], 'stato': stato, 'note': k['nota'] or None})
    dip.append(D)
baw = [{'igsa': k['igsa'], 'contratto': k['contratto'], 'convalidatore': k['convalidatore'], 'baw': k['baw'], 'scadenza': k['scadenza']} for k in contratti if k['igsa']]
json.dump({'dipendenti': dip, 'baw': baw}, open(out, 'w'), ensure_ascii=False)
print('dipendenti', len(dip), 'documenti', sum(len(x['docs']) for x in dip), 'scartati', sum(scarti.values()))
for k, v in scarti.most_common(): print(f'  {k}: {v}  es. {esempi[k][:3]}')

if len(sys.argv) > 3:
    w = openpyxl.Workbook(); ws2 = w.active; ws2.title = 'Valori scartati'; ws2.append(['Codice Project', 'Dipendente', 'Colonna', 'Valore nel file'])
    for x in tutti: ws2.append(x)
    for c, l in zip('ABCD', (14, 36, 34, 50)): ws2.column_dimensions[c].width = l
    w.save(sys.argv[3])
