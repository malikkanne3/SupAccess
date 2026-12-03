"""Entraîne le Random Forest sur les décisions du gestionnaire.
Usage : python entrainer.py cas_a_decider.xlsx   (ou un .csv avec les mêmes colonnes)
Sortie : modele/random_forest.joblib + modele/metriques.json"""
import json, sys
from pathlib import Path
import joblib, numpy as np, pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import accuracy_score, confusion_matrix, f1_score
from sklearn.model_selection import StratifiedKFold, cross_val_predict
from commun import CLASSES, COLONNES, FEATURES, RECO_VERS_DECISION, vecteur


def charger(chemin):
    df = pd.read_csv(chemin) if str(chemin).lower().endswith(".csv") else pd.read_excel(chemin, sheet_name="Cas")
    df = df.rename(columns=COLONNES)
    df["decision"] = df["decision"].astype(str).str.strip().str.upper().replace({"NAN": np.nan})
    df["alternative_dispo"] = df["alternative_dispo"].astype(str).str.strip().str.lower().map(
        {"oui": 1, "non": 0, "1": 1, "0": 0, "1.0": 1, "0.0": 0})
    df = df.dropna(subset=["decision"])
    inconnues = set(df["decision"]) - set(CLASSES)
    if inconnues:
        sys.exit(f"Décisions non reconnues : {inconnues}. Valeurs attendues : {CLASSES}")
    return df.reset_index(drop=True)


def main(chemin):
    df = charger(chemin)
    if len(df) < 30:
        sys.exit(f"Seulement {len(df)} décisions : trop peu pour entraîner (30 minimum, 100 conseillé).")
    X, y = vecteur(df), df["decision"]
    repartition = y.value_counts().to_dict()
    print(f"{len(df)} décisions utilisées : {repartition}")

    modele = RandomForestClassifier(n_estimators=300, min_samples_leaf=2, class_weight="balanced", random_state=42)

    # Validation croisée stratifiée (le nombre de plis s'adapte à la plus petite classe).
    plis = min(5, int(y.value_counts().min()))
    metriques = {"n_decisions": len(df), "repartition": repartition}
    if plis >= 2:
        pred = cross_val_predict(modele, X, y, cv=StratifiedKFold(plis, shuffle=True, random_state=42))
        metriques.update(
            plis=plis,
            exactitude_cv=round(accuracy_score(y, pred), 3),
            f1_macro_cv=round(f1_score(y, pred, average="macro"), 3),
            matrice_confusion={"classes": sorted(y.unique()), "valeurs": confusion_matrix(y, pred, labels=sorted(y.unique())).tolist()},
        )
        print(f"Random Forest (validation croisée {plis} plis) : exactitude {metriques['exactitude_cv']:.1%}, F1 macro {metriques['f1_macro_cv']:.2f}")
    else:
        print("Une classe a moins de 2 exemples : validation croisée impossible.")

    # Référence : les règles actuelles, comparées aux décisions du gestionnaire.
    if "reco_type" in df:
        regles = df["reco_type"].map(RECO_VERS_DECISION)
        metriques["exactitude_regles"] = round(accuracy_score(y, regles), 3)
        print(f"Règles actuelles (accord avec le gestionnaire) : {metriques['exactitude_regles']:.1%}")

    modele.fit(X, y)
    metriques["importances"] = {f: round(float(i), 3) for f, i in sorted(zip(FEATURES, modele.feature_importances_), key=lambda t: -t[1])}
    print("Importance des variables :", metriques["importances"])

    sortie = Path(__file__).parent / "modele"
    sortie.mkdir(exist_ok=True)
    joblib.dump({"modele": modele, "features": FEATURES, "classes": list(modele.classes_)}, sortie / "random_forest.joblib")
    (sortie / "metriques.json").write_text(json.dumps(metriques, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"Modèle enregistré dans {sortie / 'random_forest.joblib'}")


if __name__ == "__main__":
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    main(sys.argv[1])
