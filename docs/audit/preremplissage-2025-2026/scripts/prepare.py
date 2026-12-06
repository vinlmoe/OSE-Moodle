"""Prépare le dossier de travail du rejeu : liste des agents retenue par R, composition des
instances au format S7, plan de dépôt. Lit OSE_SRC, écrit dans OSE_WORK (hors du dépôt)."""
import json
import os

import pandas as pd

SRC = os.environ['OSE_SRC']
WORK = os.environ['OSE_WORK']
os.makedirs(os.path.join(WORK, 'in'), exist_ok=True)
src = lambda *p: os.path.join(SRC, *p)
work = lambda *p: os.path.join(WORK, *p)

# Agents : la liste finale de R (liste du personnel et ajouts depuis le SLE), avec matricule.
f = pd.read_excel(src('export', 'tableaux_finaux_OSE_25-26.xlsx'), sheet_name=None)
agents, depts = f['liste_enseignants_export'], f['SLE_departements']
agents['Campus'] = agents.Campus.replace({'Véto': 'Veto'})
depts['k'] = depts.nom.str.upper().str.strip() + '|' + depts.prenom.str.strip()
agents['k'] = agents.Nom.str.upper().str.strip() + '|' + agents.Prenom.str.strip()
agents = agents.merge(depts[['k', 'id_personne']], on='k', how='left')
out = agents[['Nom', 'Prenom', 'surnom', 'mail', 'Campus', 'Statut', 'Corps', 'Discipline', 'Departement',
              'id_personne']].rename(columns={'surnom': 'Nom court', 'id_personne': 'Matricule',
                                              'Departement': 'Département'})
out['Matricule'] = out['Matricule'].astype('Int64')
out.to_excel(work('in', 'agents.xlsx'), index=False)

# Composition des instances (S7) : un onglet par instance dans le classeur, une ligne par
# membre dans le gabarit. Assemblées : tous les agents du campus.
sheets = pd.read_excel(src('instance.xlsx'), sheet_name=None)
elu = 'Elu (titulaire ou suppléant)'
rows = []
for _, a in out.iterrows():
    rows.append({'Instance': 'AE Agro' if a.Campus == 'Agro' else 'AE veto', 'Nom': f'{a.Nom} {a.Prenom}',
                 'Statut': 'Enseignant', 'Campus': a.Campus})
for sheet, instance in [('CE', 'CE'), ('CA', 'CA'), ('CEVE', 'CEVE'), ('CSA', 'CSA'), ('FS', 'FS'), ('CS', 'CS'),
                        ('GTRot', 'GT rotation')]:
    for _, m in sheets[sheet].iterrows():
        status = 'Membre du GT' if sheet == 'GTRot' else elu
        campus = str(m.get('Campus', '')) if pd.notna(m.get('Campus', '')) else ''
        rows.append({'Instance': instance, 'Nom': m.Nom, 'Statut': status, 'Campus': campus})
        if sheet == 'CEVE' and campus in ('Veto', 'Agro'):
            rows.append({'Instance': 'CEVE restreint ' + campus, 'Nom': m.Nom, 'Statut': elu, 'Campus': campus})
pd.DataFrame(rows).rename(columns={'Statut': 'Statut en réunion'}).to_excel(work('in', 's7.xlsx'), index=False)

# Plan de dépôt : type de source, fichier, correspondance des colonnes non reconnues.
theses = {'student': 'NOM', 'date': 'Date Soutenance', 'title': 'Titre Thèse', 'director': 'Directeur Thèse',
          'president': 'Président'}
plan = [
    {'type': 'C1', 'title': 'HP', 'file': src('Extraction HP 2025-2026.xlsx')},
    {'type': 'S6', 'title': 'Calendrier des instances', 'file': src('instance.xlsx')},
    {'type': 'S7', 'title': 'Composition des instances', 'file': work('in', 's7.xlsx')},
    {'type': 'S9', 'title': 'Offre de formation', 'file': src('resp.xlsx'),
     'mapping': {'module': 'Libel', 'studenthours': 'TempsEtu', 'year': 'Année', 'semester': 'Semestre'}},
    {'type': 'S10', 'title': 'Lettres de mission', 'file': src('Bilan lettre mission25.xlsx'), 'mapping': {'eqtd': 'OSE'}},
    {'type': 'S4', 'title': 'Thèses 2025', 'file': src('Suivi des Soutenances Thèses 2025.xlsx'), 'mapping': theses},
    {'type': 'S4', 'title': 'Thèses 2026', 'file': src('Suivi des Soutenances Thèses 2026.xlsx'), 'mapping': theses},
]
with open(work('plan.json'), 'w') as fh:
    json.dump(plan, fh, ensure_ascii=False, indent=1)
