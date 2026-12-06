import os
os.chdir(os.environ['OSE_WORK'])
import pandas as pd, json, re, unicodedata, collections, sys
def norm(s):
    s=unicodedata.normalize('NFKD',str(s)).encode('ascii','ignore').decode().upper()
    s=re.sub(r"[^A-Z ]"," ",s); w=[x for x in s.split() if x not in ('M','MME','MLLE','DR','PR')]
    return ' '.join(sorted(w))
A=pd.read_excel('in/agents.xlsx'); A['key']=(A.Nom+' '+A.Prenom).map(norm)
keys=dict(zip(A.key, A.Nom+' '+A.Prenom))
R=pd.read_excel(os.path.join(os.environ['OSE_SRC'], 'export', 'tableaux_finaux_OSE_25-26.xlsx'),sheet_name='Cours')
R['hp']=R.Heures.astype(str).str.match(r'^\w+\.? à \d{1,2}h\d\d$')
R['Enseignants']=R.Enseignants.astype(str).str.split(r'\s*,\s*'); R=R.explode('Enseignants'); R['agent']=R.Enseignants.map(lambda x: keys.get(norm(x)))
R['date']=pd.to_datetime(R.Date).dt.strftime('%Y-%m-%d')
L=[json.loads(x) for x in open('lines.jsonl')]; L=[l for l in L if l['rubric']=='enseignement']
M=pd.DataFrame([dict(agent=l['lastname']+' '+l['firstname'], rubric=l['rubric'], eqtd=float(l['eqtd'] or 0), **{k:v for k,v in json.loads(l['data']).items() if k!='_info'}, slot=json.loads(l['data']).get('_info',{}).get('slot','')) for l in L])
M=M[M.rubric=='enseignement'].copy()
M['h']=M.heures.astype(float)
RH=R[R.hp]
print('R lignes HP:',len(RH),' dont agent reconnu',RH.agent.notna().sum(),' | R hors HP:',(~R.hp).sum(), ' | module:',len(M))
print('R hors HP par cursus:', R[~R.hp].Cursus.value_counts().to_dict())
# rapprochement ligne à ligne : agent + date + créneau + heures
RH=RH.assign(k=RH.agent+'|'+RH.date+'|'+RH.Heures.astype(str)+'|'+RH.nbHeures.round(2).astype(str))
M=M.assign(k=M.agent+'|'+M.date+'|'+M.slot+'|'+M.h.round(2).astype(str))
rc=collections.Counter(RH.k); mc=collections.Counter(M.k)
both=sum(min(rc[k],mc[k]) for k in rc); print('lignes communes',both,' R seules',sum(rc.values())-both,' module seules',sum(mc.values())-both)
J=RH.drop_duplicates('k').merge(M.drop_duplicates('k'),on='k',how='inner')
print('types (R -> module):'); print(pd.crosstab(J.Type,J.type_heure))
print('eqTD communs : R',round(J.eqTD.sum(),1),' module',round(J.eqtd.sum(),1))
ro=RH[~RH.k.isin(mc)]; mo=M[~M.k.isin(rc)]
print('R seules par type', ro.Type.value_counts().to_dict(), 'eqTD', round(ro.eqTD.sum(),1))
print('module seules par type', mo.type_heure.value_counts().to_dict(), 'eqTD', round(mo.eqtd.sum(),1))
ro.to_csv('r_seules.csv',index=False); mo.to_csv('m_seules.csv',index=False)
# par agent
ga=RH.groupby('agent').eqTD.sum(); gm=M.groupby('agent').eqtd.sum()
d=pd.concat([ga.rename('R'),gm.rename('module')],axis=1).fillna(0); d['ecart']=d.module-d.R
print('agents |écart|<=0.01:',(d.ecart.abs()<=0.01).sum(),'/',len(d)); print(d.sort_values('ecart').head(8)); print(d.sort_values('ecart').tail(8))
X=J[(J.Type=='TD')&(J.type_heure=='CM')]
X[['k','Module','Intitule','Localisation','room' if 'room' in J else 'Localisation']].to_csv('td_cm.csv',index=False)
