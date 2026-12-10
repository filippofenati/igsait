import pandas as pd,re,warnings;warnings.filterwarnings('ignore')
from openpyxl import Workbook
from openpyxl.styles import Font,PatternFill,Alignment
from openpyxl.utils import get_column_letter
n=lambda s: re.sub(r'\s+',' ',str(s).upper().replace('"','').replace("'",'')).strip() if pd.notna(s) and str(s).strip()!='nan' else ''
d=pd.read_excel('/mnt/user-data/uploads/x/Tracking elementi barriere_RESTORED_20260730_115448 - Copia.xlsx',header=1).dropna(how='all'); d.columns=[str(c).strip() for c in d.columns]
d=d.reset_index(drop=True); d['riga_excel']=d.index+3
e=pd.read_excel('/mnt/user-data/uploads/x/CODICI INCIDENTE.xlsx',sheet_name='ELENCO CODICI').dropna(subset=['CODICE INTERNO'])
e['CODICE INTERNO']=e['CODICE INTERNO'].astype(str).str.strip()
rows=[l.rstrip('\n').split('\t',1) for l in open('/tmp/art.tsv',encoding='utf8',errors='replace')]
A={r[0]:r[1] for r in rows if len(r)==2}
A_desc={}
for c,ds in A.items(): A_desc.setdefault(n(ds),[]).append(c)
E_desc={};E_info={}
for _,r in e.iterrows():
    E_desc.setdefault(n(r['DESCRIZIONE']),set()).add(r['CODICE INTERNO']); E_info.setdefault(r['CODICE INTERNO'],r)
FORN={'MARCEGAGLIA':(59,'MARCEGAGLIA buildtech S.r.l.','certo'),'KIKAI':(1011,'Kikai SRL','certo'),'GECOVEN':(1001,'Gecoven','certo'),'CAR':(521,'CAR Segnaletica Stradale SRL','certo (DDT 655: CAR Ponte)'),
 'HYDROGEO':(862,'Hydrogeo S.R.L.','certo'),'IMEVA':(1677,'Imeva S.p.A.','certo (creato oggi)'),'TUBOSIDER':(1678,'Tubosider S.p.A.','certo (creato oggi)'),
 'GABAGLIO':(363,'Gabaglio Pierdomenico','da confermare (unico Gabaglio in anagrafica)'),'GABAGLIO_COSTRUZIONI IN FERRO':(363,'Gabaglio Pierdomenico','da confermare (unico Gabaglio in anagrafica)'),
 'EDIL SAN FELICE- KIKAI':(None,'','da decidere: Edil San Felice non è in anagrafica (materiale Kikai?)')}
# nastri: proposta dalle caratteristiche
def acc(s):
    s=n(s); m=re.search(r'S\s?(235|275|355)',s)
    if m: return 'S'+m.group(1)
    if 'FE360' in s or 'FE 360' in s: return 'S235'   # FE360 = vecchia sigla di S235
    return ''
def num(v):
    try: return float(str(v).replace(',','.'))
    except: return None
CODN={}
for c in e['CODICE INTERNO']:
    m=re.match(r'^([23]N)\.([\d,]+)SP([\d,]+)\.(S\d+)$',c)
    if m: CODN[(m.group(1),num(m.group(2)),num(m.group(3)),m.group(4))]=c
def prop_nastro(r):
    if n(r['Elemento'])!='NASTRO': return ''
    p=n(r['Particolari']); sez=n(r['Sez. [mm]'])
    if re.search(r'\bR\s?=?\s?\d|CCV|CVC|CONVESS|CONCAV|CURV|CALANDR|TERMINAL|RACCORD|ANGOL',p): return ''   # nastri curvi o pezzi speciali: niente proposte
    if sez not in ('2N','3N'): m=re.search(r'\b([23]N)\b',p); sez=m.group(1) if m else ''
    sp=num(r['Spes. [mm]']); lu=num(r['Lung. [mm]'])
    m=re.search(r'\b(\d[,.]\d{1,2})\b',p)
    if sp is None and m: sp=num(m.group(1))
    m=re.search(r'\b(3600|4000|4500|5333[,.]?3?|3000)\b',p)
    if lu is None and m: lu=num(m.group(1))
    a=acc(r['Acciaio']) or acc(p)
    if lu is not None and 5300<=lu<=5334: lu=5333.3
    return CODN.get((sez,lu,sp,a),'') if sez and sp and lu and a else ''
