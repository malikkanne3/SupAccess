"""Petit service HTTP appelé par Laravel. Lancer (depuis le dossier ml/) :  uvicorn service:app --port 8001"""
from pathlib import Path
import joblib, pandas as pd
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
from commun import BASE, vecteur

CHEMIN = Path(__file__).parent / "modele" / "random_forest.joblib"
app = FastAPI(title="SupAccess – service IA (Random Forest)")
_cache = {}


def _charger():
    if "m" not in _cache:
        if not CHEMIN.exists():
            raise HTTPException(503, "Modèle non entraîné : lancer entrainer.py")
        _cache["m"] = joblib.load(CHEMIN)
    return _cache["m"]


class Demande(BaseModel):
    quantite: float
    duree_jours: float
    delai_jours: float
    stock_total: float
    stock_dispo: float
    retards_90j: float
    retards_total: float
    nb_reservations_passees: float
    alternative_dispo: float


@app.get("/sante")
def sante():
    return {"ok": True, "modele_present": CHEMIN.exists()}


@app.post("/predire")
def predire(d: Demande):
    m = _charger()
    X = vecteur(pd.DataFrame([d.model_dump()])[BASE])
    proba = m["modele"].predict_proba(X[m["features"]])[0]
    probabilites = {c: round(float(p), 3) for c, p in zip(m["classes"], proba)}
    decision = max(probabilites, key=probabilites.get)
    return {"decision": decision, "confiance": probabilites[decision], "probabilites": probabilites}
