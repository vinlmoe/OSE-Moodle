"""Construit la section « referential » du jeu 2025-2026 à partir de Formulaire.xlsx (dépôt OSE2526).

Usage : python3 build_referential.py Formulaire.xlsx mod/ose/db/presets/2025-2026.json
Les phrases sont reprises telles quelles ; les valeurs restent celles du barème (champ « ref »).
"""
import json, re, sys, warnings
warnings.filterwarnings('ignore')
import openpyxl

xlsx, preset = sys.argv[1], sys.argv[2]
wb = openpyxl.load_workbook(xlsx, data_only=True)
L = wb['Listes']
clean = lambda v: re.sub(r'\s+', ' ', str(v).replace('\xa0', ' ')).strip()
cell = lambda c: clean(L[c].value)

d = json.load(open(preset))
items = []
def add(id, label, text='', rubric='', lst='', ref='', unit='', counted=True, description=''):
    items.append({'id': id, 'label': label, 'rubric': rubric, 'list': lst, 'text': text, 'ref': ref,
                  'unit': unit, 'counted': counted, 'description': description})

# Textes de référence (Rapport OSE 2024-2025).
add('textes_reference', 'Textes de référence',
    "Rénovation du référentiel national d'équivalences horaires établi en application du II de l'article 6 "
    "du décret n° 92-171 du 21 février 1992 modifié portant statuts particuliers des corps d'enseignants-chercheurs "
    "des établissements d'enseignement supérieur publics relevant du ministre chargé de l'agriculture, selon "
    "l'arrêté du 27 décembre 2010 (« référentiel OSE »), validé par le conseil d'administration restreint aux "
    "enseignants-chercheurs du 10 mars 2023 ; note de service DGER/SDES/2021-114 pour les heures complémentaires ; "
    "circulaire n° 2012-0009 du 30 avril 2012.", counted=False)

# Statuts : obligation de service et plafond d'heures complémentaires (feuille Listes, colonnes A-B ; feuille Statut).
statuts = {'EC': 'Enseignant-chercheur', 'PRAG': 'PRAG', 'PCEA': 'PCEA', 'AERC': 'AERC'}
for r in range(2, 6):
    s = cell(f'A{r}')
    add('service_' + s.lower(), s, f"Obligation de service : {statuts[s]}", lst='statuts_agent', ref='base_service',
        unit='eqTD par an, à temps plein',
        description="Multipliée par la quotité de temps partiel, et par le coefficient d'entrée au 1er janvier le cas échéant.")
for s in ['EC', 'PRAG', 'PCEA', 'AERC']:
    add('plafond_hc_' + s.lower(), s, f"Heures complémentaires sous plafond : {statuts[s]}", lst='statuts_agent',
        ref='plafonds_hc', unit='eqTD par an, à temps plein',
        description="Multiplié par la quotité de temps partiel, et par le coefficient d'entrée au 1er janvier le cas échéant.")
add('entree_janvier', "Entrée dans l'emploi au 1er janvier", "Entrée dans l'emploi au 1er janvier", ref='coef_janvier',
    unit="coefficient de l'obligation de service et du plafond")
add('tc_ete_coef', 'TC été en heures complémentaires', 'Total TC été en heures complémentaires', ref='coef_tc_ete',
    unit="coefficient des heures de TC été")
add('tc_ete_plafond', 'Plafond du TC été en heures complémentaires', 'Total TC été en heures complémentaires',
    ref='plafond_tc_ete', unit='eqTD')
add('conges_speciaux', 'Congés spéciaux / arrêt maladie', 'Congés spéciaux / arrêt maladie : quotité en eqTD',
    unit='eqTD', description="Fixé par le validateur ; le repère par tranche de 7 jours n'est jamais appliqué d'office.")

# Heures d'enseignement : types d'heure (Listes, colonne D) et contextes de décompte (colonne E).
type_text = {'NP': 'Heure non payée : ligne non décomptée', 'TC été': "TC réalisé pendant la période d'été"}
for r in range(2, 10):
    t = cell(f'D{r}')
    add('type_' + re.sub(r'[^a-z0-9]+', '_', t.lower().replace('é', 'e')).strip('_'), t, type_text.get(t, ''),
        rubric='enseignement', lst='types_heure', ref='coef_type_heure', unit='eqTD par heure',
        counted=t != 'NP')
