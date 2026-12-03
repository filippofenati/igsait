import sys,csv,collections,re,json,datetime,calendar,hashlib
sys.path.insert(0,__import__('os').path.dirname(__import__('os').path.abspath(__file__))); from mezzi_classi import classifica,SCARTA,norm,TIPI
import importlib.util
MJ=json.load(open('mz_match.json'))
def cart(p):
    if p[1] in ('A07_01 Autocarri_Autovetture','A07_02 Macchine operatrici') and len(p)>3: return '\\'.join(p[1:3])
    if p[1]=='A07_03 Rimorchi' and len(p)>4: return '\\'.join(p[1:4])
    if p[1] in ('MEZZI INTERGEOS','MEZZI AZ.AGR.ANGIMARI','LIBRETTI DIMENSIONE VERDE','A07_001_Targhe prova','A07_04_Manuali+CE_ATTREZZATURE+MAC.OP') and len(p)>3: return '\\'.join(p[1:3])
    return None
def fine_mese(y,m): return datetime.date(y,m,calendar.monthrange(y,m)[1])
def date_nome(n):
    out=[]
    for m in re.finditer(r'(?<!\d)(\d{1,2})[._\- ](\d{1,2})[._\- ](\d{4}|\d{2})(?!\d)',n):
        d,mo,y=int(m[1]),int(m[2]),int(m[3]); y=y+2000 if y<100 else y
        try: out.append(('g',datetime.date(y,mo,d)))
        except: pass
    if not out:
        for m in re.finditer(r'(?<!\d)(\d{1,2})[._\- ](\d{2}|\d{4})(?![\d._\- ]\d)',n):
            mo,y=int(m[1]),int(m[2]); y=y+2000 if y<100 else y
            if 1<=mo<=12 and 2000<y<2040: out.append(('m',fine_mese(y,mo)))
    return out
R=list(csv.DictReader(open('/mnt/user-data/uploads/cbc6400f-elenco_mezzi.csv',encoding='utf-8-sig')))
F=[]
for r in R:
    p=r['FullName'].split('\\'); nome=p[-1]
    if SCARTA.search(nome): continue
    c=cart(p); info=MJ.get(c) if c else None
    rel='\\'.join(p[len(c.split('\\'))+1:]) if c else '\\'.join(p[1:])
    t=classifica(rel.replace('\\','/'))
    mt=datetime.datetime.strptime(r['LastWriteTime'],'%d/%m/%Y %H:%M:%S').date()
    nn=norm(nome); D=date_nome(nn); data=None; scad=None
    if D and t!='foto':
        k,d=D[0]
        if (k=='m' or re.search(r'scad|fino|valid',nn)) and t in ('bollo','assicurazione','revisione','tachigrafo','verifica_gru','leasing','conto_proprio','carte','autorizzazioni','registro_controllo'): scad=d
        elif k=='g': data=d
    if not data: data=mt
    old=bool(re.search(r'(^|\\)old(\\|$)|\bold\b',rel.lower()))
    F.append({'percorso':r['FullName'],'dim':int(r['Length']),'cartella':c or '','mezzo':info['mezzo'] if info else None,'mezzoDesc':info['desc'] if info else '','tipo':t,'data':data.isoformat(),'scadenza':scad.isoformat() if scad else '','old':old,'rel':rel,
       'area':'manuali' if c and c.startswith('A07_04') else ('dismessi' if c and re.search(r'old|demolir|venduto',c.split('\\')[-1].lower()) else ('altro' if not c else 'mezzi'))})
json.dump(F,open('mz_piano.json','w'))
print(len(F), round(sum(f['dim'] for f in F)/1e9,2))
print(collections.Counter((f['area'],bool(f['mezzo'])) for f in F))
print(sorted(((t,n,round(sum(f['dim'] for f in F if f['tipo']==t and f['mezzo'])/1e9,2)) for t,n in collections.Counter(f['tipo'] for f in F if f['mezzo']).items()),key=lambda x:-x[1]))
A=collections.Counter(re.sub(r'\d','9',norm(f['rel']))[-50:] for f in F if f['mezzo'] and f['tipo']=='altro'); print(sum(A.values()),A.most_common(30))
print('scadenze trovate',sum(1 for f in F if f['scadenza']), collections.Counter(f['tipo'] for f in F if f['scadenza']).most_common(6))
big=collections.Counter(f['rel'].rsplit('.',1)[-1].lower() for f in F if f['mezzo']); print(big.most_common(8)); print('zip/mp4 GB',round(sum(f['dim'] for f in F if f['mezzo'] and f['rel'].lower().endswith(('.zip','.mp4','.mov')))/1e9,2))
