#!/usr/bin/env python3
"""Importa nel programma l'elenco cantieri del gestionale (Excel) e/o un listino (JSON) tramite aggiorna.php.
Uso: importa_strade.py cantieri <file.xlsx> <azienda_id> | listino <file.json> <azienda_id> | personale <file.json> <azienda_id> (da prepara_personale.py)"""
import sys, json, os, time, urllib.request, openpyxl
URL = os.environ.get('IGSA_URL', 'https://igsait.com/aggiorna.php')
K = os.environ.get('IGSA_CHIAVE') or open('/home/claude/deploy/.chiave').read().strip()
def post(d):
    r = urllib.request.Request(URL, data=json.dumps(d).encode(), headers={'X-Chiave': K, 'Content-Type': 'application/json'})
    try: return json.load(urllib.request.urlopen(r, timeout=300))
    except urllib.error.HTTPError as e: return {'http': e.code, 'body': e.read()[:500].decode('utf8', 'replace')}
cosa, f, az = sys.argv[1], sys.argv[2], int(sys.argv[3])
if cosa == 'cantieri':
    ws = openpyxl.load_workbook(f, read_only=True).worksheets[0]
    R = [['' if v is None else str(v) for v in r] for r in list(ws.iter_rows(values_only=True))[1:] if r and r[0]]
    tot = {}
    for i in range(0, len(R), 2500):
        t = time.time(); x = post({'azione': 'importa_strade', 'azienda_id': az, 'righe': R[i:i+2500]})
        if not x.get('ok'): print('ERRORE', x); sys.exit(1)
        for k, v in x['risultato'].items(): tot[k] = tot.get(k, 0) + v
        print(f'{min(i+2500, len(R))}/{len(R)} in {time.time()-t:.1f}s', flush=True)
    print(json.dumps(tot))
elif cosa == 'personale':
    print(json.dumps(post({'azione': 'importa_strade', 'azienda_id': az, 'personale': json.load(open(f))})))
else:
    print(json.dumps(post({'azione': 'importa_strade', 'azienda_id': az, 'listino': json.load(open(f))})))