add('deplacement_cours', 'Heures de déplacement (si délocalisé)', 'Heures de déplacement (si délocalisé)',
    rubric='enseignement', ref='div_deplacement', unit='diviseur des heures de déplacement')
ctx_desc = {
    0: "Total sous plafond de l'établissement (E).",
    3: 'Heures complémentaires dérogatoires.', 4: 'Heures complémentaires dérogatoires.',
    5: 'Heures complémentaires dérogatoires.', 6: 'Heures complémentaires dérogatoires.',
    7: 'Heures complémentaires dérogatoires.'}
for i, r in enumerate(range(2, 10)):
    c = cell(f'E{r}')
    add('contexte_' + 'abcdefgh'[i], c, c, rubric='enseignement', lst='contextes',
        counted='pour informations' not in c, description=ctx_desc.get(i, "Déclaré pour information, hors service."))

# Réunions : statuts en réunion (colonne F) et présence (colonne I).
# La liste du module compte un statut de plus que le formulaire (« Membre du département »).
for i, s in enumerate(d['lists'][[l['id'] for l in d['lists']].index('statuts_reunion')]['values']):
    desc = "Diviseur particulier pour les instances AE Agro et AE Veto (table diviseur_reunion)." if s == 'Enseignant' else ''
    add('reunion_' + str(i + 1), s, f"Réunion, statut « {s} »", rubric='reunions', lst='statuts_reunion',
        ref='diviseur_reunion', unit='diviseur des heures de réunion', description=desc)
add('reunion_deplacement', 'Déplacement sur l\'autre campus', "Heure de déplacement (si délocalisé)", rubric='reunions',
    ref='deplacement_reunion', unit='heures préremplies')
add('reunion_mission', 'Oui, mais inclus dans une mission', 'Oui, mais inclus dans une mission', rubric='reunions',
    lst='presence', counted=False, description='Présence tracée, non décomptée.')

# Encadrement d'étudiants (colonnes G-H) : libellé court de la liste du module en face de la phrase.
short = {
    'Enseignant référent': 'Enseignant référent',
    'Stage en exploitation agricole en A2 et stage en A1 du cursus vétérinaire': 'Stage en exploitation agricole A2 et stage A1 du cursus vétérinaire',
    'Stage en exploitation agricole en A1 du cursus ingénieur': 'Stage en exploitation agricole A1 cursus ingénieur',
    'Stage entreprise agroalimentaire en A2 cursus ingénieur': 'Stage entreprise agroalimentaire A2 cursus ingénieur',
    'Stage pré-optionnel en A2 cursus ingénieur': 'Stage pré-optionnel A2 cursus ingénieur',
    'Stage de fin d’étude en A3 cursus ingénieur': "Stage de fin d'étude A3 cursus ingénieur",
    'Directeur de thèse ou 1er assesseur de thèse d’exercice vétérinaire': "Directeur de thèse ou 1er assesseur de thèse d'exercice vétérinaire",
    'Stage de licences pro, de M1, de M2 d’étudiants extérieurs à VetAgro Sup (par mois, mettre le nombre de mois dans la modulation)': "Stage de licence pro, M1, M2 d'étudiants extérieurs (par mois)",
    'Coordination stages en exploitation agricole': 'Coordination des stages en exploitation agricole',
    'Projet collectif avec grande autonomie des étudiants': 'Projet collectif avec grande autonomie des étudiants',
    'Travaux de synthèse bibliographique': 'Travaux de synthèse bibliographique',
    'VAE : accompagnement individualisé': 'VAE accompagnement individualisé',
    'VAE : accompagnement d’un travail individuel de rattrapage': 'VAE travail individuel de rattrapage',
    'Encadrement individuel d’un résidant ou d’un étudiant en DESV': "Encadrement individuel d'un résident ou d'un étudiant en DESV",
    'Jury thèse, M2, Ing3 (hors encadrant et observateur)': 'Jury thèse, M2, Ing3 (hors encadrant et observateur)',
    'Jury Licence (Préciser les heures réelles dans la modulation)': 'Jury licence',
    'Autres Jurys (mettre le temps réél en modulation)': 'Autres jurys',
    'Participation à des activités d’orientation active et d’orientation professionnelle (mettre le temps réelle en modulation)': "Activités d'orientation active et professionnelle",
    'Tutorat d’apprenant en apprentissage ou contrat de professionnalisation': "Tutorat d'apprenti ou de contrat de professionnalisation",
    'Président thèse, M2, Ing3 (hors encadrant et observateur)': 'Président thèse, M2, Ing3 (hors encadrant et observateur)',
    'Enseignant référent Redoublant': 'Enseignant référent redoublant',
}
table = {r['keys'][0]: r['value'] for t in d['tables'] if t['id'] == 'forfait_encadrement' for r in t['rows']}
gaps = []
for i, r in enumerate(range(2, 23)):
    phrase, forfait = cell(f'G{r}'), L[f'H{r}'].value
    label = short[phrase]
    if forfait is None or float(forfait) != float(table[label]):
        gaps.append((label, forfait, table[label]))
    if 'mois' in phrase:
        unit = 'eqTD par mois de stage'
    elif 'modulation' in phrase:
        unit = 'eqTD par heure réelle'
    else:
        unit = 'eqTD par étudiant ou par encadrement'
    add('encadrement_' + str(i + 1), label, phrase, rubric='encadrement', lst='types_encadrement',
        ref='forfait_encadrement', unit=unit)

