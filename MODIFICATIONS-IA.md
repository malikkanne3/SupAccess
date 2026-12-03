# Random Forest dans SupAccess

À extraire à la racine du projet (les fichiers existants sont remplacés).

## Fichiers
- `ml/` : `generer_cas.py` (100 cas simulés), `entrainer.py` (entraînement), `service.py` (service HTTP), `commun.py`, `requirements.txt`
- `app/Services/RecommendationService.php` : `analyser()` = règles + avis du Random Forest (`caracteristiques()`, `avisModele()`)
- `config/services.php` (clé `ml.url`), `.env.example` et `phpunit.xml` (service IA désactivé pendant les tests)

## Mise en route
1. `cd ml && pip install -r requirements.txt`
2. `python entrainer.py cas_a_decider.xlsx` (fichier rempli) : crée `ml/modele/random_forest.joblib` et `metriques.json`
3. `uvicorn service:app --port 8001` (depuis `ml/`)
4. Dans `.env` : `ML_SERVICE_URL=http://127.0.0.1:8001`

## Fonctionnement
- Les règles dures (stock insuffisant, seuil de blocage) ne changent pas.
- Le modèle ajoute son avis (décision probable + confiance) au texte de la recommandation.
- Demande acceptable mais refus/alternative prédit avec confiance ≥ 60 % : « Accepter » devient « Vigilance ».
- Service absent, lent (> 2 s) ou modèle non entraîné : retour automatique aux règles seules.