out=[]
for _,r in d.iterrows():
    de=n(r['Particolari']); f=str(r['Fornitore']).strip() if pd.notna(r['Fornitore']) else ''
    ci=''; stato='da collegare'; fonte=''
    if de and de in E_desc and len(E_desc[de])==1: ci=next(iter(E_desc[de])); stato='certo'; fonte='descrizione identica in CODICI INCIDENTE'
    elif de and de in A_desc and len(A_desc[de])==1: ci=A_desc[de][0]; stato='certo'; fonte='descrizione identica in anagrafica articoli'
    else:
        pc=prop_nastro(r)
        if pc: ci=pc; stato='proposta'; fonte='stesse caratteristiche (onde, lunghezza, spessore, acciaio; FE360 = S235)'
    fo=FORN.get(f,(None,'',''))
    cod=n(r['Codice punzonato']); 
    out.append({'Riga nel foglio':r['riga_excel'],'Azienda':r['Azienda'] if pd.notna(r['Azienda']) else '','Data DDT':r['Data DDT'].date() if isinstance(r['Data DDT'],pd.Timestamp) else (r['Data DDT'] if pd.notna(r['Data DDT']) else ''),
      'N. DDT':r['N. DDT'] if pd.notna(r['N. DDT']) else '','Fornitore (foglio)':f,'Fornitore in anagrafica':fo[1],'Id fornitore':fo[0] or '','Collegamento fornitore':fo[2] if f else 'manca nel foglio',
      'Codice punzonato':'' if cod in ('','//','/','-') else str(r['Codice punzonato']).strip(),'Codice mancante':'sì' if cod in ('','//','/','-') else '',
      'Elemento':n(r['Elemento']),'Particolari':str(r['Particolari']).strip() if pd.notna(r['Particolari']) else '','Sez.':r['Sez. [mm]'] if pd.notna(r['Sez. [mm]']) else '','Spes.':r['Spes. [mm]'] if pd.notna(r['Spes. [mm]']) else '',
      'Lung.':r['Lung. [mm]'] if pd.notna(r['Lung. [mm]']) else '','Int.':r['Int. [mm]'] if pd.notna(r['Int. [mm]']) else '','Acciaio':r['Acciaio'] if pd.notna(r['Acciaio']) else '',
      'Codice interno':ci,'Descrizione codice interno':(str(E_info[ci]['DESCRIZIONE']).strip() if ci in E_info else A.get(ci,'')),'Stato collegamento':stato,'Come':fonte,
      'Articolo già in anagrafica':('sì' if ci in A else 'no — da creare') if ci else '','Codice interno corretto (da compilare)':'',
      'Percorso archivio':str(r['Percorso Archivio']) if pd.notna(r['Percorso Archivio']) else (str(r['Percorso Archivio Vecchio']) if pd.notna(r['Percorso Archivio Vecchio']) else '')})
R=pd.DataFrame(out)
print(R['Stato collegamento'].value_counts().to_dict()); print(R['Collegamento fornitore'].value_counts().to_dict())
# descrizioni distinte
R['_k']=R[['Elemento','Particolari','Sez.','Spes.','Lung.','Int.','Acciaio']].astype(str).apply(lambda x:' | '.join(n(v) for v in x),axis=1)
G=[]
for k,g in R.groupby('_k',sort=False):
    st=g['Stato collegamento'].iloc[0]; cs=sorted(set(g['Codice interno'])-{''})
    G.append({'Elemento':g['Elemento'].iloc[0],'Particolari':g['Particolari'].iloc[0],'Sez.':g['Sez.'].iloc[0],'Spes.':g['Spes.'].iloc[0],'Lung.':g['Lung.'].iloc[0],'Int.':g['Int.'].iloc[0],'Acciaio':g['Acciaio'].iloc[0],'Righe':len(g),'Fornitori':', '.join(sorted(set(g['Fornitore (foglio)'])-{''})),
      'Codice interno':', '.join(cs),'Stato collegamento':'certo' if (g['Stato collegamento']=='certo').all() else ('proposta' if cs else 'da collegare') if not (g['Stato collegamento']=='certo').any() else 'certo (in parte)',
      'Articolo già in anagrafica':', '.join(sorted(set(g['Articolo già in anagrafica'])-{''})),'Codice interno corretto (da compilare)':''})
G=pd.DataFrame(G).sort_values(['Stato collegamento','Righe'],ascending=[True,False])
# codici interni
C=[]
for c,r in E_info.items():
    C.append({'Codice interno':c,'Descrizione':str(r['DESCRIZIONE']).strip(),'Codice punzonato':'' if n(r['CODICE PUNZONATO']) in ('','0') else str(r['CODICE PUNZONATO']).strip(),'Codice fornitore':str(r['CODICE FORNITORE']).split('.')[0] if pd.notna(r['CODICE FORNITORE']) else '',
      'Peso':r['PESO'] if pd.notna(r['PESO']) else '','In anagrafica articoli':'sì: '+A[c] if c in A else 'no — da creare (in attesa)','Righe del tracking collegate':int((R['Codice interno']==c).sum())})
