import json,sys,time
sys.argv=['x','none'];exec(open('/home/claude/deploy/pubblica.py').read().split('az = sys.argv')[0])
R=json.load(open('/home/claude/aspi/rapportini.json'))
x=post({'azione':'storico_cont','fase':'inizio','azienda_id':1,'committente_id':9,'file':'RAPPORTINI 2024-2025-2026 - Totale netto rendicontato per contratto (04/12/2026)','impronta':''})
print(x); iid=x['id']; T={}
for i in range(0,len(R),400):
    t=time.time(); y=post({'azione':'storico_cont','fase':'lotto','id':iid,'rapportini':R[i:i+400]})
    if not y.get('ok'): print('ERR',y); sys.exit(1)
    for k,v in y['n'].items(): T[k]=T.get(k,0)+v
    print(min(i+400,len(R)),f'{time.time()-t:.1f}s',flush=True)
print(T)
z=post({'azione':'storico_cont','fase':'chiudi','id':iid}); print(json.dumps({k:z.get(k) for k in ('ok','collegamenti','tipi','errore')}))
