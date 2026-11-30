"""Tests du pipeline ML. Lancer : python -m unittest discover -s ml/tests -t ml"""

from __future__ import annotations

import sys
import unittest
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.ensemble import RandomForestRegressor

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from features import FEATURES, baseline_price, build_features, haversine_km, load_real_segments, round_to_5  # noqa: E402
from generate_data import generate_synthetic, load_cities  # noqa: E402
from serve import BadRequest, suggest  # noqa: E402

CITIES = ROOT / "data" / "cities.csv"

AGADIR = {"name": "Agadir", "lat": 30.4278, "lng": -9.5981}
MARRAKECH = {"name": "Marrakech", "lat": 31.6295, "lng": -7.9811}


class FeaturesTest(unittest.TestCase):
    def test_haversine_known_distance(self):
        # Casablanca - Rabat : environ 87 km à vol d'oiseau.
        distance = float(haversine_km(33.5731, -7.5898, 34.0209, -6.8416))
        self.assertAlmostEqual(distance, 87, delta=3)

    def test_same_point_is_zero(self):
        self.assertAlmostEqual(float(haversine_km(30.0, -9.0, 30.0, -9.0)), 0.0, places=6)

    def test_prices_are_rounded_to_five(self):
        self.assertEqual(list(round_to_5([12, 13, 38, 2])), [10, 15, 40, 5])

    def test_baseline_scales_with_distance(self):
        self.assertEqual(int(baseline_price(100)), 35)  # 33 -> 35

    def test_build_features_has_the_expected_columns(self):
        frame = pd.DataFrame(
            [
                {
                    "from_city": "Agadir", "to_city": "Marrakech", "from_lat": 30.4278, "from_lng": -9.5981,
                    "to_lat": 31.6295, "to_lng": -7.9811, "depart_at": "2026-12-04T08:30", "seats_total": 3,
                }
            ]
        )
        features = build_features(frame)
        self.assertEqual(list(features.columns), FEATURES)
        self.assertEqual(int(features["depart_hour"].iloc[0]), 8)
        self.assertEqual(int(features["depart_weekday"].iloc[0]), 4)  # un vendredi
        self.assertEqual(int(features["major_origin"].iloc[0]), 1)

    def test_road_km_overrides_the_estimate(self):
        frame = pd.DataFrame(
            [
                {
                    "from_city": "A", "to_city": "B", "from_lat": 30.0, "from_lng": -9.0, "to_lat": 31.0,
                    "to_lng": -8.0, "depart_at": "2026-12-05T08:30", "seats_total": 3, "road_km": 123.0,
                }
            ]
        )
        self.assertEqual(float(build_features(frame)["distance_km"].iloc[0]), 123.0)

    def test_missing_real_file_gives_an_empty_frame(self):
        self.assertTrue(load_real_segments(ROOT / "data" / "does-not-exist.csv").empty)


class GeneratorTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.cities = load_cities(CITIES)

    def test_generation_is_reproducible(self):
        first = generate_synthetic(self.cities, 300, seed=7)
        second = generate_synthetic(self.cities, 300, seed=7)
        pd.testing.assert_frame_equal(first, second)

    def test_generated_rows_are_plausible(self):
        data = generate_synthetic(self.cities, 500, seed=1)
        self.assertGreater(len(data), 400)
        self.assertTrue((data["from_city"] != data["to_city"]).all())
        self.assertTrue((data["price_mad"] % 5 == 0).all())
        self.assertTrue(data["price_mad"].between(10, 600).all())
        self.assertTrue(data["seats_total"].between(1, 8).all())

    def test_longer_trips_cost_more_on_average(self):
        data = generate_synthetic(self.cities, 2000, seed=3)
        features = build_features(data)
        short = data.loc[features["distance_km"] < 100, "price_mad"].mean()
        long = data.loc[features["distance_km"] > 300, "price_mad"].mean()
        self.assertGreater(long, short * 2)


class SuggestTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cities = load_cities(CITIES)
        data = generate_synthetic(cities, 1500, seed=5)
        model = RandomForestRegressor(n_estimators=30, random_state=0, n_jobs=1)
        model.fit(build_features(data), data["price_mad"])
        cls.bundle = {
            "model": model,
            "features": FEATURES,
            "version": "test",
            "trained_at": "now",
            "residual_quantiles": {"low": -0.1, "high": 0.1},
        }

    def request(self, **overrides):
        payload = {"from": AGADIR, "to": MARRAKECH, "depart_at": "2026-12-05T08:00", "seats": 3}
        payload.update(overrides)
        return payload

    def test_suggestion_is_a_coherent_range(self):
        result = suggest(self.bundle, self.request())
        self.assertLessEqual(result["low"], result["price"])
        self.assertLessEqual(result["price"], result["high"])
        self.assertEqual(result["price"] % 5, 0)
        self.assertGreater(result["price"], 40)  # ~255 km de route
        self.assertLess(result["price"], 140)

    def test_a_farther_destination_costs_more(self):
        near = suggest(self.bundle, self.request())["price"]
        casablanca = {"name": "Casablanca", "lat": 33.5731, "lng": -7.5898}
        far = suggest(self.bundle, self.request(to=casablanca))["price"]
        self.assertGreater(far, near)

    def test_invalid_requests_are_rejected(self):
        with self.assertRaises(BadRequest):
            suggest(self.bundle, {"to": MARRAKECH, "depart_at": "2026-12-05T08:00"})
        with self.assertRaises(BadRequest):
            suggest(self.bundle, self.request(depart_at="pas une date"))
        with self.assertRaises(BadRequest):
            suggest(self.bundle, self.request(seats="beaucoup"))
        with self.assertRaises(BadRequest):
            suggest(self.bundle, self.request(to={"name": "X", "lat": 999, "lng": 0}))

    def test_real_road_distance_is_used_when_given(self):
        default = suggest(self.bundle, self.request())
        longer = suggest(self.bundle, self.request(road_km=default["distance_km"] * 2))
        self.assertGreater(longer["price"], default["price"])
        self.assertTrue(np.isclose(longer["distance_km"], default["distance_km"] * 2, atol=0.2))


if __name__ == "__main__":
    unittest.main()