# Missions pédagogiques (colonne K) : coordination de module et organisation de visite.
add('coordination_base', "Taux de base", cell('K3'), rubric='coordination', ref='coord_base',
    unit="eqTD par heure étudiante")
add('coordination_enseignants', "Majoration : plus de N enseignants de l'établissement",
    "Majoration quand le module compte plus d'enseignants de l'établissement que le seuil (variable coord_seuil_enseignants)",
    rubric='coordination', ref='coord_majoration', unit="eqTD par heure étudiante")
add('coordination_exterieur', 'Majoration : enseignant extérieur', "Majoration quand au moins un enseignant extérieur intervient",
    rubric='coordination', ref='coord_majoration', unit="eqTD par heure étudiante")
add('coordination_edt', "Majoration : charge d'emploi du temps", "Majoration quand le coordonnateur a la charge de l'emploi du temps",
    rubric='coordination', ref='coord_majoration', unit="eqTD par heure étudiante")
add('visite', 'Organisation de visite', cell('K2'), rubric='visites', ref='visite_demi_journee', unit='eqTD par demi-journée')

# Innovation pédagogique (colonne L).
maquette, ressource = d['lists'][[l['id'] for l in d['lists']].index('types_innovation')]['values']
add('innovation_maquette', maquette, cell('L2'), rubric='innovation', lst='types_innovation', ref='innov_maquette_coef',
    unit="eqTD par heure à l'emploi du temps")
add('innovation_maquette_forfait', 'Maquettes : forfait au-delà du seuil',
    "Forfait d'une maquette au-delà du seuil d'heures à l'emploi du temps (variable innov_maquette_seuil)",
    rubric='innovation', ref='innov_maquette_forfait', unit='eqTD')
add('innovation_maquette_plafond', 'Maquettes : plafond par agent', 'Total des maquettes plafonné par agent',
    rubric='innovation', ref='innov_maquette_plafond', unit='eqTD par an')
add('innovation_ressource', ressource, cell('L3'), rubric='innovation', lst='types_innovation', ref='innov_ressource_coef',
    unit="eqTD par heure à l'emploi du temps")
add('innovation_ressource_plafond', 'Ressources numériques : plafond par agent', 'Total des ressources numériques plafonné par agent',
    rubric='innovation', ref='innov_ressource_plafond', unit='eqTD par an')

# Missions, formations, expertises, publications.
add('mission', 'Mission', 'eqTD fixé par la lettre de mission', rubric='missions', unit='eqTD')
add('formations', 'Formations suivies', "Formations suivies (pédagogie, sécurité) : n'ouvrent pas droit à des OSE",
    rubric='formations', counted=False)
add('expertises', 'Expertises', "Expertises : n'ouvrent pas droit à des OSE", rubric='expertises', counted=False)
add('publications', 'Publications', "Publications : n'ouvrent pas droit à des OSE", rubric='publications', counted=False)

out = {}
for k, v in d.items():
    if k == 'referential':
        continue
    out[k] = v
    if k == 'tables':
        out['referential'] = items
open(preset, 'w').write(json.dumps(out, indent=4, ensure_ascii=False) + '\n')
print(len(items), 'phrases ;', 'écarts forfaits Excel / préréglage :', gaps)
