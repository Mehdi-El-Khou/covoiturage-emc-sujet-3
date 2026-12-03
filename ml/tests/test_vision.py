"""Tests de la validation visuelle. Lancer : python -m unittest discover -s ml/tests"""

from __future__ import annotations

import base64
import io
import os
import sys
import unittest
from pathlib import Path
from unittest.mock import patch

from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from vision_local import extract_plate_candidates, plate_found_in_texts  # noqa: E402
from vision_validate import active_vision_backend, plates_match, validate_vehicle  # noqa: E402


def encode_image(image: Image.Image) -> dict:
    buffer = io.BytesIO()
    image.save(buffer, format="JPEG")
    return {"mime": "image/jpeg", "data": base64.b64encode(buffer.getvalue()).decode("ascii")}


def noisy_photo(size=(480, 300)) -> Image.Image:
    image = Image.new("RGB", size)
    pixels = image.load()
    width, height = size
    for x in range(width):
        for y in range(height):
            pixels[x, y] = (30 + (x * y) % 90, 40 + x % 100, 50 + y % 120)
    return image


class PlateMatchTest(unittest.TestCase):
    def test_plates_match_with_spacing(self):
        self.assertTrue(plates_match("48213-A-33", "48213 A 33"))
        self.assertFalse(plates_match("48213-A-33", "11111-B-01"))

    def test_extract_plate_candidates(self):
        texts = [("Matricule", 0.9), ("48213-A-33", 0.8), ("Dacia", 0.7)]
        candidates = extract_plate_candidates(texts)
        self.assertTrue(any(plates_match("48213-A-33", c) for c in candidates))

    def test_plate_found_in_joined_ocr(self):
        texts = [("N° 48213 A 33 Agadir", 0.85)]
        self.assertTrue(plate_found_in_texts("48213-A-33", texts))

    def test_moroccan_plate_with_arabic_letter_unread_by_ocr(self):
        texts = [("4631", 0.9), ("40", 0.8)]
        self.assertTrue(plate_found_in_texts("4631-B-40", texts))
        self.assertTrue(plate_found_in_texts("4631 B 40", texts))
        self.assertFalse(plate_found_in_texts("4631-B-41", texts))
        self.assertFalse(plate_found_in_texts("9999-B-40", texts))


class ValidateVehicleTest(unittest.TestCase):
    def setUp(self):
        self._backend = os.environ.get("EMC_VISION_BACKEND")
        os.environ["EMC_VISION_BACKEND"] = "rules"
        os.environ.pop("OPENAI_API_KEY", None)

    def tearDown(self):
        if self._backend is None:
            os.environ.pop("EMC_VISION_BACKEND", None)
        else:
            os.environ["EMC_VISION_BACKEND"] = self._backend

    def test_rejects_blank_car_photo(self):
        blank = Image.new("RGB", (400, 300), (245, 245, 245))
        card = noisy_photo((400, 280))
        payload = {
            "brand": "Dacia",
            "model": "Logan",
            "plate": "48213-A-33",
            "front": encode_image(blank),
            "rear": encode_image(blank),
            "card_recto": encode_image(card),
            "card_verso": encode_image(card),
        }
        result = validate_vehicle(payload)
        self.assertFalse(result["accepted"])
        self.assertTrue({"not_a_car", "rear_not_a_car"} & set(result["errors"]))

    def test_portrait_phone_photos_are_not_rejected(self):
        for size in [(375, 667), (360, 780)]:  # 9:16 et 9:19,5
            car = noisy_photo(size)
            card = noisy_photo((420, 280))
            payload = {
                "brand": "Dacia",
                "model": "Logan",
                "plate": "48213-A-33",
                "front": encode_image(car),
                "rear": encode_image(car),
                "card_recto": encode_image(card),
                "card_verso": encode_image(card),
            }
            result = validate_vehicle(payload)
            self.assertTrue(result["accepted"], f"{size}: {result['errors']}")

    def test_accepts_plausible_photos_in_rules_mode(self):
        car = noisy_photo()
        card = noisy_photo((420, 280))
        payload = {
            "brand": "Dacia",
            "model": "Logan",
            "plate": "48213-A-33",
            "front": encode_image(car),
            "rear": encode_image(car),
            "card_recto": encode_image(card),
            "card_verso": encode_image(card),
        }
        result = validate_vehicle(payload)
        self.assertTrue(result["accepted"])
        self.assertEqual(result["source"], "rules")

    def test_local_backend_rejects_when_no_vehicle_detected(self):
        os.environ["EMC_VISION_BACKEND"] = "local"
        car = noisy_photo()
        card = noisy_photo((420, 280))
        payload = {
            "brand": "Dacia",
            "model": "Logan",
            "plate": "48213-A-33",
            "front": encode_image(car),
            "rear": encode_image(car),
            "card_recto": encode_image(card),
            "card_verso": encode_image(card),
        }

        fake = {
            "errors": ["not_a_car", "rear_not_a_car"],
            "warnings": [],
            "details": {"backend": "yolo+easyocr"},
            "source": "local",
        }
        with patch("vision_local.local_vision_available", return_value=True), patch(
            "vision_local.validate_with_local_models", return_value=fake
        ):
            # active_vision_backend imports local_vision_available from vision_local
            with patch("vision_validate.active_vision_backend", return_value="local"):
                result = validate_vehicle(payload)

        self.assertFalse(result["accepted"])
        self.assertEqual(result["source"], "local")
        self.assertIn("not_a_car", result["errors"])


class BackendStatusTest(unittest.TestCase):
    def test_rules_when_forced(self):
        os.environ["EMC_VISION_BACKEND"] = "rules"
        os.environ.pop("OPENAI_API_KEY", None)
        self.assertEqual(active_vision_backend(), "rules")
        os.environ.pop("EMC_VISION_BACKEND", None)


if __name__ == "__main__":
    unittest.main()
