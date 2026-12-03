"""Définitions partagées : variables du modèle, classes, noms de colonnes du fichier Excel."""
import pandas as pd

# Variables (dans cet ordre) calculées côté Laravel (RecommendationService::caracteristiques) + « marge » calculée ici.
BASE = ["quantite", "duree_jours", "delai_jours", "stock_total", "stock_dispo",
        "retards_90j", "retards_total", "nb_reservations_passees", "alternative_dispo"]
FEATURES = BASE + ["marge"]

# Décisions possibles du gestionnaire (mêmes valeurs que recommandations_ia.decision_gestionnaire).
CLASSES = ["ACCEPTEE", "REFUSEE", "ALTERNATIVE"]

# En-têtes du fichier Excel -> noms de variables.
COLONNES = {
    "Quantité demandée": "quantite",
    "Durée (jours)": "duree_jours",
    "Demande faite combien de jours avant le début": "delai_jours",
    "Stock total": "stock_total",
    "Stock disponible sur la période": "stock_dispo",
    "Retards (90 derniers jours)": "retards_90j",
    "Retards (total)": "retards_total",
    "Réservations passées": "nb_reservations_passees",
    "Alternative libre (Oui/Non)": "alternative_dispo",
    "Recommandation des règles": "reco_type",
    "Ta décision": "decision",
}

# Ce que « dit » une recommandation à règles, en termes de décision (pour comparer règles et gestionnaire).
RECO_VERS_DECISION = {"ACCEPTER": "ACCEPTEE", "ATTENTION": "ACCEPTEE", "REFUSER": "REFUSEE", "ALTERNATIVE": "ALTERNATIVE"}


def vecteur(df: pd.DataFrame) -> pd.DataFrame:
    d = df.copy()
    d["marge"] = d["stock_dispo"] - d["quantite"]
    return d[FEATURES].astype(float)
