import sys,os,subprocess,hashlib,json,base64,re
src=sys.argv[1]; out=sys.argv[2]
def unp7m(data):
    for fmt in ('DER','PEM'):
        for d in (data, None):
            pass
    tmp='/tmp/_p.p7m'; 
    cur=data
    for _ in range(4):
        if cur[:4]==b'%PDF' or cur[:2]==b'PK': return cur
        if not cur.lstrip().startswith(b'0') and re.match(rb'^[A-Za-z0-9+/=\s-]+$',cur[:200] or b'x'):
            try: cur=base64.b64decode(re.sub(rb'-----[^-]+-----|\s',b'',cur)); continue
            except Exception: pass
        open(tmp,'wb').write(cur)
        r=subprocess.run(['openssl','cms','-verify','-noverify','-inform','DER','-in',tmp,'-out','/tmp/_o'],capture_output=True)
        if r.returncode!=0:
            r=subprocess.run(['openssl','smime','-verify','-noverify','-inform','DER','-in',tmp,'-out','/tmp/_o'],capture_output=True)
        if not os.path.exists('/tmp/_o') or os.path.getsize('/tmp/_o')==0: 
            i=cur.find(b'%PDF'); j=cur.rfind(b'%%EOF')
            return cur[i:j+5] if i>=0 else None
        cur=open('/tmp/_o','rb').read(); os.remove('/tmp/_o')
    return cur
res={}
for root,_,fs in os.walk(src):
    for f in fs:
        p=os.path.join(root,f); rel=os.path.relpath(p,src)
        h=hashlib.md5(rel.encode()).hexdigest()
        o=os.path.join(out,h+'.txt')
        if os.path.exists(o): res[rel]=h; continue
        data=open(p,'rb').read()
        if data[:4]!=b'%PDF' and data[:2]!=b'PK': data=unp7m(data)
        if not data: res[rel]=None; continue
        if data[:4]==b'%PDF':
            open('/tmp/_x.pdf','wb').write(data)
            subprocess.run(['pdftotext','-layout','/tmp/_x.pdf',o],capture_output=True)
        elif data[:2]==b'PK':
            open('/tmp/_x.xlsx','wb').write(data)
            try:
                import openpyxl
                wb=openpyxl.load_workbook('/tmp/_x.xlsx',read_only=True,data_only=True)
                with open(o,'w') as fo:
                    for ws in wb.worksheets:
                        for row in ws.iter_rows(values_only=True):
                            fo.write('\t'.join('' if c is None else str(c) for c in row)+'\n')
            except Exception as e: res[rel]=None; continue
        else: res[rel]=None; continue
        res[rel]=h if os.path.exists(o) else None
json.dump(res,open(os.path.join(out,'_map_%d.json'%os.getpid()),'w'))
print(len(res), sum(1 for v in res.values() if v))
