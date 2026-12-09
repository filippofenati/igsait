import json,glob,os,re,subprocess,sys
sys.path.insert(0,'.'); import p2
m={}
for f in glob.glob('txt/_map_*.json'): m.update(json.load(open(f)))
sel=json.load(open('/tmp/ep_sel.json')); byf={r['file'].replace('\\','/'):r for r in sel}
BAD=re.compile(r'^\d{1,3}(\.\d{1,3})?$')
def ok(v):
    c=v['codice']
    if re.fullmatch(r'\d{6}\s?\*?',c) and not v['descrizione'].startswith('CER '): return False
    return len(c)>=5 and not BAD.match(c) and v['prezzo'] is not None and len(v['descrizione'])>=8 and v['prezzo']<1e7
def livello(rel):
    segs=rel.split('/')
    for s in segs:
        mm=re.match(r'^(\d{3})\.(\d{2,3})',s)
        if mm and mm.group(2) not in ('000',): return 'att'
    return 'aq'
res={}
for rel,h in m.items():
    r=byf.get(rel)
    if not r or re.search(r'prezzario|riserv',rel,re.I) or (r['aq']==121 and rel.lower().endswith('.xlsx')): continue
    a=json.load(open(f'an/{h}.json'))['voci'] if h else []
    b=p2.parse(open(f'txt/{h}.txt',errors='replace').read()) if h else []
    a=[v for v in a if ok(v)]; b=[v for v in b if ok(v)]
    best,src=(a,'php') if len(a)>=len(b) else (b,'py')
    res.setdefault(r['aq'],{'codice':r['codice'],'desc':r['desc'],'file':[]})['file'].append({'rel':rel,'mod':r['mod'],'liv':livello(rel),'n':len(best),'src':src,'voci':best,'txt':os.path.getsize(f'txt/{h}.txt') if h else 0})
json.dump(res,open('/tmp/agg_raw.json','w'),ensure_ascii=False)
for aq,d in sorted(res.items(),key=lambda x:x[1]['codice']):
    print(d['codice'][:3],aq,d['desc'][:40])
    for f in sorted(d['file'],key=lambda f:f['mod'],reverse=True): print('    ',f['liv'],f['n'],f['src'],f['mod'][:10],f['rel'].split('/')[-1][:60])
