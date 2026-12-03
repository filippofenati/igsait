import csv,collections,re,subprocess,json,unicodedata
def q(s): return [l.split('\t') for l in subprocess.run(['mysql','-N','prod_ora','-e',s],capture_output=True,text=True).stdout.splitlines()]
R=list(csv.DictReader(open('/mnt/user-data/uploads/cbc6400f-elenco_mezzi.csv',encoding='utf-8-sig')))
M=q("select id,codice,coalesce(targa,''),coalesce(matricola_int,''),coalesce(codice_project,''),descrizione,coalesce(matricola,''),stato from mezzi where azienda_id=1")
A=q("select id,codice,coalesce(matricola,''),descrizione from attrezzature where azienda_id=1")
T=lambda s:re.sub(r'[^A-Z0-9]','',s.upper())
bt={T(m[2]):m for m in M if T(m[2])}; bm={m[3].lstrip('0'):m for m in M if m[3]}; bc={m[1]:m for m in M}
def cart(p):
    # cartella del mezzo: livello sotto la categoria (per i rimorchi un livello in più)
    if p[1] in ('A07_01 Autocarri_Autovetture','A07_02 Macchine operatrici') and len(p)>3: return '\\'.join(p[1:3])
    if p[1]=='A07_03 Rimorchi' and len(p)>4: return '\\'.join(p[1:4])
    if p[1] in ('MEZZI INTERGEOS','MEZZI AZ.AGR.ANGIMARI','LIBRETTI DIMENSIONE VERDE','A07_001_Targhe prova') and len(p)>3: return '\\'.join(p[1:3])
    if p[1]=='A07_04_Manuali+CE_ATTREZZATURE+MAC.OP' and len(p)>3: return '\\'.join(p[1:3])
    return None
C=collections.Counter(cart(r['FullName'].split('\\')) for r in R)
res={}
for c,n in C.items():
    if not c: continue
    nome=c.split('\\')[-1]; m=None; how=''
    for t in re.findall(r'(?<![A-Z0-9])([A-Z]{2}) ?(\d{3}) ?([A-Z]{2})(?![A-Z0-9])',nome.upper()):
        k=''.join(t)
        if k in bt: m=bt[k]; how='targa'; break
    if not m:
        for t in re.findall(r'(?<![A-Z0-9])([A-Z]{2,3}) ?(\d{3,5}) ?([A-Z]{0,2})(?![A-Z0-9])',nome.upper()):
            k=''.join(t)
            if k in bt: m=bt[k]; how='targa'; break
    if not m:
        x=re.match(r'\s*(\d{2,4})',nome)
        if x and x[1].lstrip('0') in bm: m=bm[x[1].lstrip('0')]; how='matricola interna'
        elif x and x[1] in bc: m=bc[x[1]]; how='codice'
    res[c]={'n':n,'mezzo':m[0] if m else None,'desc':(m[1]+' · '+m[2]+' · '+m[5]) if m else '','come':how}
st=collections.Counter((c.split('\\')[0], 'abbinato' if v['mezzo'] else 'no') for c,v in res.items()); print(st)
print([c.split('\\')[-1] for c,v in res.items() if not v['mezzo'] and not c.startswith('A07_04')][:40])
json.dump(res,open('mz_match.json','w'))
