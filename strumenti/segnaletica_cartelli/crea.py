import json, base64, sys, urllib.request
NOMI={'lavori':'Segnale temporaneo «Lavori» (fig. II 383 art. 31 Reg.)','limite_110':'Limite massimo di velocità 110 km/h','limite_90':'Limite massimo di velocità 90 km/h','limite_80':'Limite massimo di velocità 80 km/h','limite_60':'Limite massimo di velocità 60 km/h','limite_40':'Limite massimo di velocità 40 km/h',
'divieto_sorpasso':'Divieto di sorpasso','divieto_sorpasso_autocarri':'Divieto di sorpasso per autocarri','preavviso_2c_chiusa_destra':'Preavviso 2 corsie, chiusa la corsia di destra','preavviso_2c_chiusa_sinistra':'Preavviso 2 corsie, chiusa la corsia di sinistra',
'preavviso_deviazione_a':'Preavviso di deviazione (schema F.4, primo pannello)','preavviso_deviazione_b':'Preavviso di deviazione (schema F.4, secondo pannello)','preavviso_3c_chiusa_destra':'Preavviso 3 corsie, chiusa la corsia di destra','preavviso_3c_chiusa_sinistra':'Preavviso 3 corsie, chiusa la corsia di sinistra',
'preavviso_4c_chiusa_destra':'Preavviso 4 corsie, chiusa la corsia di destra','integrativa_presegnalazione':'Segnaletica integrativa di presegnalazione','preavviso_uscita_obbligatoria':'Preavviso di uscita obbligatoria con località','barriera_lampada':'Barriera (cavalletto) con lampada rossa',
'fine_prescrizioni':'Fine delle prescrizioni','passaggio_obbligatorio':'Passaggio obbligatorio (frecce della testata)','delineatore_flessibile':'Delineatore flessibile',
'lampeggiante_giallo':'Lampeggiante giallo per segnali di cantiere','lampada_rossa':'Lampada rossa per segnali di cantiere','targa_100m':'Pannello integrativo di distanza «100 m»','targa_350m':'Pannello integrativo di distanza «350 m»'}
A=[{'chiave':k,'descrizione':v,'um':'n','note':'Figura dalle tavole del Disciplinare ASPI rev. 03/2025 (schemi di segnalamento standard).','png':base64.b64encode(open(f'art/{k}.png','rb').read()).decode()} for k,v in NOMI.items()]
A.append({'chiave':'cono','codice':'10.32.00030'})
def m(e,v,art,q=1,sc=''): return {'elemento':e,'valore':v,'schema':sc,'articolo':art,'quantita':q}
AB=[m('lavori','','lavori'),m('lavori','','lampada_rossa'),m('limite','','lampeggiante_giallo')]
for v in ('110','90','80','60','40'): AB+= [m('limite',v,f'limite_{v}'),m('sorpasso',v,f'limite_{v}')] if v in ('90','80','60') else [m('limite',v,f'limite_{v}')]
AB+=[m('sorpasso','','divieto_sorpasso'),m('sorpasso','','lampeggiante_giallo',2),m('preavviso','','lampeggiante_giallo'),m('preavviso','100 m','targa_100m'),m('preavviso','350 m','targa_350m')]
for sc,art in [('F.2','preavviso_2c_chiusa_destra'),('F.3','preavviso_2c_chiusa_sinistra'),('F.12','preavviso_2c_chiusa_sinistra'),('F.14','preavviso_3c_chiusa_destra'),('F.15','preavviso_3c_chiusa_destra'),('F.16','preavviso_3c_chiusa_destra'),('F.18','preavviso_3c_chiusa_sinistra'),('F.36','preavviso_4c_chiusa_destra')]:
    AB.append(m('preavviso','',art,1,sc))
AB+=[m('integrativa','','integrativa_presegnalazione'),m('uscita','','preavviso_uscita_obbligatoria'),m('freccia','','passaggio_obbligatorio',3),m('freccia','','lampeggiante_giallo',3),
     m('testata','','passaggio_obbligatorio'),m('testata','','lampeggiante_giallo'),m('cavalletto','','barriera_lampada'),m('fine','','fine_prescrizioni')]
d={'azione':'segn_articoli_crea','azienda':1,'chi':'filippo.fenati','riferimento':'10.32.00030','articoli':A,'abbinamenti':AB}
url=sys.argv[1]; K=open('/home/claude/deploy/.chiave').read().strip()
r=urllib.request.Request(url,data=json.dumps(d).encode(),headers={'X-Chiave':K,'Content-Type':'application/json'})
try: print(json.dumps(json.load(urllib.request.urlopen(r,timeout=300)),ensure_ascii=False,indent=1)[:4000])
except urllib.error.HTTPError as e: print(e.code, e.read()[:2000])
