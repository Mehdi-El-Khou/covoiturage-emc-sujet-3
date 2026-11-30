"""Variables du modèle de prix, partagées entre l'entraînement et le service.

Un seul endroit construit les variables : le modèle est donc toujours appelé
avec exactement ce qu'il a vu à l'entraînement (pas de décalage train/serve).

Unité de prédiction : le prix par place, en MAD, d'un tronçon entre deux villes.
"""

from __future__ import annotations

import numpy as np
import pandas as pd

EARTH_RADIUS_KM = 6371.0088

# Facteur ligne droite -> route. Provisoire : il sera remplacé par la distance
# routière réelle (OSRM) dès que celle-ci sera branchée côté Symfony ; le modèle
# la recevra alors via la colonne facultative « road_km ».
ROAD_FACTOR = 1.25

# Repère simple « sans IA » : prix au kilomètre d'un covoiturage au Maroc.
# Sert de point de comparaison au modèle et de secours côté PHP.
BASELINE_MAD_PER_KM = 0.33

# Grandes villes : les axes entre elles sont plus demandés (donc un peu plus chers).
MAJOR_CITIES = frozenset(
    {
        "Casablanca",
        "Rabat",
        "Marrakech",
        "Tanger",
        "Fès",
        "Agadir",
        "Meknès",
        "Oujda",
        "Kénitra",
        "Tétouan",
    }
)

FEATURES = [
    "distance_km",
    "depart_hour",
    "depart_weekday",
    "seats_total",
    "major_origin",
    "major_dest",
]


def haversine_km(lat1, lng1, lat2, lng2):
    """Distance à vol d'oiseau (km). Accepte des scalaires ou des tableaux."""
    lat1, lng1, lat2, lng2 = (np.radians(np.asarray(v, dtype=float)) for v in (lat1, lng1, lat2, lng2))
    a = np.sin((lat2 - lat1) / 2) ** 2 + np.cos(lat1) * np.cos(lat2) * np.sin((lng2 - lng1) / 2) ** 2
    return 2 * EARTH_RADIUS_KM * np.arcsin(np.sqrt(a))


def road_distance_km(lat1, lng1, lat2, lng2):
    """Estimation de la distance routière quand OSRM n'est pas disponible."""
    return haversine_km(lat1, lng1, lat2, lng2) * ROAD_FACTOR


def round_to_5(value, minimum: int = 5):
    """Arrondit au multiple de 5 MAD le plus proche : un prix « humain »."""
    rounded = np.round(np.asarray(value, dtype=float) / 5.0) * 5.0
    return np.maximum(rounded, minimum)


def baseline_price(distance_km):
    """Prix « sans IA » : kilomètres x tarif moyen, arrondi à 5 MAD."""
    return round_to_5(np.asarray(distance_km, dtype=float) * BASELINE_MAD_PER_KM)


def build_features(df: pd.DataFrame) -> pd.DataFrame:
    """Transforme des tronçons bruts en variables du modèle.

    Colonnes attendues : from_city, to_city, from_lat, from_lng, to_lat, to_lng,
    depart_at (ISO « 2026-12-05T08:00 »), seats_total.
    Colonne facultative : road_km (distance routière réelle, prioritaire si renseignée).
    """
    departure = pd.to_datetime(df["depart_at"])

    distance = road_distance_km(df["from_lat"], df["from_lng"], df["to_lat"], df["to_lng"])
    if "road_km" in df.columns:
        distance = np.where(df["road_km"].notna(), df["road_km"], distance)

    features = pd.DataFrame(index=df.index)
    features["distance_km"] = np.asarray(distance, dtype=float)
    features["depart_hour"] = departure.dt.hour.astype(int)
    features["depart_weekday"] = departure.dt.day_of_week.astype(int)
    features["seats_total"] = df["seats_total"].astype(int).clip(1, 8)
    features["major_origin"] = df["from_city"].isin(MAJOR_CITIES).astype(int)
    features["major_dest"] = df["to_city"].isin(MAJOR_CITIES).astype(int)

    return features[FEATURES]


def load_real_segments(path) -> pd.DataFrame:
    """Charge l'export des tronçons réels (commande Symfony app:ml:export).

    Retourne un DataFrame vide, avec les bonnes colonnes, s'il n'y a rien d'exploitable.
    """
    try:
        df = pd.read_csv(path)
    except (FileNotFoundError, pd.errors.EmptyDataError):
        return pd.DataFrame()

    needed = {"from_city", "to_city", "from_lat", "from_lng", "to_lat", "to_lng", "depart_at", "seats_total", "price_mad"}
    if not needed.issubset(df.columns):
        return pd.DataFrame()

    df = df.dropna(subset=list(needed))
    df = df[(df["price_mad"] > 0) & (df["from_city"] != df["to_city"])]
    return df.reset_index(drop=True)
