"""Jeu d'amorçage SIMULÉ pour entraîner le modèle de prix.

Pourquoi simuler ? La plateforme vient d'être créée : elle n'a pas encore
d'historique de trajets. Plutôt que de copier des annonces d'un autre site
(interdit et peu fiable), on fabrique un jeu d'amorçage à partir d'hypothèses
explicites, calibrées sur les ordres de grandeur du covoiturage marocain
(environ 0,30 à 0,34 MAD/km, soit Casablanca-Rabat ~35 MAD, Casablanca-Marrakech
~90 MAD, Agadir-Marrakech ~85 MAD). Ces hypothèses sont écrites noir sur blanc
dans `reference_price` ci-dessous : rien n'est caché.

Ce jeu n'est PAS une preuve que le modèle est juste dans le monde réel.
Il lui donne un point de départ raisonnable, que les vrais tronçons exportés
depuis la base (`real_segments.csv`) viennent corriger au fil du temps.
"""

from __future__ import annotations

import numpy as np
import pandas as pd

from features import MAJOR_CITIES, road_distance_km

PEAK_HOURS = set(range(6, 10)) | set(range(16, 20))
WEEKEND_DAYS = {4, 6}  # vendredi et dimanche : retours et départs de week-end


def reference_price(distance_km, hour, weekday, seats, major_origin, major_dest):
    """Prix « théorique » par place, avant bruit et arrondi (hypothèses de simulation)."""
    price = 3.0 + 0.31 * distance_km  # part fixe + partage des frais (carburant, péage)
    price = price * np.where(np.isin(hour, list(PEAK_HOURS)), 1.10, 1.0)  # heures de pointe
    price = price * np.where(np.isin(weekday, list(WEEKEND_DAYS)), 1.07, 1.0)  # week-end
    price = price * np.where((major_origin == 1) & (major_dest == 1), 1.04, 1.0)  # grands axes
    price = price * (1.0 + 0.04 * (4 - np.minimum(seats, 4)))  # moins de places : plus cher la place
    return price


def load_cities(path) -> pd.DataFrame:
    """Charge ml/data/cities.csv (colonnes : name, name_en, lat, lng)."""
    return pd.read_csv(path)


def generate_synthetic(cities: pd.DataFrame, n: int, seed: int = 42) -> pd.DataFrame:
    """Fabrique `n` tronçons simulés avec leur prix par place."""
    rng = np.random.default_rng(seed)
    count = len(cities)

    # Les trajets très courts (< 25 km) ou irréalistes (> 900 km) sont écartés.
    origin = rng.integers(0, count, size=n * 3)
    dest = rng.integers(0, count, size=n * 3)
    keep = origin != dest
    origin, dest = origin[keep], dest[keep]

    frame = pd.DataFrame(
        {
            "from_city": cities["name"].to_numpy()[origin],
            "to_city": cities["name"].to_numpy()[dest],
            "from_lat": cities["lat"].to_numpy()[origin],
            "from_lng": cities["lng"].to_numpy()[origin],
            "to_lat": cities["lat"].to_numpy()[dest],
            "to_lng": cities["lng"].to_numpy()[dest],
        }
    )
    km = np.asarray(road_distance_km(frame["from_lat"], frame["from_lng"], frame["to_lat"], frame["to_lng"]), dtype=float)
    frame = frame[(km >= 25) & (km <= 900)].head(n).reset_index(drop=True)
    size = len(frame)

    # Départs répartis sur les heures « plausibles » (5 h - 22 h), plus denses le matin et le soir.
    hours = rng.choice(
        np.arange(5, 23),
        size=size,
        p=_normalise([2, 5, 7, 6, 4, 3, 3, 3, 3, 4, 5, 6, 6, 5, 4, 3, 2, 1]),
    )
    minutes = rng.choice([0, 15, 30, 45], size=size)
    days = rng.integers(0, 7, size=size)
    base = pd.Timestamp("2026-01-05")  # un lundi
    departure = base + pd.to_timedelta(days, unit="D") + pd.to_timedelta(hours, unit="h") + pd.to_timedelta(minutes, unit="m")
    frame["depart_at"] = departure.strftime("%Y-%m-%dT%H:%M")

    frame["seats_total"] = rng.choice([1, 2, 3, 4, 5, 6], size=size, p=_normalise([2, 4, 6, 6, 2, 1]))

    major_o = frame["from_city"].isin(MAJOR_CITIES).astype(int).to_numpy()
    major_d = frame["to_city"].isin(MAJOR_CITIES).astype(int).to_numpy()
    distance = np.asarray(
        road_distance_km(frame["from_lat"], frame["from_lng"], frame["to_lat"], frame["to_lng"]), dtype=float
    )

    rule = reference_price(distance, hours, days, frame["seats_total"].to_numpy(), major_o, major_d)
    noisy = rule * rng.lognormal(mean=0.0, sigma=0.05, size=size)  # écart d'un conducteur à l'autre
    frame["price_rule"] = rule
    frame["price_mad"] = np.maximum(np.round(noisy / 5.0) * 5.0, 10).astype(int)
    frame["source"] = "synthetic"
    return frame


def _normalise(weights):
    arr = np.asarray(weights, dtype=float)
    return arr / arr.sum()
