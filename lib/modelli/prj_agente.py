# Agente del collegamento Project -> programma IGSA (igsait.com)
# Legge in sola lettura gli archivi .dbf di Project e manda al programma solo le differenze (record nuovi, cambiati, eliminati).
# L'operazione pianificata lo avvia ogni 15 minuti: chiede al programma se è ora del giro (orari stabiliti o richiesta dalla pagina) e, se no, esce subito.
# A mano: python prj_agente.py --subito [--tutto] [--tabella nome]   oppure   python prj_agente.py --titano (solo il file di Titano)
# Più agenti (es. PC della control room e portatile): uno è il principale, gli altri fanno il giro solo se il principale non l'ha fatto entro 30 minuti.
# Sicurezza: legge soltanto (file aperti in lettura), si collega solo in uscita a igsait.com (HTTPS), non apre porte e non riceve comandi.
# v1.4.2: se nel file .ini c'è la cartella di Titano (Prelievo carburanti), legge in sola lettura i file Scarico_gg-mm-aaaa.txt nuovi o cambiati e manda le righe; «Riallinea adesso» dal gestionale li rimanda tutti
# (il database di Titano non si tocca e nella sua cartella non si scrive nulla).
# v1.5.0: per le tabelle grandi indicate dal programma (righe dei documenti, docrig) manda solo i campi e le righe che servono (documenti dei fornitori con l'articolo),
# per lo storico dei prezzi d'acquisto; il file si legge sempre in sola lettura.
# v1.5.1: filtro «da» (dal valore indicato in poi, per esempio le registrazioni dal 2026) per prima nota e scadenze della migrazione a Odoo.
# v1.6.1: voce «project = no» nel file .ini: agente dedicato alla sola cartella 150_Cantieri (per esempio sul PC della control room, sempre acceso),
# che non tocca Project né Titano e fa la prima lettura anche di giorno, una scansione dopo l'altra.
# v1.6.0: indice della cartella 150_Cantieri (voce «archivio» nel file .ini). La sera (o quando lo si chiede dalla pagina) percorre la cartella in sola lettura,
# calcola l'impronta SHA-256 dei file nuovi o cambiati e manda al programma solo nome, cartella, data, dimensione e impronta (mai il contenuto dei file);
# degli zip manda anche l'elenco del contenuto, senza estrarlo. A mano: python prj_agente.py --archivio [--ore 0.5]
# v1.7.0: lettura del testo dei documenti della cartella 150 che il programma chiede (solo le sezioni scelte dei contratti collegati: contratto, verbali, contabilità).
# PDF (libreria pypdf, MIT/BSD, nella stessa cartella), PDF firmati .p7m (si toglie la busta della firma), Word .docx, Excel .xlsx, testo; le scansioni senza testo
# con il riconoscimento del testo di Windows (prj_ocr.ps1: motore OCR di Windows, nessun programma installato, nulla esce dal PC tranne il testo mandato al programma).
# I file si aprono sempre in sola lettura; per l'OCR una copia temporanea va nella cartella stato e si cancella subito. Il testo va solo a igsait.com (HTTPS).
# v1.8.1: i record si leggono fino al numero indicato nell'intestazione del .dbf: un byte di «fine file» (0x1A) rimasto in mezzo all'archivio (canrighe di Project)
# fermava la lettura e i record successivi non arrivavano; ora quel record si salta e si conta, e la lettura continua.
import re, sys, os, json, gzip, hashlib, time, datetime, decimal, glob, urllib.request, urllib.error, urllib.parse, configparser, traceback, struct, socket, io, zipfile, html, subprocess, threading

QUI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, QUI)
from dbfread import DBF  # libreria dbfread (MIT) nella stessa cartella


class DBFIntero(DBF):
    """v1.8.1: come DBF, ma legge tutti i record dichiarati nell'intestazione; un separatore 0x1A in mezzo (non alla fine) è un record rovinato che si salta."""
    saltati = 0

    def _iter_records(self, record_type=b' '):
        with open(self.filename, 'rb') as infile, self._open_memofile() as memofile:
            infile.seek(self.header.headerlen, 0)
            parse = self.parserclass(self, memofile).parse
            read = infile.read
            for _ in range(self.header.numrecords):
                sep = read(1)
                if sep == b'':
                    break
                if sep == record_type:
                    yield self.recfactory([(f.name, parse(f, read(f.length))) for f in self.fields])
                else:
                    if sep != b'*':
                        self.saltati += 1
                    infile.seek(self.header.recordlen - 1, 1)

VERSIONE = '1.8.1'
LOTTO = 1500


REGISTRO = []  # righe del giro, mandate al programma alla fine (registro archiviato)


def log(msg):
    riga = '%s %s' % (datetime.datetime.now().strftime('%Y-%m-%d %H:%M:%S'), msg)
    print(riga)
    REGISTRO.append(riga)
    try:
        p = os.path.join(QUI, 'prj_agente.log')
        if os.path.exists(p) and os.path.getsize(p) > 5_000_000:
            os.replace(p, p + '.1')
        with open(p, 'a', encoding='utf-8') as f:
            f.write(riga + '\n')
    except Exception:
        pass


cfg = configparser.ConfigParser()
cfg.read(os.path.join(QUI, 'prj_agente.ini'), encoding='utf-8-sig')  # utf-8-sig: il file salvato da PowerShell ha il BOM
URL = cfg.get('agente', 'url', fallback='https://igsait.com/api.php?a=prjc_sync')
CODICE = cfg.get('agente', 'codice', fallback='')
CARTELLA = cfg.get('agente', 'cartella', fallback=r'J:\Ditte\IGSA')
TITANO = cfg.get('agente', 'titano', fallback='').strip()
ARCHIVIO = cfg.get('agente', 'archivio', fallback='').strip()
PROJECT = cfg.get('agente', 'project', fallback='si').strip().lower() not in ('no', '0', 'false')  # no = agente della sola cartella 150_Cantieri


def percorso_rete(c):
    """Un'unità mappata (J:) non si vede dalle operazioni pianificate né da PowerShell come amministratore: si usa il percorso di rete (\\\\server\\...) salvato da Windows."""
    if os.path.isdir(c) or len(c) < 2 or c[1] != ':' or os.name != 'nt':
        return c
    try:
        import winreg
        with winreg.OpenKey(winreg.HKEY_CURRENT_USER, 'Network\\' + c[0].upper()) as k:
            unc = winreg.QueryValueEx(k, 'RemotePath')[0]
        return unc.rstrip('\\') + c[2:]
    except Exception:
        return c


