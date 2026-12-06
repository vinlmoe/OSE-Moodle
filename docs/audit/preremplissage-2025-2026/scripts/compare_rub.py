import os
os.chdir(os.environ['OSE_WORK'])
import pandas as pd, json, re, unicodedata
def norm(s):
    s=unicodedata.normalize('NFKD',str(s)).encode('ascii','ignore').decode().upper()
    s=re.sub(r"[^A-Z ]"," ",s); return ' '.join(sorted(w for w in s.split() if w not in ('M','MME','MLLE','DR','PR')))
A=pd.read_excel('in/agents.xlsx'); A['full']=A.Nom+' '+A.Prenom
keys={norm(f):f for f in A.full}; keys.update({norm(n):f for n,f in zip(A.Nom,A.full) if list(A.Nom).count(n)==1})
keys.update({norm(n):f for n,f in zip(A['Nom court'].astype(str),A.full)})
L=[json.loads(x) for x in open('lines.jsonl')]
M=pd.DataFrame([dict(agent=l['lastname']+' '+l['firstname'], rubric=l['rubric'], eqtd=float(l['eqtd'] or 0), d=json.loads(l['data'])) for l in L])
print(M.groupby('rubric').eqtd.agg(['count','sum']).round(1))
F=pd.read_excel(os.path.join(os.environ['OSE_SRC'], 'export', 'tableaux_finaux_OSE_25-26.xlsx'),sheet_name=None)
for sheet,rub,col in [('Réunion','reunions','nom'),('Encadrement','encadrement','nom'),('module','coordination','nom'),('missions','missions','Nom'),('organisation_visites','visites','nom')]:
    r=F[sheet].copy(); r['agent']=r[col].map(lambda x: keys.get(norm(x)))
    m=M[M.rubric==rub]
    print(f'\n## {sheet}: R {len(r)} lignes / {r.eqTD.sum():.1f} eqTD (non rattachées {r.agent.isna().sum()}) | module {len(m)} lignes / {m.eqtd.sum():.1f}')
    d=pd.concat([r.groupby('agent').eqTD.sum().rename('R'), m.groupby('agent').eqtd.sum().rename('mod'), r.groupby('agent').size().rename('nR'), m.groupby('agent').size().rename('nM')],axis=1).fillna(0)
    d['ec']=d['mod']-d.R; print('  agents identiques (±0,01):',(d.ec.abs()<=0.01).sum(),'/',len(d))
    print(d[d.ec.abs()>0.01].sort_values('ec').round(2).head(6).to_string()); print(d[d.ec.abs()>0.01].sort_values('ec').round(2).tail(4).to_string())