C=pd.DataFrame(C).sort_values(['In anagrafica articoli','Codice interno'])
F=pd.DataFrame([{'Fornitore (foglio)':k,'Righe':int((R['Fornitore (foglio)']==k).sum()),'Fornitore in anagrafica':v[1],'Id':v[0] or '','Collegamento':v[2]} for k,v in FORN.items()]+[{'Fornitore (foglio)':'(vuoto)','Righe':int((R['Fornitore (foglio)']=='').sum()),'Fornitore in anagrafica':'','Id':'','Collegamento':'manca nel foglio'}])
R=R.drop(columns='_k')
wb=Workbook(); ws=wb.active; ws.title='Leggimi'
H=Font(name='Arial',bold=True,color='FFFFFF'); HF=PatternFill('solid',fgColor='0F4C5C'); B=Font(name='Arial',size=10)
FILL={'certo':'E2F0D9','certo (in parte)':'E2F0D9','proposta':'FFF2CC','da collegare':'FBE5D6'}
L=[('Collegamento dello storico delle barriere agli articoli',True),('',False),
 ('Fonte: «Tracking elementi barriere_RESTORED_20260730_115448 - Copia.xlsx» (1.689 righe) e «CODICI INCIDENTE.xlsx» (foglio ELENCO CODICI), disco X:.',False),
 ('Nessun dato è stato caricato nel programma: questo file serve a decidere i collegamenti prima dell\'import.',False),('',False),
 ('Stato collegamento',True),
 ('certo — descrizione identica (a meno di maiuscole, spazi e virgolette) a un solo codice di CODICI INCIDENTE o a un solo articolo in anagrafica.',False),
 ('proposta — solo nastri: stesse onde, lunghezza, spessore e acciaio di un codice di CODICI INCIDENTE (FE360 letto come S235). Da confermare.',False),
 ('da collegare — nessun collegamento sicuro: scrivi il codice interno nella colonna gialla «Codice interno corretto (da compilare)».',False),('',False),
 ('Fogli',True),('Descrizioni — una riga per descrizione distinta: compilando qui il codice vale per tutte le righe con quella descrizione.',False),
 ('Righe — tutte le righe del tracking con fornitore, codice punzonato e collegamento (per i casi particolari).',False),
 ('Codici interni — i codici di CODICI INCIDENTE e se l\'articolo esiste già in anagrafica (quelli mancanti restano da creare, in attesa).',False),
 ('Fornitori — come sono stati collegati i nomi del foglio all\'anagrafica.',False)]
for i,(t,b) in enumerate(L,1): c=ws.cell(i,1,t); c.font=Font(name='Arial',bold=b,size=12 if i==1 else 10)
ws.column_dimensions['A'].width=130
def foglio(nome,df,larg,stato='Stato collegamento',giallo='Codice interno corretto (da compilare)'):
    s=wb.create_sheet(nome); cols=list(df.columns)
    for j,c in enumerate(cols,1): x=s.cell(1,j,c); x.font=H; x.fill=HF; x.alignment=Alignment(wrap_text=True,vertical='center')
    for i,row in enumerate(df.itertuples(index=False),2):
        for j,v in enumerate(row,1):
            x=s.cell(i,j,v); x.font=B
            if cols[j-1]==giallo: x.fill=PatternFill('solid',fgColor='FFFF00')
            if cols[j-1]==stato and v in FILL: x.fill=PatternFill('solid',fgColor=FILL[v])
            if cols[j-1]=='Data DDT' and v!='': x.number_format='DD/MM/YYYY'
    for j,c in enumerate(cols,1): s.column_dimensions[get_column_letter(j)].width=larg.get(c,14)
    s.freeze_panes='A2'; s.auto_filter.ref=s.dimensions; s.row_dimensions[1].height=32
foglio('Descrizioni',G,{'Particolari':55,'Fornitori':28,'Codice interno':24,'Stato collegamento':16,'Articolo già in anagrafica':22,'Codice interno corretto (da compilare)':24})
foglio('Righe',R,{'Particolari':45,'Fornitore in anagrafica':26,'Collegamento fornitore':24,'Descrizione codice interno':40,'Come':40,'Percorso archivio':60,'Codice interno':22,'Codice punzonato':18,'Codice interno corretto (da compilare)':24,'Articolo già in anagrafica':18})
foglio('Codici interni',C,{'Codice interno':24,'Descrizione':60,'In anagrafica articoli':26},stato='',giallo='')
foglio('Fornitori',F,{'Fornitore (foglio)':30,'Fornitore in anagrafica':30,'Collegamento':50},stato='',giallo='')
wb.save('/mnt/user-data/outputs/Collegamento storico barriere.xlsx')
print('descrizioni',len(G),G['Stato collegamento'].value_counts().to_dict()); print('codici mancanti',(~C['In anagrafica articoli'].str.startswith('sì')).sum())
