"""Entraîne le modèle de suggestion de prix (Random Forest).

Utilisation (depuis la racine du projet) :

    python ml/train.py

Étapes :
  1. fabriquer le jeu d'amorçage simulé (voir generate_data.py) ;
  2. mettre de côté 20 % de ce jeu pour mesurer honnêtement le modèle ;
  3. choisir quelques réglages du Random Forest par validation croisée ;
  4. comparer le modèle au repère « sans IA » (0,33 MAD/km) ;
  5. vérifier sur les tronçons de la base (jamais vus à l'entraînement de l'étape 3) ;
  6. réentraîner sur tout (simulé + base, la base pesant plus) et sauvegarder.
"""

from __future__ import annotations

import argparse
import json
import os
from datetime import datetime, timezone
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
from sklearn.model_selection import GridSearchCV, train_test_split

from features import BASELINE_MAD_PER_KM, FEATURES, ROAD_FACTOR, baseline_price, build_features, load_real_segments
from generate_data import generate_synthetic, load_cities

ROOT = Path(__file__).resolve().parent
MODEL_VERSION = "1.0"
# Les prix sont arrondis à 5 MAD : des feuilles trop petites apprendraient du bruit
# (et alourdiraient le fichier du modèle), d'où des feuilles d'au moins 5 tronçons.
PARAM_GRID = {"min_samples_leaf": [5, 10, 20], "max_features": [0.5, 1.0]}


def scores(truth, predicted) -> dict:
    return {
        "mae": round(float(mean_absolute_error(truth, predicted)), 2),
        "rmse": round(float(np.sqrt(mean_squared_error(truth, predicted))), 2),
        "r2": round(float(r2_score(truth, predicted)), 4),
    }


