"""Tests du service HTTP : réponses JSON sans balisage actif. Lancer : python -m unittest discover -s ml/tests"""

from __future__ import annotations

import io
import json
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from serve import make_handler  # noqa: E402


def make_bare_handler():
    """Handler sans socket : on capture ce que _send() écrit réellement."""
    handler_class = make_handler({"version": "test", "trained_at": "test"})
    handler = object.__new__(handler_class)
    handler.wfile = io.BytesIO()
    handler.sent_headers = {}
    handler.send_response = lambda status: setattr(handler, "status", status)
    handler.send_header = lambda name, value: handler.sent_headers.__setitem__(name, value)
    handler.end_headers = lambda: None
    return handler


class SendTest(unittest.TestCase):
    def test_markup_from_a_model_answer_is_neutralised(self) -> None:
        handler = make_bare_handler()

        handler._send(200, {"reasons": ["<script>alert(1)</script>"], "plate": "4631-B-40 & co"})

        payload = handler.wfile.getvalue()
        self.assertNotIn(b"<script>", payload)
        self.assertIn(b"&lt;script&gt;alert(1)&lt;/script&gt;", payload)
        self.assertIn(b"4631-B-40 &amp; co", payload)
        # Le JSON reste lisible par le client Symfony.
        self.assertEqual(200, handler.status)
        self.assertEqual("nosniff", handler.sent_headers["X-Content-Type-Options"])

    def test_plain_json_is_left_readable(self) -> None:
        handler = make_bare_handler()

        handler._send(200, {"ok": True, "price": 35, "note": "Photo avant : véhicule détecté"})

        decoded = json.loads(handler.wfile.getvalue().decode("utf-8"))
        self.assertEqual({"ok": True, "price": 35, "note": "Photo avant : véhicule détecté"}, decoded)


if __name__ == "__main__":
    unittest.main()
