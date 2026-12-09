import json,re
r=json.load(open('/tmp/agg_raw.json'))
ESCL=re.compile(r'a corpo|acorpo|serv a corpo|servizi a corpo|ELENCO  PREZZI _CER|integrazione economie',re.I)
AQ_ESCL={'86':'il contratto ha già il listino EPU-L9-ATT2 collegato; l’elenco dell’AQ contiene solo 3 voci CER','119':'formato non leggibile in modo affidabile (codici e descrizioni spezzati)','33':'formato non leggibile in modo affidabile (codici spezzati)',
 '98':'codici su due righe e numerazione del prezzario regionale, abbinamento non affidabile','99':'come Lotto 1 FO','28':'voci NP e rimandi al Prezzario ER, non un elenco autonomo',
 '48':'Elenco Regione Marche: descrizioni stampate prima del codice','103':'Elenco Regione Marche: descrizioni stampate prima del codice','104':'Elenco Regione Marche: descrizioni stampate prima del codice','57':'scansione: testo non leggibile'}
PHP_ONLY={'43'}
out={};rep={};ATT={}
for aq,d in r.items():
    fs=[f for f in d['file'] if not ESCL.search(f['rel'].split('/')[-1]) and f['n']>0]
    if aq in PHP_ONLY: fs=[f for f in fs if f['src']=='php']
    PI=re.compile(r'PI0\d{3}')
    for f in fs:
        if f['liv']=='att' and PI.search(f['rel']):
            mm=[x for x in re.findall(r'/(\d{3})\.(\d{3})',f['rel']) if x[1]!='000'][0]; attc=mm[0]+mm[1]+'000000'
            ATT.setdefault(attc,{'aq':aq,'file':[]})['file'].append(f)
    fs=[f for f in fs if not (f['liv']=='att' and PI.search(f['rel']))]
    if aq in AQ_ESCL: rep[aq]={'codice':d['codice'],'desc':d['desc'],'stato':'non importato','motivo':AQ_ESCL[aq]}; continue
    aqf=[f for f in fs if f['liv']=='aq']
    if sum(f['n'] for f in aqf)<50: use=fs
    else: use=aqf
    use=sorted(use,key=lambda f:f['mod'],reverse=True)
    V={};conf=0
    for f in use:
        for v in f['voci']:
            c=v['codice']
            if c in V:
                if abs(V[c]['prezzo']-v['prezzo'])>0.0001: conf+=1
                continue
            V[c]=v
    if not V: rep[aq]={'codice':d['codice'],'desc':d['desc'],'stato':'non importato','motivo':'nessuna voce con codice e prezzo riconosciuta'}; continue
    out[aq]={'codice':d['codice'],'desc':d['desc'],'voci':list(V.values()),'file':[f['rel'] for f in use]}
    rep[aq]={'codice':d['codice'],'desc':d['desc'],'stato':'pronto','voci':len(V),'conflitti':conf,'file':[f['rel'].split('/')[-1]+f" ({f['n']})" for f in use],'esclusi':[f['rel'].split('/')[-1] for f in d['file'] if f not in use]}
art={}
for l in open('/tmp/art.tsv',errors='replace'):
    p=l.rstrip('\n').split('\t'); art[p[0]]=(p[1] if len(p)>1 else '').lower()
def tok(x): return set(re.findall(r'[a-zà-ù]{4,}',x.lower()[:80]))
SALT={}
def filtra(k,vv):
    keep=[]
    for v in vv:
        a=art.get(v['codice'])
        if a is not None:
            A,B=tok(a),tok(v['descrizione'])
            if A and B and len(A&B)/len(A|B)<0.25 and not (A<=B): SALT.setdefault(k,[]).append((v['codice'],a[:50],v['descrizione'][:50])); continue
        keep.append(v)
    return keep
for k in out: filtra(k,out[k]['voci']); rep[k]['voci']=len(out[k]['voci']); rep[k]['saltate']=len(SALT.get(k,[]))
json.dump(SALT,open('/tmp/salt.json','w'),ensure_ascii=False)
json.dump(out,open('/tmp/fin.json','w'),ensure_ascii=False); json.dump(rep,open('/tmp/rep.json','w'),ensure_ascii=False)
for aq,x in sorted(rep.items(),key=lambda x:x[1]['codice']): print(x['codice'][:3],aq,x['stato'],x.get('voci',''),x.get('conflitti',''),x.get('motivo',''))
print(sum(len(o['voci']) for o in out.values()))

att={}
for c,a in ATT.items():
    fs=sorted(a['file'],key=lambda f:f['mod'],reverse=True); V={}
    for f in fs:
        for v in f['voci']: V.setdefault(v['codice'],v)
    att[c]={'aq':a['aq'],'voci':list(V.values()),'file':[f['rel'] for f in fs]}
    print('ATT',c,len(V),[f['rel'].split('/')[-1] for f in fs])
json.dump(SALT,open('/tmp/salt.json','w'),ensure_ascii=False); json.dump(att,open('/tmp/fin_att.json','w'),ensure_ascii=False)
