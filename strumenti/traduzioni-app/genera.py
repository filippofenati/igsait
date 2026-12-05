import json,re,sys
K=json.load(open('chiavi.json'))
lang=sys.argv[1]; rtl=lang in('ar','ur')
T={}
exec(open(f'./{lang}.py').read())   # defines T: index -> text
miss=[i for i in range(len(K)) if i not in T]
bad=[i for i in T if set(re.findall(r'\{\w+\}',K[i]))!=set(re.findall(r'\{\w+\}',T[i]))]
out={'_lingua':lang,'_rtl':rtl}
for i,k in enumerate(K):
    if i in T and i not in bad: out[k]=T[i]
json.dump(out,open(f'../../app/lingue/{lang}.json','w'),ensure_ascii=False,separators=(',',':'))
print(lang,'mancanti',miss,'segnaposto errati',bad)
