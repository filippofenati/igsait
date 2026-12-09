import re,sys,json
UM=r'(?:m²|m³|m2|m3|mq|mc|ml|m|kg|t|ton|q\.?li|ql|q|cad\.?|cadauno|cadauna|n\.?|nr\.?|h|ora|ore|l|lt|km|gg|giorno|giorni|mese|mesi|anno|%|a\s?corpo|corpo|ha|kw|cm|mm|mese/km|km/anno|ora/uomo)'
NUM=r'(\d{1,3}(?:\.\d{3})+,\d{2,4}|\d{1,3}(?:\.\d{3})+(?=\.?=)|\d+,\d{2,4}|\d+\.\d{2,4})'
RPA=re.compile(r'(?:^|\s{2,}|\t)('+UM+r')\s+(?:€\s*)?'+NUM+r'(?=\s|\.|$|\t)',re.I)
RPE=re.compile(r'€\.?\s*'+NUM+r'(?=\s|\.|$)')
CODE=re.compile(r'^\s{0,16}((?:[A-Z]{1,6}[.\-]){1,3}\d{1,6}(?:[.\-/_][A-Za-z0-9]{1,8}){0,7}|(?:[A-Z]{1,6}[.\-]){0,3}(?:[A-Z]{1,6})?\d{1,6}(?:[.\-/_][A-Za-z0-9]{1,8}){1,7}|[A-Z]{1,5}\d{2,6}(?:[.\-][A-Za-z0-9]{1,6}){0,5}|\d{5,8}[A-Z]{0,3}(?:\.\d{1,4})?)(?:\s*[–-]\s+|\s{1,}|$)(.*)$')
CER=re.compile(r'^\s*\d{1,3}\s+(\d{6})\s+(\d{6}\s?\*?)\s+(.*)$')
SUB=re.compile(r'^\s{2,}([a-z])\)\s+(.*)$')
HDR=re.compile(r'LISTINO PREZZI|Direzione Tecnica|CODICE\s+DESCRIZIONE|^\s*-?\s*\d{1,4}\s*-?\s*$|diconsi|Pag\.|pagina|autostrade//|Direzione Tronco|DESCRIZIONE\s+PREZZI|Manutenzione Ricorrente\s*$|Rev\.\s*\d',re.I)
UMW={'chilogrammo':'KG','kg':'KG','mq':'MQ','m2':'MQ','m²':'MQ','metro quadrato':'MQ','metro quadro':'MQ','mc':'MC','m3':'MC','m³':'MC','metro cubo':'MC','ml':'ML','metro lineare':'ML','metro':'M','cad':'CAD','cadauno':'CAD','ora':'H','h':'H','tonnellata':'T','t':'T','litro':'L','giorno':'GG','km':'KM','chilometro':'KM','mese':'MESE','anno':'ANNO','corpo':'A CORPO','a corpo':'A CORPO'}
def num(s):
    if ',' in s: s=s.replace('.','').replace(',','.')
    return float(s)
def umn(u):
    u=u.strip().lower().rstrip('.'); u=re.sub(r'\s+',' ',u)
    return {'m2':'M²','mq':'M²','m²':'M²','m3':'M³','mc':'M³','m³':'M³','cadauno':'CAD','cadauna':'CAD','nr':'N','ora':'H','ore':'H','lt':'L','corpo':'A CORPO','acorpo':'A CORPO','q.li':'Q','ql':'Q','giorni':'GG','giorno':'GG'}.get(u,u.upper())
def um_da_testo(t):
    m=list(re.finditer(r'per\s+(?:ogni\s+)?(chilogrammo|metro quadrato|metro quadro|metro cubo|metro lineare|metro|mq|m2|m²|mc|m3|m³|ml|kg|cadauno|cad|ora|tonnellata|litro|giorno|chilometro|km|mese|anno)\b',t,re.I))
    return UMW.get(m[-1].group(1).lower(),'') if m else ''
def parse(text):
    items=[];cur=None;par={}
    def flush():
        nonlocal cur
        if cur and cur.get('p') is not None:
            d=re.sub(r'\s+',' ',' '.join(cur['d'])).strip(' -–.;:')
            d=re.sub(r'\(diconsi[^)]*\)?','',d,flags=re.I).strip()
            pre=''
            for k in sorted(par,key=len,reverse=True):
                if cur['c']!=k and cur['c'].startswith(k) and cur['c'][len(k):len(k)+1] in '.-_': pre=par[k];break
            if cur.get('base'): pre=cur['base']
            dd=(pre+' '+d).strip() if pre and pre not in d else d
            items.append({'codice':cur['c'],'descrizione':dd[:3000],'um':cur.get('u') or um_da_testo(dd) ,'prezzo':cur['p']})
        elif cur and cur['d']:
            par[cur['c']]=re.sub(r'\s+',' ',' '.join(cur['d'])).strip(' -–.;:')[:600]
        cur=None
    def prezzo(l,c):
        m=RPA.search(l)
        if m: c['u']=umn(m.group(1)); c['p']=num(m.group(2)); return l[:m.start()]
        m=RPE.search(l)
        if m:
            g=m.group(1); c['p']=float(g.replace('.','')) if (',' not in g and l[m.end():m.end()+2].lstrip('.').startswith('=')) else num(g); return l[:m.start()]
        return l
    for l in text.split('\n'):
        if not l.strip() or (HDR.search(l) and not RPA.search(l) and not RPE.search(l)): continue
        m=CER.match(l)
        if m:
            flush(); cur={'c':m.group(1),'d':['CER '+m.group(2).replace(' ','')],'p':None}
            rest=prezzo(m.group(3),cur); cur['d'].append(rest); continue
        m=CODE.match(l)
        if m and not re.fullmatch(r'\d{1,4}[.,]\d{2}',m.group(1)) and not re.fullmatch(r'\d{1,2}[./]\d{1,2}[./]\d{2,4}',m.group(1)):
            flush(); cur={'c':m.group(1).strip().rstrip('.'),'d':[],'p':None}
            rest=prezzo(m.group(2),cur); cur['d'].append(rest); continue
        if cur is None: continue
        m=SUB.match(l)
        if m and (cur.get('p') is not None or cur.get('sub')):
            base=cur.get('base') or re.sub(r'\s+',' ',' '.join(cur['d'])).strip()
            pc=cur.get('pc',cur['c']); flush()
            cur={'c':pc+'.'+m.group(1),'pc':pc,'base':base,'d':[],'p':None,'sub':1}
            rest=prezzo(m.group(2),cur); cur['d'].append(rest); continue
        if m and cur.get('p') is None and not cur.get('sub'):
            base=re.sub(r'\s+',' ',' '.join(cur['d'])).strip(); pc=cur['c']; cur=None
            cur={'c':pc+'.'+m.group(1),'pc':pc,'base':base,'d':[],'p':None,'sub':1}
            rest=prezzo(m.group(2),cur); cur['d'].append(rest); continue
        if cur.get('p') is not None:
            # dopo il prezzo: righe "N. prest 120150" o note: ignora
            continue
        rest=prezzo(l,cur); cur['d'].append(rest.strip())
    flush()
    # dedup codice: tieni il primo
    seen=set();out=[]
    for i in items:
        if i['codice'] in seen: continue
        seen.add(i['codice']); out.append(i)
    return out
if __name__=='__main__':
    for f in sys.argv[1:]:
        v=parse(open(f,errors='replace').read()); print(f,len(v)); 
        for x in v[:4]+v[-2:]: print('  ',x['codice'],'|',x['um'],'|',x['prezzo'],'|',x['descrizione'][:110])
