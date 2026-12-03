import json,hashlib,collections,subprocess,csv,re,sys
sys.path.insert(0,__import__('os').path.dirname(__import__('os').path.abspath(__file__))); from mezzi_classi import TIPI
def q(s): return [l.split('\t') for l in subprocess.run(['mysql','-N','prod_ora','-e',s],capture_output=True,text=True).stdout.splitlines()]
STATO={int(i):st for i,st in q("select id,stato from mezzi where azienda_id=1")}
F=json.load(open('mz_piano.json'))
k=lambda p: hashlib.sha1(p.encode()).hexdigest()
fr=lambda f:[k(f['percorso']),f['percorso'].split('\\')[-1],f['dim'],f['data'],f['percorso'],f['scadenza'] or None]
docs=[];usati=[];esclusi=collections.Counter()
G=collections.defaultdict(list)
for f in F:
    if f['area']!='mezzi' or not f['mezzo']: continue
    mz=int(f['mezzo'])
    if STATO.get(mz) not in ('in_forza','da_dismettere'): esclusi[STATO.get(mz)]+=1; continue
    agg=TIPI[f['tipo']][2]=='aggiorna'
    G[(mz,f['tipo'],'' if agg else f['data'])].append(f)
for (mz,t,_),L in sorted(G.items()):
    coppie=sorted({(f['data'],f['scadenza']) for f in L},key=lambda c:(c[1] or c[0]))
    att=coppie[-1]
    if TIPI[t][2]=='aggiorna':
        sto=[[d,s or None] for d,s in coppie[:-1]]
        # se la scadenza manca sull'attuale, prendi la più lontana
        scad=att[1] or max((s for d,s in coppie if s),default='')
    else: sto=[]; scad=att[1]
    docs.append({'mezzo':mz,'tipo':t,'data':att[0],'scadenza':scad,'storico':sto,'file':[fr(f) for f in L]}); usati+=[f['percorso'] for f in L]
# manuali per modello
M=collections.defaultdict(list)
for f in F:
    if f['area']!='manuali': continue
    x=f['cartella'].split('\\')[-1]
    if x.upper().startswith('01_OLD'):
        p=f['rel'].split('\\'); x=(p[0] if len(p)>1 else 'Vari')+' (old)'
    M[x.strip()[:80]].append(f)
man=[[m,[fr(f)[:5] for f in L]] for m,L in sorted(M.items())]
usati+=[f['percorso'] for L in M.values() for f in L]
json.dump({'documenti':docs,'manuali':man},open('mz_carico.json','w'))
with open('out/elenco_mezzi_file.csv','w',encoding='utf-8-sig',newline='') as o:
    w=csv.writer(o,delimiter=';'); w.writerow(['k','percorso'])
    for p in usati: w.writerow([k(p),p])
print('documenti',len(docs),'file',sum(len(d['file']) for d in docs),'GB',round(sum(f[2] for d in docs for f in d['file'])/1e9,2),'storico',sum(len(d['storico']) for d in docs))
print('modelli',len(man),'file manuali',sum(len(x[1]) for x in man),'GB',round(sum(f[2] for x in man for f in x[1])/1e9,2))
print('esclusi per stato',esclusi, 'mezzi',len({d['mezzo'] for d in docs}))
print(collections.Counter(d['tipo'] for d in docs).most_common())
print([m for m,_ in man][:15])