CARTELLA = percorso_rete(CARTELLA)
STATO = os.path.join(QUI, 'stato')
os.makedirs(STATO, exist_ok=True)


def chiama(fase, dati=None, query=''):
    url = URL + '&fase=' + fase + query
    corpo = None
    h = {'X-Token': CODICE, 'User-Agent': 'IGSA-agente-project/' + VERSIONE}
    if dati is not None:
        corpo = gzip.compress(json.dumps(dati, ensure_ascii=False, default=str).encode('utf-8'))
        h['Content-Type'] = 'application/json'
        h['Content-Encoding'] = 'gzip'
    for tentativo in range(4):
        try:
            r = urllib.request.Request(url, data=corpo, headers=h, method='POST' if corpo is not None else 'GET')
            with urllib.request.urlopen(r, timeout=180) as x:
                return json.loads(x.read().decode('utf-8'))
        except urllib.error.HTTPError as e:
            testo = e.read()[:300].decode('utf-8', 'replace')
            if e.code in (400, 401, 403, 404, 409):
                raise RuntimeError('HTTP %s %s' % (e.code, testo))
            err = 'HTTP %s %s' % (e.code, testo)
        except Exception as e:
            err = str(e)
        log('  nuovo tentativo (%s): %s' % (tentativo + 1, err))
        time.sleep(5 * (tentativo + 1))
    raise RuntimeError(err)


def intestazione(p):
    """Numero di record e campi letti dall'intestazione del .dbf (veloce, senza leggere i dati)."""
    with open(p, 'rb') as f:
        h = f.read(32)
        n = struct.unpack('<I', h[4:8])[0]
        lh = struct.unpack('<H', h[8:10])[0]
        d = f.read(lh - 32)
    campi = []
    for i in range(0, len(d), 32):
        if d[i] in (0x0D, 0x00):
            break
        nome = d[i:i + 11].split(b'\0')[0].decode('ascii', 'replace')
        campi.append([nome, chr(d[i + 11]), d[i + 16], d[i + 17]])
    return n, campi


def valore(v):
    if v is None:
        return None
    if isinstance(v, str):
        v = v.strip()
        return v or None
    if isinstance(v, (datetime.datetime,)):
        return v.isoformat(sep=' ')
    if isinstance(v, datetime.date):
        return v.isoformat()
    if isinstance(v, decimal.Decimal):
        return float(v)
    if isinstance(v, (bytes, bytearray)):
        return None  # campi binari / generali: non servono
    return v


def tenere(r, filtro):
    """Filtro chiesto dal programma: [campo, 'inizia', testo] o [campo, 'pieno', '']."""
    for campo, op, val in filtro or []:
        x = r.get(campo)
        x = '' if x is None else str(x).strip()
        if op == 'inizia' and not x.upper().startswith(str(val).upper()):
            return False
        if op == 'pieno' and x == '':
            return False
        if op == 'da' and (x == '' or x < str(val)):
            return False
    return True


def leggi(p, campi=None, filtro=None):
    t = DBFIntero(p, encoding='cp1252', char_decode_errors='replace', ignore_missing_memofile=True, load=False)
    for r in t:
        if filtro and not tenere(r, filtro):
            continue
        d = {}
        for k, v in r.items():
            if campi and k not in campi:
                continue
            x = valore(v)
            if x is not None and x != '':
                d[k] = x
        yield d


def scegli_chiave(righe, richiesta):
    """Chiave del record: quella indicata dal programma, altrimenti ID o CODICE se unici, altrimenti l'impronta del record."""
    cand = [c.strip().upper() for c in richiesta.split(',') if c.strip()] if richiesta else None
    if cand:
        return cand
    campi = set().union(*[r.keys() for r in righe[:200]]) if righe else set()
    for c in ('ID', 'CODICE'):
        if c in campi:
            vals = [r.get(c) for r in righe]
            if None not in vals and len(set(map(str, vals))) == len(vals):
                return [c]
    return []


def impronta(d):
    return hashlib.sha1(json.dumps(d, sort_keys=True, ensure_ascii=False, default=str).encode('utf-8')).hexdigest()


def stato_carica(tab):
    try:
        with open(os.path.join(STATO, tab + '.json'), encoding='utf-8') as f:
            return json.load(f)
    except Exception:
        return None


def stato_salva(tab, s):
    p = os.path.join(STATO, tab + '.json')
    with open(p + '.tmp', 'w', encoding='utf-8') as f:
        json.dump(s, f)
    os.replace(p + '.tmp', p)


def chiavi_server(tab):
    base, da = {}, 0
    while True:
        r = chiama('chiavi', query='&tabella=%s&da=%d' % (tab, da))
        for k, h in r['chiavi']:
            base[k] = h
        if len(r['chiavi']) < 50000:
            return base
        da += len(r['chiavi'])


def sincronizza(run, t, forza):
    inizio = time.time()
    tab, file = t['tabella'], t['file']
    p = os.path.join(CARTELLA, file)
    st = os.stat(p)
    prec = stato_carica(tab)
    proiezione = json.dumps([t.get('campi') or [], t.get('filtro') or []])  # campi e righe chiesti dal programma: se cambiano si rimanda tutto
    if not forza and prec and prec.get('mtime') == st.st_mtime and prec.get('size') == st.st_size and len(prec.get('hash', {})) == t['righeServer'] and prec.get('chiaveRichiesta', '') == t['chiave'] and prec.get('proiezione', '[[], []]') == proiezione:
        return None  # file non cambiato
    campi = set(t['campi']) if t.get('campi') else None
    righe = [r for r in leggi(p, campi, t.get('filtro'))]
    chiave = scegli_chiave(righe, t['chiave'])
    nuovo, visti = {}, {}
    dati = {}
    for r in righe:
        h = impronta(r)
        k = '|'.join(str(r.get(c, '')) for c in chiave) if chiave else h
        if k in visti:  # chiave ripetuta: si distingue con un contatore
            visti[k] += 1
            k = '%s#%d' % (k, visti[k])
        else:
            visti[k] = 1
        nuovo[k] = h
        dati[k] = r
    if prec and len(prec.get('hash', {})) == t['righeServer'] and prec.get('chiave') == chiave:
        base = prec['hash']
    else:
        base = chiavi_server(tab)  # stato locale assente o diverso dal programma: si riparte da quello che ha il programma
    su = [[k, h, dati[k]] for k, h in nuovo.items() if base.get(k) != h]
    giu = [k for k in base if k not in nuovo]
    n = {'nuovi': 0, 'cambiati': 0, 'eliminati': 0}
    pezzi = [su[i:i + LOTTO] for i in range(0, len(su), LOTTO)] or [[]]
    for i, pz in enumerate(pezzi):
        ultimo = i == len(pezzi) - 1
        r = chiama('lotto', {'run': run, 'tabella': tab, 'upsert': pz, 'elimina': giu if ultimo else [], 'fine': ultimo, 'chiaveUsata': ','.join(chiave) or '(impronta)',
                             'letti': len(nuovo), 'durata': round(time.time() - inizio, 1)})
        for x in n:
            n[x] += r.get(x, 0)
    stato_salva(tab, {'mtime': st.st_mtime, 'size': st.st_size, 'chiave': chiave, 'chiaveRichiesta': t['chiave'], 'proiezione': proiezione, 'hash': nuovo})
    return n


