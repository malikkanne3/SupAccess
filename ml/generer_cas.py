"""Génère 100 demandes simulées + la recommandation des règles actuelles -> cas_a_decider.xlsx (à remplir par le gestionnaire).
Usage : python generer_cas.py [nombre] [graine]"""
import random, sys
from openpyxl import Workbook
from openpyxl.styles import Alignment, Font, PatternFill
from openpyxl.worksheet.datavalidation import DataValidation
from commun import COLONNES, CLASSES

SEUIL_BLOCAGE = 3  # identique au paramètre « seuil de blocage » de l'application
# (nom, stock total, a une alternative dans la même catégorie) — équipements du seeder.
EQUIPEMENTS = [
    ("Vidéoprojecteur Epson EB-X49", 3, True), ("Micro-cravate Rode Wireless GO", 4, True),
    ("PC portable HP ProBook 450", 10, True), ("PC portable Dell Latitude 5420", 5, True),
    ("Switch Cisco Catalyst 2960", 4, False), ("Salle de réunion A", 1, True),
    ("Salle de réunion B", 1, True), ("Caméra Canon EOS 250D", 2, False),
]
POIDS_EQ = [3, 2, 4, 2, 2, 2, 2, 2]


def recommander(c):
    """Même logique que RecommendationService::analyserParRegles (hors modèle)."""
    if c["retards_90j"] >= SEUIL_BLOCAGE:
        return "REFUSER", f"Seuil de blocage atteint : {c['retards_90j']} retard(s) sur 90 jours. Refus recommandé."
    if c["stock_dispo"] < c["quantite"]:
        if c["alternative_dispo"]:
            return "ALTERNATIVE", (f"Stock insuffisant ({c['stock_dispo']} dispo pour {c['quantite']} demandé(s)). "
                                   "Une alternative libre existe dans la même catégorie.")
        return "REFUSER", f"Stock insuffisant ({c['stock_dispo']} dispo pour {c['quantite']} demandé(s)), aucune alternative libre."
    if c["retards_total"] >= 1:
        return "ATTENTION", f"Disponible, mais {c['retards_total']} retour(s) tardif(s) au total. Accepter avec vigilance."
    return "ACCEPTER", "Équipement disponible, aucun retard enregistré pour ce demandeur."


def generer(n, graine):
    rnd = random.Random(graine)
    cas = []
    for _ in range(n):
        nom, total, sibling = rnd.choices(EQUIPEMENTS, POIDS_EQ)[0]
        q = 1 if total == 1 else rnd.choice([1, 1, 1, 2, 2, 3, 4, 5])
        q = min(q, total)
        dispo = rnd.randint(q, total) if rnd.random() < 0.65 else rnd.randint(0, q - 1)
        rt = rnd.choices([0, 1, 2, 3, 4], [55, 20, 12, 8, 5])[0]
        c = {
            "equipement": nom, "quantite": q,
            "duree_jours": rnd.choices([0.25, 0.5, 1, 2, 3, 5, 7], [10, 10, 25, 20, 15, 12, 8])[0],
            "delai_jours": rnd.choice([0, 1, 1, 2, 3, 5, 7, 10, 14]),
            "stock_total": total, "stock_dispo": dispo,
            "retards_total": rt, "retards_90j": rnd.randint(0, rt) if rnd.random() < 0.6 else min(rt, 1) if rt else 0,
            "nb_reservations_passees": rt + rnd.randint(0, 8),
            "alternative_dispo": int(sibling and rnd.random() < 0.6),
        }
        c["reco_type"], c["detail"] = recommander(c)
        cas.append(c)
    return cas


def ecrire(cas, chemin):
    wb = Workbook()
    ws = wb.active
    ws.title = "Cas"
    police = Font(name="Arial", size=10)
    entetes = ["N°", "Équipement"] + list(COLONNES.keys())[:-2] + ["Recommandation des règles", "Détail de la recommandation", "Ta décision"]
    ws.append(entetes)
    for i, c in enumerate(cas, 1):
        ws.append([i, c["equipement"], c["quantite"], c["duree_jours"], c["delai_jours"], c["stock_total"], c["stock_dispo"],
                   c["retards_90j"], c["retards_total"], c["nb_reservations_passees"], "Oui" if c["alternative_dispo"] else "Non",
                   c["reco_type"], c["detail"], None])
    derniere = len(cas) + 1
    for row in ws.iter_rows(min_row=1, max_row=derniere):
        for cell in row:
            cell.font = police
            cell.alignment = Alignment(vertical="center", wrap_text=True)
    for cell in ws[1]:
        cell.font = Font(name="Arial", size=10, bold=True, color="FFFFFF")
        cell.fill = PatternFill("solid", fgColor="1F3864")
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
    ws.row_dimensions[1].height = 48
    for r in range(2, derniere + 1):
        ws.cell(r, 14).fill = PatternFill("solid", fgColor="FFFF00")  # cellule à remplir
    for col, w in zip("ABCDEFGHIJKLMN", [5, 30, 10, 9, 14, 9, 13, 12, 9, 11, 12, 16, 60, 16]):
        ws.column_dimensions[col].width = w
    ws.freeze_panes = "C2"
    dv = DataValidation(type="list", formula1='"' + ",".join(CLASSES) + '"', allow_blank=True)
    dv.error, dv.errorTitle = "Choisis ACCEPTEE, REFUSEE ou ALTERNATIVE.", "Valeur non valide"
    ws.add_data_validation(dv)
    dv.add(f"N2:N{derniere}")

    # Mode d'emploi + un exemple de ligne remplie
    aide = wb.create_sheet("Mode d'emploi")
    lignes = [
        "Tu joues le rôle du gestionnaire : pour chaque ligne de l'onglet « Cas », remplis la colonne jaune « Ta décision ».",
        "Choix possibles (liste déroulante) : ACCEPTEE, REFUSEE, ALTERNATIVE (proposer un autre équipement, seulement si « Alternative libre » = Oui).",
        "Décide comme tu le ferais pour de vrai, sans chercher à suivre la recommandation : le modèle apprend TON comportement.",
        "Les données sont simulées (graine fixe) ; les colonnes grises/blanches ne se modifient pas.",
        "Quand les 100 lignes sont remplies, enregistre le fichier et renvoie-le dans la conversation.",
        "",
        "Exemple de ligne remplie :",
        "N° 0 | PC portable HP ProBook 450 | quantité 2 | durée 3 j | demandé 2 j avant | stock total 10 | dispo 6 | retards 90 j : 0 | total : 0 | passées : 4 | alternative : Oui | règles : ACCEPTER | Ta décision : ACCEPTEE",
    ]
    for i, t in enumerate(lignes, 1):
        aide.cell(i, 1, t).font = Font(name="Arial", size=10, bold=(i == 7))
    aide.column_dimensions["A"].width = 150
    wb.save(chemin)


if __name__ == "__main__":
    n = int(sys.argv[1]) if len(sys.argv) > 1 else 100
    graine = int(sys.argv[2]) if len(sys.argv) > 2 else 2026
    cas = generer(n, graine)
    ecrire(cas, "cas_a_decider.xlsx")
    from collections import Counter
    print(f"{n} cas écrits dans cas_a_decider.xlsx ; recommandations des règles :", dict(Counter(c['reco_type'] for c in cas)))
