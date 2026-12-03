"""Service HTTP local pour le prix suggéré et la validation visuelle des véhicules.

    python ml/serve.py [--host 127.0.0.1] [--port 5001]

Routes :
  GET  /health
  POST /suggest           -> suggestion de prix
  POST /validate-vehicle  -> contrôle photos avant/arrière + cohérence plaque

Le service n'écoute qu'en local : aucune authentification.
"""

from __future__ import annotations

import argparse
import html
import json
import math
import os
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

import joblib
import pandas as pd

from features import build_features, round_to_5
from vision_validate import validate_vehicle

MODEL_PATH = Path(__file__).resolve().parent / "models" / "price_model.joblib"
MAX_SUGGEST_BYTES = 4096
MAX_VISION_BYTES = 12 * 1024 * 1024  # deux photos en base64
MAX_PRICE = 2000


class BadRequest(ValueError):
    """Requête mal formée : renvoyée en 400."""


def load_bundle(path: Path = MODEL_PATH) -> dict:
    return joblib.load(path)


def _point(payload: dict, key: str) -> tuple[str, float, float]:
    point = payload.get(key)
    if not isinstance(point, dict):
        raise BadRequest(f"« {key} » est obligatoire.")
    try:
        lat, lng = float(point["lat"]), float(point["lng"])
    except (KeyError, TypeError, ValueError) as error:
        raise BadRequest(f"« {key} » doit contenir lat et lng numériques.") from error
    if not (math.isfinite(lat) and math.isfinite(lng)) or abs(lat) > 90 or abs(lng) > 180:
        raise BadRequest(f"Coordonnées de « {key} » hors limites.")
    return str(point.get("name", ""))[:80], lat, lng


def suggest(bundle: dict, payload: dict) -> dict:
    origin_name, origin_lat, origin_lng = _point(payload, "from")
    dest_name, dest_lat, dest_lng = _point(payload, "to")

    try:
        departure = pd.Timestamp(str(payload.get("depart_at", "")))
    except (ValueError, TypeError) as error:
        raise BadRequest("« depart_at » doit être une date ISO (2026-12-05T08:00).") from error
    if pd.isna(departure):
        raise BadRequest("« depart_at » doit être une date ISO (2026-12-05T08:00).")

    try:
        seats = int(payload.get("seats", 3))
    except (TypeError, ValueError) as error:
        raise BadRequest("« seats » doit être un entier.") from error

    row = {
        "from_city": origin_name,
        "to_city": dest_name,
        "from_lat": origin_lat,
        "from_lng": origin_lng,
        "to_lat": dest_lat,
        "to_lng": dest_lng,
        "depart_at": departure.strftime("%Y-%m-%dT%H:%M"),
        "seats_total": seats,
    }
    road_km = payload.get("road_km")
    if road_km is not None:
        try:
            row["road_km"] = float(road_km)
        except (TypeError, ValueError) as error:
            raise BadRequest("« road_km » doit être un nombre.") from error

    features = build_features(pd.DataFrame([row]))
    raw = float(bundle["model"].predict(features[bundle["features"]])[0])

    quantiles = bundle["residual_quantiles"]
    price = int(round_to_5(raw))
    low = int(round_to_5(raw * (1 + quantiles["low"])))
    high = int(round_to_5(raw * (1 + quantiles["high"])))
    low, high = min(low, price), max(high, price)

    if price > MAX_PRICE:
        raise BadRequest("Trajet hors du domaine du modèle.")

    return {
        "price": price,
        "low": low,
        "high": high,
        "distance_km": round(float(features["distance_km"].iloc[0]), 1),
        "source": "model",
        "model_version": bundle["version"],
    }


def escape_markup(value):
    """Neutralise <, > et & dans toutes les chaînes d'une réponse (texte issu d'un modèle ou d'une photo)."""
    if isinstance(value, str):
        return html.escape(value, quote=False)
    if isinstance(value, dict):
        return {escape_markup(key): escape_markup(item) for key, item in value.items()}
    if isinstance(value, (list, tuple)):
        return [escape_markup(item) for item in value]
    return value


def make_handler(bundle: dict):
    class Handler(BaseHTTPRequestHandler):
        server_version = "EMCMl/1.1"

        def _send(self, status: int, body: dict) -> None:
            data = json.dumps(escape_markup(body), ensure_ascii=False).encode("utf-8")
            self.send_response(status)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(data)))
            # Réponse JSON uniquement : le navigateur ne doit jamais l'interpréter comme du HTML.
            self.send_header("X-Content-Type-Options", "nosniff")
            self.send_header("Content-Security-Policy", "default-src 'none'")
            self.end_headers()
            self.wfile.write(data)

        def do_GET(self) -> None:  # noqa: N802
            if self.path == "/health":
                from vision_validate import active_vision_backend

                self._send(
                    200,
                    {
                        "status": "ok",
                        "model_version": bundle["version"],
                        "trained_at": bundle["trained_at"],
                        "vision": active_vision_backend(),
                    },
                )
            else:
                self._send(404, {"error": "Route inconnue."})

        def do_POST(self) -> None:  # noqa: N802
            if self.path not in {"/suggest", "/validate-vehicle"}:
                self._send(404, {"error": "Route inconnue."})
                return

            try:
                length = int(self.headers.get("Content-Length", "0"))
            except ValueError:
                length = 0

            limit = MAX_VISION_BYTES if self.path == "/validate-vehicle" else MAX_SUGGEST_BYTES
            if length <= 0 or length > limit:
                self._send(400, {"error": "Corps JSON absent ou trop volumineux."})
                return

            try:
                payload = json.loads(self.rfile.read(length))
                if not isinstance(payload, dict):
                    raise BadRequest("Le corps doit être un objet JSON.")
                if self.path == "/suggest":
                    self._send(200, suggest(bundle, payload))
                else:
                    self._send(200, validate_vehicle(payload))
            except (json.JSONDecodeError, UnicodeDecodeError):
                self._send(400, {"error": "JSON invalide."})
            except BadRequest as error:
                self._send(400, {"error": str(error)})
            except Exception as error:  # noqa: BLE001 — renvoyer une erreur propre au client Symfony
                self._send(500, {"error": "Erreur interne du service ML.", "detail": str(error)[:200]})

        def log_message(self, format: str, *args) -> None:  # noqa: A002
            return

    return Handler


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--host", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=5001)
    args = parser.parse_args()

    if not MODEL_PATH.exists():
        raise SystemExit("Modèle introuvable. Lancez d'abord : python ml/train.py")

    bundle = load_bundle()
    from vision_validate import active_vision_backend

    backend = active_vision_backend()
    if backend == "local":
        # Poids YOLO/EasyOCR chargés au 1er /validate-vehicle (pas au boot).
        vision = "local YOLOv8n+EasyOCR (chargement paresseux)"
    elif backend == "openai":
        vision = "OpenAI vision"
    else:
        vision = "règles seules — pip install ultralytics easyocr pour le 2e modèle"

    server = ThreadingHTTPServer((args.host, args.port), make_handler(bundle))
    print(f"Service ML prêt sur {args.host}:{args.port} (HTTP local, non exposé sur Internet)")
    print(f"  prix : modèle {bundle['version']} ({bundle['trained_at']})")
    print(f"  vision véhicules : {vision}")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()
