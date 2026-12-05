import re,sys,json
PAG=['index.html','carta/index.html','vinos/index.html','local/index.html','contacto/index.html']
ATR=re.compile(r'\b(aria-label|content|alt|title|placeholder)="([^"]*)"')
out=[]
for p in PAG:
    s=open('public/'+p,encoding='utf-8').read()
    s=re.sub(r'<script.*?</script>','',s,flags=re.S); s=re.sub(r'<style.*?</style>','',s,flags=re.S)
    for tok in re.split(r'(<[^>]+>)',s):
        if tok.startswith('<'):
            if tok.startswith('<meta') and not re.search(r'name="description"|property="og:(title|description)"',tok): continue
            for a,v in ATR.findall(tok):
                if v.strip() and re.search('[a-záéíóúñ]',v,re.I) and v not in out: out.append(v)
        else:
            t=tok.strip()
            if t and re.search('[a-záéíóúñ]',t,re.I) and t not in out: out.append(t)
print(json.dumps(out,ensure_ascii=False,indent=0))
