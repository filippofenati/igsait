import re,json,sys
L=open('/tmp/epu.txt').read().split('\n')
items=[];cur=None
codere=re.compile(r'^\s{0,6}([A-Z]{1,3}\.\d{3}(?:\.\d{2,3})?[a-z]?)\s{2,}(.*)$')
pricere=re.compile(r"^(.*?)\s{2,}([A-Za-z0-9²³/]{1,8})\s+€\s+([\d.,']+)\s*$")
skip=re.compile(r'Elenco Prezzi Unitari|Autostrada A1 Milano|Servizi di Manutenzione Ordinaria|Pagina \d|AUTOSTRADE PER L|ACCORDO QUADRO MISTO|CON UNICO OPERATORE|LOTTO 9/40|Servizi per la manutenzione|AUTOSTRADA A1 MILANO|PROGETTO ESECUTIVO|ELENCO PREZZI UNITARI|DESIGNAZIONE DEI LAVORI|ARTICOLO\s|SOMMINISTRAZIONI')
started=False
for l in L:
    if 'DESIGNAZIONE DEI LAVORI' in l: started=True
    if not started or skip.search(l) or not l.strip(): continue
    m=codere.match(l)
    if m:
        cur={'codice':m.group(1),'testo':[],'um':'','prezzo':None};items.append(cur);rest=m.group(2)
    elif cur: rest=l.strip()
    else: continue
    p=pricere.match(rest)
    if p: cur['testo'].append(p.group(1).strip());cur['um']=p.group(2);cur['prezzo']=float(p.group(3).replace("'",'').replace(',',''))
    else: cur['testo'].append(rest.strip())
out=[];par={}
for it in items:
    d=re.sub(r'\s+',' ',' '.join(it['testo'])).strip()
    it['desc']=d
    base=it['codice'].rsplit('.',1)[0] if it['codice'].count('.')>=2 else None
    if base and base in par: d=par[base]+' '+d
    if it['prezzo'] is None: par[it['codice']]=it['desc']; 
    out.append({'codice':it['codice'],'descrizione':d,'um':it['um'],'prezzo':it['prezzo']})
json.dump(out,open('/tmp/epu.json','w'),ensure_ascii=False,indent=0)
print(len(out),sum(1 for o in out if o['prezzo'] is not None))
for o in out: print(o['codice'],o['um'],o['prezzo'],o['descrizione'][:90])