RIGA_TITANO = re.compile(r'^\d{2} (\d{2})/(\d{2})/(\d{4}) ')


def titano(dal, forza=''):
    """Titano scrive i file Scarico_gg-mm-aaaa.txt (uno per giorno di scarico, a volte con tutto lo storico). Per non elencare la cartella (lenta in rete)
    si cercano direttamente i nomi dei giorni: la prima volta dal giorno indicato dal programma, poi gli ultimi 10 giorni. Ogni file nuovo o cambiato
    si apre in sola lettura e si mandano le righe dal giorno indicato; il programma scarta quelle già ricevute.
    forza: richiesta «Riallinea adesso» dal gestionale (un codice nuovo a ogni richiesta): si rimandano tutti i file dal giorno indicato e si conferma la fine."""
    if not TITANO or not dal:
        return
    sp = os.path.join(STATO, 'titano.json')
    try:
        stato = json.load(open(sp, encoding='utf-8'))
    except Exception:
        stato = {}
    stato.setdefault('inviati', {})
    salva = lambda: json.dump(stato, open(sp, 'w', encoding='utf-8'))
    forzato = bool(forza) and stato.get('forza') != forza
    try:
        cart = percorso_rete(TITANO)
        if not os.path.isdir(cart):
            raise RuntimeError('cartella di Titano non raggiungibile: %s' % cart)
        oggi = datetime.date.today()
        g = datetime.date.fromisoformat(dal)
        if stato['inviati'] and not forzato:
            g = max(g, oggi - datetime.timedelta(days=10))
        if forzato:
            log('Titano: riallineamento richiesto dal gestionale, rimando i file dal %s' % dal)
        mandati = 0
        while g <= oggi:
            nome = 'Scarico_%02d-%02d-%04d.txt' % (g.day, g.month, g.year)
            g += datetime.timedelta(days=1)
            try:
                st = os.stat(os.path.join(cart, nome))
            except OSError:
                continue  # quel giorno Titano non ha scritto il file
            firma = [st.st_mtime, st.st_size]
            if not forzato and stato['inviati'].get(nome) == firma:
                continue
            with open(os.path.join(cart, nome), 'rb') as f:  # sola lettura
                testo = f.read().decode('latin-1')
            righe = []
            for l in testo.splitlines():
                m = RIGA_TITANO.match(l)
                if m and '%s-%s-%s' % (m.group(3), m.group(2), m.group(1)) >= dal:
                    righe.append(l.rstrip())
            nuove = 0
            for i in range(0, max(1, len(righe)), 4000):
                r = chiama('titano', {'agente': socket.gethostname(), 'versione': VERSIONE, 'file': nome, 'blocco': i // 4000, 'righe': righe[i:i + 4000]})
                nuove += r.get('nuove', 0)
            log('Titano: %s, %d righe, %d nuove' % (nome, len(righe), nuove))
            stato['inviati'][nome] = firma
            mandati += 1
            salva()  # a ogni file: se si interrompe, riparte da qui
        if forzato:
            chiama('titano', {'agente': socket.gethostname(), 'versione': VERSIONE, 'fine': 1, 'richiesta': forza, 'file': '', 'righe': [], 'mandati': mandati})
            stato['forza'] = forza
            log('Titano: riallineamento finito, %d file' % mandati)
        elif mandati == 0 and '--titano' in sys.argv:
            log('Titano: nessun file nuovo o cambiato')
        stato.pop('errore', None)
        salva()
    except Exception as e:
        err = str(e)[:400]
        if stato.get('errore') != err:  # lo stesso errore si segnala una volta sola
            log('Titano: ERRORE %s' % err)
            try:
                chiama('titano', {'agente': socket.gethostname(), 'versione': VERSIONE, 'errore': err})
            except Exception:
                pass
            stato['errore'] = err
            try:
                salva()
            except Exception:
                pass


ARC_LOTTO = 500
ARC_ZIP = 2000


def arc_salta(nome, salta):
    n = nome.lower()
    return n in salta or n.startswith('~$')


def arc_impronta(p, conta):
    h = hashlib.sha256()
    with open(p, 'rb') as f:  # sola lettura
        while True:
            b = f.read(1 << 20)
            if not b:
                break
            h.update(b)
            conta[0] += len(b)
    return h.hexdigest()


def arc_zip(p):
    try:
        import zipfile
        with zipfile.ZipFile(p) as z:  # solo l'elenco: niente viene estratto
            info = z.infolist()
            return {'n': len(info), 'voci': [[i.filename, i.file_size] for i in info[:ARC_ZIP]]}
    except Exception:
        return None


def archivio(a, ore=None):
    """Indice della cartella 150_Cantieri: elenco dei file, impronta dei nuovi o cambiati, invio delle differenze. Lo stato locale (stato\\archivio.json)
    ricorda per ogni file dimensione, data e impronta già mandate: i file non cambiati non si rileggono; un file spostato (stesso nome, dimensione e data)
    non si rilegge. Le cartelle che non si riescono a leggere non contano come cancellate. Si ferma dopo le ore indicate e riprende alla scansione dopo."""
    blocco = os.path.join(QUI, 'archivio.lock')
    if os.path.exists(blocco) and time.time() - os.path.getmtime(blocco) < 4 * 3600:
        log('Archivio: un\'altra scansione è in corso: esco.')
        return 0
    base = {'agente': socket.gethostname(), 'versione': VERSIONE, 'origine': a.get('origine', 'manuale')}
    radice = percorso_rete(ARCHIVIO) if ARCHIVIO else ''
    if not radice and '--archivio' not in sys.argv:
        return 0  # questo PC non ha la cartella 150_Cantieri nel file .ini (per esempio un agente di riserva): la scansione la fa il PC che ce l'ha
    if not radice or not os.path.isdir(radice):
        err = 'cartella 150_Cantieri non impostata in prj_agente.ini (voce archivio)' if not radice else 'cartella non raggiungibile da %s: %s' % (socket.gethostname(), radice)
        log('Archivio: ERRORE ' + err)
        chiama('arc_inizio', dict(base, errore=err, solo=0 if PROJECT else 1))
        return 1
    open(blocco, 'w').close()
    try:
        sp = os.path.join(STATO, 'archivio.json')
        try:
            stato = json.load(open(sp, encoding='utf-8'))
            if stato.get('radice') != radice:
                stato = {}
        except Exception:
            stato = {}
        F = stato.get('f', {})
        if not F:
            a = dict(a, tutto=True)  # stato locale assente (prima volta o agente reinstallato): l'elenco si manda completo  # percorso relativo -> [byte, data, impronta]
        tutto = bool(a.get('tutto'))
        r = chiama('arc_inizio', dict(base, cartella=radice, tutto=1 if tutto else 0, solo=0 if PROJECT else 1))
        run = r['run']
        salta = set(r.get('salta') or [])
        inizio = time.time()
        limite = inizio + 3600 * float(ore if ore is not None else a.get('oreMax', 2.5))
        log('Archivio: scansione %s di %s%s' % (run, radice, ' (elenco completo)' if tutto else ''))
        # 1. elenco dei file (solo nomi, dimensioni e date)
        visti, errori, non_letti = {}, [], []
        pila = ['']
        while pila:
            rel = pila.pop()
            try:
                with os.scandir(os.path.join(radice, *rel.split('\\')) if rel else radice) as it:
                    for e in it:
                        r2 = (rel + '\\' + e.name) if rel else e.name
                        try:
                            if e.is_dir(follow_symlinks=False):
                                pila.append(r2)
                            elif e.is_file(follow_symlinks=False) and not arc_salta(e.name, salta):
                                st = e.stat()
                                visti[r2] = [st.st_size, int(st.st_mtime)]
                                if len(visti) % 25000 == 0:
                                    log('Archivio: %d file elencati finora...' % len(visti))
                        except OSError as x:
                            errori.append('%s: %s' % (r2, x))
            except OSError as x:
                errori.append('%s: %s' % (rel or radice, x))
                non_letti.append(rel + '\\')
        log('Archivio: %d file elencati in %.0f s, %d errori di lettura' % (len(visti), time.time() - inizio, len(errori)))
        # sicurezza: se si vede molto meno di prima (rete o permessi), non si cancella nulla
        dentro = lambda k: any(k.startswith(n) for n in non_letti)
        via = [k for k in F if k not in visti and not dentro(k)]
        if F and len(visti) < 0.5 * len(F):
            errori.append('visti %d file contro %d della scansione precedente: nessuna cancellazione (controllare rete e permessi)' % (len(visti), len(F)))
            via = []
        # file spostati: stesso nome, dimensione e data di uno sparito -> stessa impronta, non si rileggono
        sparito = {}
        for k in via:
            sparito.setdefault((k.rsplit('\\', 1)[-1].lower(), F[k][0], F[k][1]), F[k][2])
        nuovi = [k for k, v in visti.items() if k not in F or F[k][0] != v[0] or F[k][1] != v[1]]
        nuovi.sort()
        letti = [0]
        coda, spediti, da_leggere = [], 0, 0
        salvato = [time.time()]
        def salva(forza=False):
            if forza or time.time() - salvato[0] > 300:  # lo stato si salva ogni 5 minuti (se si interrompe, il programma se ne accorge e chiede l'elenco completo)
                with open(sp + '.tmp', 'w', encoding='utf-8') as f:
                    json.dump({'radice': radice, 'f': F}, f)
                os.replace(sp + '.tmp', sp)
                salvato[0] = time.time()
        def manda(fine_elimina=None):
            nonlocal coda, spediti
            if not coda and not fine_elimina:
                return
            chiama('arc_lotto', {'run': run, 'voci': coda, 'elimina': fine_elimina or []})
            for v in coda:
                F[v[0]] = [v[1], v[2], v[3]]
            for k in fine_elimina or []:
                F.pop(k, None)
            spediti += len(coda)
            coda = []
            salva()
        # 2. elenco completo chiesto dal programma: si rimandano i file già noti e non cambiati (senza rileggerli)
        if tutto:
            noti = [[k, v[0], v[1], F[k][2], None] for k, v in visti.items() if k in F and F[k][0] == v[0] and F[k][1] == v[1]]
            for i in range(0, len(noti), ARC_LOTTO * 4):
                coda = noti[i:i + ARC_LOTTO * 4]
                manda()
        # 3. impronta dei file nuovi o cambiati, a lotti
        ultimo = time.time()
        for i, k in enumerate(nuovi):
            if time.time() > limite:
                da_leggere = len(nuovi) - i
                log('Archivio: tempo finito, %d file da leggere alla prossima scansione' % da_leggere)
                break
            s, m = visti[k]
            h = sparito.get((k.rsplit('\\', 1)[-1].lower(), s, m))
            z = None
            try:
                if not h:
                    p = os.path.join(radice, *k.split('\\'))
                    h = arc_impronta(p, letti)
                    if k.lower().endswith('.zip'):
                        z = arc_zip(p)
            except OSError as x:
                errori.append('%s: %s' % (k, x))
                continue
            coda.append([k, s, m, h, z])
            if len(coda) >= ARC_LOTTO or time.time() - ultimo > 60:
                manda()
                ultimo = time.time()
        manda()
        for i in range(0, len(via), 5000):
            manda(via[i:i + 5000])
        salva(True)
        completo = da_leggere == 0 and not non_letti
        r = chiama('arc_fine', {'run': run, 'totale': len(F), 'daLeggere': da_leggere, 'byte': letti[0], 'errori': errori[:50], 'completo': 1 if completo else 0})
        log('Archivio: fine scansione %s: %d mandati, %d tolti, %.1f GB letti, %d nell\'indice, %d errori (%.0f min)' % (run, spediti, len(via), letti[0] / 1e9, r.get('file', 0), len(errori), (time.time() - inizio) / 60))
        return 1 if errori else 0
    except Exception as e:
        log('Archivio: ERRORE %s\n%s' % (e, traceback.format_exc()))
        return 1
    finally:
        try:
            os.remove(blocco)
        except Exception:
            pass


# ---------------- v1.7.0: testo dei documenti ----------------

def der_contenuto(b):
    """Contenuto di una busta di firma .p7m (CMS, DER): la stringa di ottetti più lunga, ricomposta se è a pezzi. Senza librerie esterne."""
    migliore = [b'']
    def leggi_tl(i):
        t = b[i]; i += 1
        if t & 0x1f == 0x1f:
            while b[i] & 0x80:
                i += 1
            i += 1
        l = b[i]; i += 1
        if l == 0x80:
            return t, None, i
        if l & 0x80:
            n = l & 0x7f
            l = int.from_bytes(b[i:i + n], 'big'); i += n
        return t, l, i
    def giro_der(i, fine, prof):
        pezzi = []
        while i < fine and prof < 40:
            if i + 1 < len(b) and b[i] == 0 and b[i + 1] == 0:
                return pezzi, i + 2
            t, l, j = leggi_tl(i)
            costruito = bool(t & 0x20)
            if l is None:  # lunghezza indefinita
                sotto, k = giro_der(j, fine, prof + 1)
                if (t & 0x1f) == 4:
                    pezzi.append(b''.join(sotto))
                i = k
                continue
            if costruito:
                sotto, _ = giro_der(j, j + l, prof + 1)
                if (t & 0x1f) == 4:
                    pezzi.append(b''.join(sotto))
            elif (t & 0x1f) == 4:
                pezzi.append(b[j:j + l])
                if l > len(migliore[0]):
                    migliore[0] = b[j:j + l]
            i = j + l
        for p in pezzi:
            if len(p) > len(migliore[0]):
                migliore[0] = p
        return pezzi, i
    try:
        giro_der(0, len(b), 0)
    except Exception:
        pass
    return migliore[0]


def testo_docx(b):
    z = zipfile.ZipFile(io.BytesIO(b))
    x = z.read('word/document.xml').decode('utf-8', 'replace')
    x = re.sub(r'</w:p>|<w:br/>|<w:tab/>', lambda m: '\n' if m.group(0) != '<w:tab/>' else '\t', x)
    return html.unescape(re.sub(r'<[^>]+>', '', x))


def testo_xlsx(b, max_car):
    z = zipfile.ZipFile(io.BytesIO(b))
    ss = []
    if 'xl/sharedStrings.xml' in z.namelist():
        x = z.read('xl/sharedStrings.xml').decode('utf-8', 'replace')
        ss = [html.unescape(re.sub(r'<[^>]+>', '', si)) for si in re.findall(r'<si>(.*?)</si>', x, re.S)]
    out, tot = [], 0
    for n in sorted(k for k in z.namelist() if re.match(r'xl/worksheets/sheet\d+\.xml$', k)):
        x = z.read(n).decode('utf-8', 'replace')
        out.append('=== foglio %s ===' % n.rsplit('/', 1)[-1][5:-4])
        for riga in re.findall(r'<row[^>]*>(.*?)</row>', x, re.S):
            celle = []
            for attr, corpo in re.findall(r'<c\b([^>]*?)(?:/>|>(.*?)</c>)', riga, re.S):  # 1.7.1: anche le celle vuote <c .../>
                v = re.search(r'<v>(.*?)</v>', corpo, re.S)
                if 't="s"' in attr and v:
                    try:
                        celle.append(ss[int(v.group(1))])
                    except Exception:
                        pass
                elif 't="inlineStr"' in attr:
                    celle.append(html.unescape(re.sub(r'<[^>]+>', '', corpo)))
                elif v:
                    celle.append(html.unescape(v.group(1)))
            if any(c.strip() for c in celle):
                r = '\t'.join(re.sub(r'\s+', ' ', c) for c in celle)  # 1.7.1: a capo e tabulazioni dentro una cella non spezzano la riga
                out.append(r); tot += len(r)
            if tot > max_car:
                return '\n'.join(out)
    return '\n'.join(out)


def testo_pdf(b, max_pag):
    import pypdf  # nella cartella dell'agente
    r = pypdf.PdfReader(io.BytesIO(b), strict=False)
    if r.is_encrypted:
        try:
            r.decrypt('')
        except Exception:
            raise RuntimeError('PDF protetto')
    n = len(r.pages)
    pezzi = []
    for i in range(min(n, max_pag)):
        try:
            pezzi.append('=== pagina %d ===\n%s' % (i + 1, r.pages[i].extract_text() or ''))
        except Exception as e:
            pezzi.append('=== pagina %d === (non leggibile: %s)' % (i + 1, str(e)[:80]))
    return '\n'.join(pezzi), n


def ocr(b, est, max_pag):
    """Riconoscimento del testo con il motore di Windows (prj_ocr.ps1) su una copia temporanea nella cartella stato."""
    if os.name != 'nt':
        raise RuntimeError('OCR disponibile solo su Windows')
    tmp = os.path.join(STATO, 'ocr_temporaneo' + est)
    with open(tmp, 'wb') as f:
        f.write(b)
    try:
        r = subprocess.run(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', os.path.join(QUI, 'prj_ocr.ps1'), '-File', tmp, '-MaxPagine', str(max_pag)],
                           capture_output=True, timeout=900, creationflags=0x08000000)
        out = r.stdout.decode('utf-8', 'replace')
        if r.returncode != 0 and not out.strip():
            raise RuntimeError('OCR: ' + r.stderr.decode('utf-8', 'replace').strip()[:250])
        m = re.match(r'#PAGINE (\d+)', out)
        return re.sub(r'^#PAGINE \d+\s*', '', out), int(m.group(1)) if m else None
    finally:
        try:
            os.remove(tmp)
        except Exception:
            pass


def apri_busta(b):
    """1.8.0: contenuto di una busta di firma CMS (.p7m) con asn1crypto (anche BER a lunghezza indefinita); None se non è una busta."""
    if b[:2] in (b'MI', b'--'):  # firma in base64 (anche PEM)
        try:
            import base64
            b = base64.b64decode(re.sub(rb'-----[^-]+-----|\s', b'', b), validate=False)
        except Exception:
            return None
    if not b or b[0] != 0x30 or b'\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02' not in b[:80]:
        return None
    try:
        from asn1crypto import cms  # nella cartella dell'agente (MIT)
        c = cms.ContentInfo.load(b)['content']['encap_content_info']['content']
        v = c.native if c is not None else None
        if v:
            return v
    except Exception:
        pass
    v = der_contenuto(b)  # metodo di prima, se asn1crypto non ce la fa
    return v or None


def tipo_di(b, nome):
    """1.8.0: tipo del contenuto dai primi byte (il nome può mentire: .PDF.P7M.pdf, file senza estensione), poi dall'estensione."""
    if b[:5] == b'%PDF-' or (b[:1024].find(b'%PDF-') >= 0 and b[:1] != b'\x30'):
        return 'pdf'
    if b[:4] == b'PK\x03\x04':
        try:
            n = zipfile.ZipFile(io.BytesIO(b)).namelist()
            return 'docx' if 'word/document.xml' in n else 'xlsx' if 'xl/workbook.xml' in n else 'zip'
        except Exception:
            return 'zip'
    if b[:8] == bytes.fromhex('D0CF11E0A1B11AE1'):
        try:
            import olefile
            o = olefile.OleFileIO(io.BytesIO(b))
            return 'doc' if o.exists('WordDocument') else 'xls' if (o.exists('Workbook') or o.exists('Book')) else 'ole'
        except Exception:
            return 'ole'
    if b[:6] == b'Rar!\x1a\x07':
        return 'rar'
    if b[:6] == b'7z\xbc\xaf\x27\x1c':
        return '7z'
    e = os.path.splitext(nome.lower())[1]
    return {'.txt': 'txt', '.csv': 'txt', '.jpg': 'img', '.jpeg': 'img', '.png': 'img', '.tif': 'img', '.tiff': 'img'}.get(e, e[1:] or 'sconosciuto')


def testo_doc(b):
    """1.8.0: testo di un documento Word 97-2003 (.doc), dalla tabella dei pezzi; olefile (BSD) nella cartella dell'agente."""
    import olefile
    o = olefile.OleFileIO(io.BytesIO(b))
    wd = o.openstream('WordDocument').read()
    flags = struct.unpack_from('<H', wd, 0x0A)[0]
    if flags & 0x0100:
        raise RuntimeError('documento Word protetto da password')
    tb = o.openstream('1Table' if flags & 0x0200 else '0Table').read()
    fc, lcb = struct.unpack_from('<II', wd, 0x01A2)
    clx, i = tb[fc:fc + lcb], 0
    while i < len(clx) and clx[i] == 1:
        i += 3 + struct.unpack_from('<H', clx, i + 1)[0]
    if i >= len(clx) or clx[i] != 2:
        raise RuntimeError('documento Word non riconosciuto')
    plc = clx[i + 5:i + 5 + struct.unpack_from('<I', clx, i + 1)[0]]
    n = (len(plc) - 4) // 12
    cps = struct.unpack_from('<%dI' % (n + 1), plc, 0)
    out = []
    for k in range(n):
        f = struct.unpack_from('<I', plc, 4 * (n + 1) + 8 * k + 2)[0]
        ln = cps[k + 1] - cps[k]
        if f & 0x40000000:
            s = (f & 0x3FFFFFFF) // 2
            out.append(wd[s:s + ln].decode('cp1252', 'replace'))
        else:
            out.append(wd[f:f + 2 * ln].decode('utf-16-le', 'replace'))
    t = ''.join(out)
    t = re.sub('\x13[^\x13\x14\x15]*\x14', '', t)
    t = re.sub('\x13[^\x13\x14\x15]*\x15', '', t)
    t = t.replace('\x15', '').replace('\r', '\n').replace('\x07', '\t').replace('\x0b', '\n').replace('\x0c', '\n')
    return re.sub('[\x00-\x08\x0e-\x1f]', '', t)


def testo_xls(b, max_car):
    """1.8.0: testo di un Excel 97-2003 (.xls) con xlrd (BSD) nella cartella dell'agente."""
    import xlrd
    wb = xlrd.open_workbook(file_contents=b, on_demand=True)
    out, tot = [], 0
    for sh in wb.sheets():
        out.append('=== foglio %s ===' % sh.name)
        for i in range(sh.nrows):
            celle = [str(v) for v in sh.row_values(i)]
            if any(c.strip() for c in celle):
                r = '\t'.join(re.sub(r'\s+', ' ', c) for c in celle)
                out.append(r); tot += len(r)
            if tot > max_car:
                return '\n'.join(out)
    return '\n'.join(out)


SETTEZIP = [r'C:\Program Files\7-Zip\7z.exe', r'C:\Program Files (x86)\7-Zip\7z.exe']


def testo_archivio(b, tipo, nome, o, prof):
    """1.8.0: testo dei file dentro un archivio (.zip sempre; .rar e .7z solo se sul PC c'è 7-Zip), uno dopo l'altro con il loro nome."""
    max_car = int(o.get('maxCaratteri', 400000))
    voci = []
    if tipo == 'zip':
        z = zipfile.ZipFile(io.BytesIO(b))
        for i in z.infolist()[:200]:
            if not i.is_dir() and i.file_size <= 60_000_000:
                voci.append((i.filename, z.read(i)))
    else:
        exe = next((x for x in SETTEZIP if os.path.exists(x)), None)
        if not exe:
            raise NonLeggibile('archivio %s: per leggerlo serve 7-Zip sul PC dell\'agente' % tipo.upper())
        import tempfile, shutil
        d = tempfile.mkdtemp(prefix='arc_', dir=STATO)
        try:
            f = os.path.join(d, 'archivio.' + tipo)
            with open(f, 'wb') as h:
                h.write(b)
            subprocess.run([exe, 'x', '-y', '-p-', '-o' + os.path.join(d, 'x'), f], capture_output=True, timeout=600, creationflags=0x08000000 if os.name == 'nt' else 0)
            for rad, _, fs in os.walk(os.path.join(d, 'x')):
                for n in fs:
                    pp = os.path.join(rad, n)
                    if len(voci) < 200 and os.path.getsize(pp) <= 60_000_000:
                        with open(pp, 'rb') as h:
                            voci.append((os.path.relpath(pp, os.path.join(d, 'x')), h.read()))
        finally:
            shutil.rmtree(d, ignore_errors=True)
    pezzi, tot, pag, metodi, letti = [], 0, 0, set(), 0
    for n, x in voci:
        try:
            v = leggi_bytes(x, n.rsplit('/', 1)[-1], o, prof + 1)
        except NonLeggibile:
            continue
        except Exception as e:
            pezzi.append('=== file %s === (non letto: %s)' % (n, str(e)[:80]))
            continue
        if v.get('testo'):
            letti += 1
            pezzi.append('=== file %s ===\n%s' % (n, v['testo']))
            tot += len(v['testo']); pag += v.get('pagine') or 0; metodi.add(v.get('metodo') or '')
        if tot > max_car:
            break
    if not letti:
        if pezzi:
            raise RuntimeError('archivio %s: nessun file letto (%s)' % (tipo, ' · '.join(p[:120] for p in pezzi)[:200]))
        raise NonLeggibile('archivio %s senza file leggibili' % tipo)
    return {'stato': 'ocr' if metodi == {'ocr'} else 'letto', 'metodo': tipo, 'pagine': pag or None, 'testo': '\n'.join(pezzi)[:max_car]}


class NonLeggibile(Exception):
    pass


def leggi_bytes(b, nome, o, prof=0):
    """1.8.0: testo da un contenuto (buste di firma tolte, tipo riconosciuto dai byte, archivi aperti fino a 3 livelli)."""
    max_pag, max_car = int(o.get('maxPagine', 20)), int(o.get('maxCaratteri', 400000))
    for _ in range(5):  # buste annidate (.p7m.p7m), anche con il nome sbagliato (.PDF.P7M.pdf)
        c = apri_busta(b)
        if not c:
            break
        b = c
    while nome.lower().endswith('.p7m'):
        nome = nome[:-4]
    t = tipo_di(b, nome)
    if t == 'pdf':
        if b[:5] != b'%PDF-':
            b = b[b.find(b'%PDF-'):]
        tx, n = testo_pdf(b, max_pag)
        pulito = re.sub(r'=== pagina \d+ ===|\s', '', tx)
        if len(pulito) >= 40 * min(n or 1, max_pag) or not o.get('ocr'):
            return {'stato': 'letto' if len(pulito) >= 30 else 'vuoto', 'metodo': 'pdf', 'pagine': n, 'testo': tx[:max_car]}
        t2, n2 = ocr(b, '.pdf', max_pag)
        return {'stato': 'ocr', 'metodo': 'ocr', 'pagine': n2 or n, 'testo': t2[:max_car]}
    if t == 'docx':
        return {'stato': 'letto', 'metodo': 'docx', 'testo': testo_docx(b)[:max_car]}
    if t == 'xlsx':
        return {'stato': 'letto', 'metodo': 'xlsx', 'testo': testo_xlsx(b, max_car)[:max_car]}
    if t == 'doc':
        return {'stato': 'letto', 'metodo': 'doc', 'testo': testo_doc(b)[:max_car]}
    if t == 'xls':
        return {'stato': 'letto', 'metodo': 'xls', 'testo': testo_xls(b, max_car)[:max_car]}
    if t == 'txt':
        return {'stato': 'letto', 'metodo': 'txt', 'testo': b.decode('utf-8', 'replace')[:max_car]}
    if t in ('zip', 'rar', '7z') and prof < 3:
        return testo_archivio(b, t, nome, o, prof)
    if t == 'img' and o.get('ocr'):
        t2, _ = ocr(b, os.path.splitext(nome.lower())[1] or '.png', max_pag)
        return {'stato': 'ocr', 'metodo': 'ocr', 'pagine': 1, 'testo': t2[:max_car]}
    raise NonLeggibile('formato %s non leggibile' % t)


def leggi_testo(p, nome, o):
    """Testo di un file (sola lettura): {'stato', 'metodo', 'pagine', 'testo', 'errore'}."""
    with open(p, 'rb') as f:
        b = f.read()
    try:
        return leggi_bytes(b, nome, o)
    except NonLeggibile as e:
        return {'stato': 'non_leggibile', 'metodo': os.path.splitext(nome.lower())[1][1:5], 'errore': str(e)[:280]}


LIMITE_FILE = 20 * 60  # 1.7.2: tempo massimo per un file (l'OCR ha già il suo limite di 15 minuti)


def leggi_con_limite(p, nome, o):
    """Legge un file in un thread a parte: se non finisce entro LIMITE_FILE secondi restituisce None (il thread bloccato si chiude con il programma)."""
    esito = {}

    def lavoro():
        try:
            esito['v'] = leggi_testo(p, nome, o)
        except Exception as e:
            esito['v'] = {'stato': 'errore', 'errore': str(e)[:280]}
    t = threading.Thread(target=lavoro, daemon=True)
    t.start()
    t.join(LIMITE_FILE)
    return None if t.is_alive() else esito.get('v', {'stato': 'errore', 'errore': 'lettura non completata'})


def testi(o, minuti):
    """Legge i file che il programma chiede, a lotti, per al massimo «minuti» minuti."""
    blocco = os.path.join(QUI, 'testi.lock')
    if os.path.exists(blocco) and time.time() - os.path.getmtime(blocco) < 2 * 3600:
        log('Testi: un\'altra lettura è in corso: esco.')
        return 0
    radice = percorso_rete(ARCHIVIO) if ARCHIVIO else ''
    if not radice or not os.path.isdir(radice):
        log('Testi: cartella 150_Cantieri non raggiungibile: %s' % radice)
        return 1
    open(blocco, 'w').close()
    os.makedirs(STATO, exist_ok=True)
    fine, letti, err, bloccato = time.time() + 60 * minuti, 0, 0, False
    try:
        while time.time() < fine:
            r = chiama('txt_ordine', {'agente': socket.gethostname(), 'versione': VERSIONE, 'max': 60})
            L = r.get('file') or []
            if not L:
                break
            lotto, peso = [], 0
            for x in L:
                if time.time() > fine:
                    break
                p = os.path.join(radice, *x['percorso'].split('\\'))
                v = leggi_con_limite(p, x['percorso'].rsplit('\\', 1)[-1], dict(r, **{k: x[k] for k in ('maxPagine', 'maxCaratteri') if k in x}))  # 1.7.1: elenchi prezzi letti per intero
                if v is None:  # 1.7.2: lettura bloccata su questo file: si segna errore, si manda quanto letto e ci si ferma (il prossimo giro riparte dal file dopo)
                    log('Testi: lettura bloccata oltre %d minuti su %s: file saltato' % (LIMITE_FILE // 60, x['percorso']))
                    v = {'stato': 'errore', 'errore': 'lettura bloccata oltre %d minuti: file saltato' % (LIMITE_FILE // 60)}
                    bloccato = True
                if v.get('stato') == 'errore':
                    err += 1
                v['id'] = x['id']
                lotto.append(v); peso += len(v.get('testo') or '')
                letti += 1
                if peso > 3_000_000 or len(lotto) >= 25:
                    chiama('txt_lotto', {'file': lotto}); lotto, peso = [], 0
                if bloccato:
                    break
            if lotto:
                rr = chiama('txt_lotto', {'file': lotto})
                log('Testi: %d file letti finora, ne restano %s' % (letti, rr.get('restano')))
            if bloccato:
                break
        log('Testi: fine (%d file letti, %d errori, %.0f min)' % (letti, err, (time.time() - (fine - 60 * minuti)) / 60))
        return 0
    except Exception as e:
        log('Testi: ERRORE %s\n%s' % (e, traceback.format_exc()))
        return 1
    finally:
        try:
            os.remove(blocco)
        except Exception:
            pass


def main():
    rc = giro()
    arc = bool(ARC_ORDINE.get('esegui'))
    if ARC_ORDINE.get('esegui') or '--archivio' in sys.argv:
        if '--archivio' in sys.argv:
            ARC_ORDINE.setdefault('origine', 'manuale')
            ARC_ORDINE.setdefault('tutto', False)
        ore = float(sys.argv[sys.argv.index('--ore') + 1]) if '--ore' in sys.argv else None
        try:
            rc = archivio(ARC_ORDINE, ore) or rc
        except Exception as e:
            log('Archivio: ERRORE %s' % e)
            rc = 1
    if (TXT_ORDINE.get('esegui') and '--archivio' not in sys.argv) or '--testi' in sys.argv:  # v1.7.0: dopo la scansione (20 minuti) o da sola (40 minuti)
        try:
            rc = testi(TXT_ORDINE, float(sys.argv[sys.argv.index('--minuti') + 1]) if '--minuti' in sys.argv else (20 if arc else 40)) or rc
        except Exception as e:
            log('Testi: ERRORE %s' % e)
            rc = 1
    return rc


ARC_ORDINE = {}
TXT_ORDINE = {}


def giro():
    if not CODICE:
        log('Manca il codice nel file prj_agente.ini')
        return 2
    forza = '--tutto' in sys.argv
    solo = sys.argv[sys.argv.index('--tabella') + 1].lower() if '--tabella' in sys.argv else None
    origine = 'manuale'
    try:
        o = chiama('ordine', query='&agente=' + urllib.parse.quote(socket.gethostname()) + ('' if PROJECT else '&arc=solo'))
    except Exception as e:
        log('Programma non raggiungibile: %s' % e)
        return 1
    ARC_ORDINE.update(o.get('archivio') or {})
    TXT_ORDINE.update(o.get('testi') or {})
    if '--archivio' in sys.argv or not PROJECT:
        return 0  # solo la scansione della cartella 150_Cantieri (Project e Titano non si toccano)
    titano(o.get('titanoDal'), o.get('titanoForza', ''))  # a ogni controllo (ogni 15 minuti), solo se il file di Titano è cambiato
    if '--titano' in sys.argv:
        return 0  # solo Titano (prova a mano: python prj_agente.py --titano)
    if not ('--subito' in sys.argv or forza or solo):
        if not o.get('esegui'):
            return 0  # non è ora: nessun giro
        origine = o.get('origine', 'orario')
        log('Giro: %s' % o.get('motivo', ''))
    blocco = os.path.join(QUI, 'in_corso.lock')
    if os.path.exists(blocco) and time.time() - os.path.getmtime(blocco) < 3 * 3600:
        log('Un altro giro è ancora in corso: esco.')
        return 0
    open(blocco, 'w').close()
    errori, errT = [], {}
    try:
        inv = []
        file_dbf = sorted(glob.glob(os.path.join(CARTELLA, '*.[dD][bB][fF]'))) if os.path.isdir(CARTELLA) else []
        if not os.path.isdir(CARTELLA):
            errori.append('Cartella di Project non raggiungibile: %s (unità di rete non collegata per questo utente o percorso sbagliato in prj_agente.ini)' % CARTELLA)
        elif not file_dbf:
            errori.append('Nella cartella %s non ci sono archivi di Project (.dbf): controlla il percorso in prj_agente.ini' % CARTELLA)
        for e in errori:
            log('ERRORE: ' + e)
        for p in file_dbf:
            try:
                n, campi = intestazione(p)
                s = os.stat(p)
                inv.append({'file': os.path.basename(p), 'dimensione': s.st_size, 'modificato': int(s.st_mtime), 'righe': n, 'campi': campi})
            except Exception as e:
                inv.append({'file': os.path.basename(p), 'errore': str(e)[:300]})
                errori.append('%s: %s' % (os.path.basename(p), e))
        r = chiama('inventario', {'agente': socket.gethostname(), 'versione': VERSIONE, 'cartella': CARTELLA, 'tabelle': inv, 'origine': origine})
        run = r['run']
        log('Giro %s: %d archivi, %d da tenere allineati' % (run, len(inv), len(r['tabelle'])))
        for t in r['tabelle']:
            if solo and t['tabella'] != solo:
                continue
            try:
                inizio = time.time()
                n = sincronizza(run, t, forza)
                if n is not None:
                    log('  %-20s +%d ~%d -%d (%.0f s)' % (t['tabella'], n['nuovi'], n['cambiati'], n['eliminati'], time.time() - inizio))
            except Exception as e:
                errT[t['tabella']] = str(e)[:400]
                errori.append('%s: %s' % (t['tabella'], e))
                log('  ERRORE %s: %s' % (t['tabella'], e))
        log('Fine del giro %s (%d errori)' % (run, len(errori)))
        chiama('fine', {'run': run, 'errori': errori, 'erroriTabelle': errT, 'registro': '\n'.join(REGISTRO)})
        return 1 if errori else 0
    except Exception as e:
        log('ERRORE: %s\n%s' % (e, traceback.format_exc()))
        return 1
    finally:
        try:
            os.remove(blocco)
        except Exception:
            pass


if __name__ == '__main__':
    sys.exit(main())