def confined(value: str, label: str) -> Path:
    """Résout un chemin passé en ligne de commande et refuse tout ce qui sort du dossier ml/."""
    root = os.path.realpath(ROOT)
    resolved = os.path.realpath(os.path.join(root, value))
    if os.path.commonpath([root, resolved]) != root:
        raise SystemExit(f"{label} doit rester dans {root} (reçu : {value})")
    return Path(resolved)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--n-synthetic", type=int, default=8000, help="taille du jeu simulé")
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--real-weight", type=float, default=3.0, help="poids d'un tronçon réel face à un simulé")
    parser.add_argument("--cities", default=str(ROOT / "data" / "cities.csv"))
    parser.add_argument("--real", default=str(ROOT / "data" / "real_segments.csv"))
    parser.add_argument("--out", default=str(ROOT / "models"))
    args = parser.parse_args()

    out = confined(args.out, "--out")
    cities_path = confined(args.cities, "--cities")
    real_path = confined(args.real, "--real")
    out.mkdir(parents=True, exist_ok=True)

    # 1. Données --------------------------------------------------------------
    cities = load_cities(cities_path)
    synthetic = generate_synthetic(cities, args.n_synthetic, args.seed)
    real = load_real_segments(real_path)
    print(f"Jeu simulé : {len(synthetic)} tronçons | tronçons de la base : {len(real)}")

    x_all = build_features(synthetic)
    y_all = synthetic["price_mad"]
    x_train, x_test, y_train, y_test, _, rule_test = train_test_split(
        x_all, y_all, synthetic["price_rule"], test_size=0.2, random_state=args.seed
    )

    # 2-3. Réglages par validation croisée ------------------------------------
    search = GridSearchCV(
        RandomForestRegressor(n_estimators=120, random_state=args.seed, n_jobs=-1),
        PARAM_GRID,
        cv=3,
        scoring="neg_mean_absolute_error",
    )
    search.fit(x_train, y_train)
    best_params = search.best_params_
    model = search.best_estimator_
    print(f"Meilleurs réglages : {best_params}")

    # 4. Mesures sur le jeu mis de côté ----------------------------------------
    predicted = model.predict(x_test)
    baseline = baseline_price(x_test["distance_km"])
    holdout = {
        "n": int(len(x_test)),
        "random_forest": scores(y_test, predicted),
        "baseline_km": scores(y_test, baseline),
        # Même un modèle parfait ne peut pas descendre sous cette erreur : le prix
        # simulé contient du bruit (écarts entre conducteurs) et un arrondi à 5 MAD.
        "noise_floor_mae": round(float(mean_absolute_error(y_test, rule_test)), 2),
    }

    # Marge d'erreur relative observée sur le jeu mis de côté (sert à la fourchette affichée).
    relative = (y_test.to_numpy() - predicted) / np.maximum(predicted, 1.0)
    residual_quantiles = {
        "low": round(float(np.quantile(relative, 0.10)), 4),
        "high": round(float(np.quantile(relative, 0.90)), 4),
    }

    # 5. Contrôle sur les tronçons de la base ------------------------------------
    external = None
    if len(real) > 0:
        real_pred = model.predict(build_features(real))
        real_base = baseline_price(build_features(real)["distance_km"])
        external = {
            "n": int(len(real)),
            "random_forest": scores(real["price_mad"], real_pred),
            "baseline_km": scores(real["price_mad"], real_base),
        }

    # 6. Entraînement final : simulé + base (la base compte davantage) --------------
    final_x = build_features(synthetic)
    final_y = synthetic["price_mad"].to_numpy(dtype=float)
    weights = np.ones(len(synthetic))
    if len(real) > 0:
        final_x = pd.concat([final_x, build_features(real)], ignore_index=True)
        final_y = np.concatenate([final_y, real["price_mad"].to_numpy(dtype=float)])
        weights = np.concatenate([weights, np.full(len(real), args.real_weight)])

    final = RandomForestRegressor(n_estimators=150, random_state=args.seed, n_jobs=-1, **best_params)
    final.fit(final_x, final_y, sample_weight=weights)

    metrics = {
        "model_version": MODEL_VERSION,
        "trained_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "data": {
            "synthetic_rows": int(len(synthetic)),
            "database_rows": int(len(real)),
            "database_weight": args.real_weight,
            "note": "Jeu d'amorçage simulé à partir d'hypothèses documentées (generate_data.py) : "
            "les chiffres ci-dessous mesurent la cohérence avec ces hypothèses, pas la réalité du marché.",
        },
        "assumptions": {"road_factor": ROAD_FACTOR, "baseline_mad_per_km": BASELINE_MAD_PER_KM},
        "best_params": best_params,
        "holdout_synthetic": holdout,
        "database_check": external,
        "residual_quantiles": residual_quantiles,
        "feature_importances": {
            name: round(float(value), 4) for name, value in sorted(zip(FEATURES, final.feature_importances_), key=lambda p: -p[1])
        },
    }

    joblib.dump(
        {
            "model": final,
            "features": FEATURES,
            "version": MODEL_VERSION,
            "trained_at": metrics["trained_at"],
            "residual_quantiles": residual_quantiles,
        },
        out / "price_model.joblib",
        compress=3,
    )
    (out / "metrics.json").write_text(json.dumps(metrics, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    report(metrics)
    print(f"\nModèle enregistré dans {out / 'price_model.joblib'}")


def report(metrics: dict) -> None:
    holdout = metrics["holdout_synthetic"]
    print("\n--- Jeu simulé mis de côté (%d tronçons) ---" % holdout["n"])
    print("                 MAE (MAD)   RMSE    R²")
    for label, key in (("Random Forest", "random_forest"), ("Repère km    ", "baseline_km")):
        row = holdout[key]
        print(f"{label}     {row['mae']:>6}     {row['rmse']:>6}  {row['r2']:>6}")
    print(f"Plancher d'erreur (bruit + arrondi) : MAE {holdout['noise_floor_mae']}")

    external = metrics["database_check"]
    if external:
        print("\n--- Tronçons de la base (%d, jamais vus au réglage) ---" % external["n"])
        for label, key in (("Random Forest", "random_forest"), ("Repère km    ", "baseline_km")):
            row = external[key]
            print(f"{label}     MAE {row['mae']:>6}  RMSE {row['rmse']:>6}")

    print("\nImportance des variables :")
    for name, value in metrics["feature_importances"].items():
        print(f"  {name:<16} {value:.3f}")
    print(f"\nFourchette affichée : {metrics['residual_quantiles']['low']:+.1%} à {metrics['residual_quantiles']['high']:+.1%}")


if __name__ == "__main__":
    main()
