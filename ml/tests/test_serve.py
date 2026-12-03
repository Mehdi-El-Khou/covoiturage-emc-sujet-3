"""Tests du service HTTP : réponses JSON sans balisage actif. Lancer : python -m unittest discover -s ml/tests"""

from __future__ import annotations

import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from serve import escape_markup  # noqa: E402


class EscapeMarkupTest(unittest.TestCase):
    def test_markup_is_neutralised_in_nested_structures(self) -> None:
        body = {"reasons": ["<script>alert(1)</script>"], "detail": {"plate": "4631-B-40 & co"}}

        escaped = escape_markup(body)

        self.assertEqual(["&lt;script&gt;alert(1)&lt;/script&gt;"], escaped["reasons"])
        self.assertEqual("4631-B-40 &amp; co", escaped["detail"]["plate"])

    def test_plain_values_are_left_untouched(self) -> None:
        body = {"ok": True, "price": 35, "low": 30.5, "note": None, "text": "Photo avant : véhicule détecté"}

        self.assertEqual(body, escape_markup(body))


if __name__ == "__main__":
    unittest.main()
