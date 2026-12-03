"""Validation visuelle des photos de véhicule et de carte grise.

Ordre des backends :
1. OPENAI_API_KEY → GPT-4o-mini (optionnel)
2. sinon modèles locaux pré-entraînés (YOLOv8n + EasyOCR)
3. sinon règles heuristiques (image lisible / pas blanche)
"""

from __future__ import annotations

import base64
import io
import json
import os
import re
from typing import Any

from PIL import Image, UnidentifiedImageError


def normalize_plate(value: str | None) -> str:
    if not value:
        return ""
    value = value.upper().replace("–", "-").replace("—", "-")
    value = re.sub(r"\s+", "", value)
    return re.sub(r"[^A-Z0-9\-]", "", value)


def compact_plate(value: str | None) -> str:
    return re.sub(r"[^A-Z0-9]", "", normalize_plate(value))


def plates_match(plate: str, registration_card: str) -> bool:
    a, b = compact_plate(plate), compact_plate(registration_card)
    if not a or not b:
        return False
    return a == b or a in b or b in a


def decode_image(payload: dict | None) -> Image.Image:
    if not isinstance(payload, dict) or "data" not in payload:
        raise ValueError("image_missing")
    try:
        raw = base64.b64decode(payload["data"], validate=False)
        image = Image.open(io.BytesIO(raw))
        image.load()
        return image.convert("RGB")
    except (UnidentifiedImageError, OSError, ValueError) as error:
        raise ValueError("image_unreadable") from error


def basic_image_ok(image: Image.Image) -> bool:
    width, height = image.size
    return width >= 160 and height >= 120 and width * height <= 40_000_000


def looks_like_blank_scan(image: Image.Image) -> bool:
    """Refuse les scans presque blancs / sans contraste (souvent pas une photo de voiture)."""
    width, height = image.size
    # Une photo de téléphone en portrait va jusqu'à 9:19,5 (≈ 2,17) : seules les bandes extrêmes sont refusées.
    if height / max(width, 1) > 2.4:
        return True

    small = image.resize((96, 96), Image.Resampling.BILINEAR)
    gray = small.convert("L")
    histogram = gray.histogram()
    total = sum(histogram) or 1
    mean = sum(index * count for index, count in enumerate(histogram)) / total
    variance = sum(((index - mean) ** 2) * count for index, count in enumerate(histogram)) / total
    if mean > 225 and variance < 300:
        return True
    if variance < 60:
        return True
    return False


def active_vision_backend() -> str:
    """Valeur exposée par /health : openai | local | rules."""
    forced = os.environ.get("EMC_VISION_BACKEND", "auto").strip().lower()
    if forced in {"openai", "local", "rules"}:
        if forced == "openai" and not os.environ.get("OPENAI_API_KEY", "").strip():
            return "rules"
        if forced == "local":
            try:
                from vision_local import local_vision_available

                return "local" if local_vision_available() else "rules"
            except ImportError:
                return "rules"
        return forced

    if os.environ.get("OPENAI_API_KEY", "").strip():
        return "openai"
    try:
        from vision_local import local_vision_available

        if local_vision_available():
            return "local"
    except ImportError:
        pass
    return "rules"


def validate_vehicle(payload: dict[str, Any]) -> dict[str, Any]:
    brand = str(payload.get("brand") or "").strip()
    model = str(payload.get("model") or "").strip()
    plate = str(payload.get("plate") or "").strip()

    errors: list[str] = []
    warnings: list[str] = []

    try:
        front = decode_image(payload.get("front"))
        rear = decode_image(payload.get("rear"))
        card_recto = decode_image(payload.get("card_recto"))
        card_verso = decode_image(payload.get("card_verso"))
    except ValueError as error:
        code = str(error)
        if code == "image_unreadable":
            return {"accepted": False, "errors": ["front_unreadable"], "warnings": warnings, "source": "rules"}
        return {"accepted": False, "errors": ["rejected"], "warnings": warnings, "source": "rules"}

    if not basic_image_ok(front):
        errors.append("front_unreadable")
    if not basic_image_ok(rear):
        errors.append("rear_unreadable")
    if not basic_image_ok(card_recto) or not basic_image_ok(card_verso):
        errors.append("card_unreadable")

    if looks_like_blank_scan(front):
        errors.append("not_a_car")
    if looks_like_blank_scan(rear):
        errors.append("rear_not_a_car")

    if errors:
        return {"accepted": False, "errors": list(dict.fromkeys(errors)), "warnings": warnings, "source": "rules"}

    backend = active_vision_backend()

    if backend == "openai":
        vision = _openai_vision(
            os.environ["OPENAI_API_KEY"].strip(),
            front,
            rear,
            card_recto,
            card_verso,
            brand,
            model,
            plate,
        )
        errors.extend(vision.get("errors", []))
        warnings.extend(vision.get("warnings", []))
        errors = list(dict.fromkeys(errors))
        warnings = list(dict.fromkeys(warnings))
        return {
            "accepted": len(errors) == 0,
            "errors": errors,
            "warnings": warnings,
            "source": "openai",
            "details": vision.get("details"),
        }

    if backend == "local":
        from vision_local import validate_with_local_models

        vision = validate_with_local_models(front, rear, card_recto, card_verso, brand, model, plate)
        errors = list(dict.fromkeys(vision.get("errors", [])))
        warnings = list(dict.fromkeys([w for w in vision.get("warnings", []) if w not in errors]))
        return {
            "accepted": len(errors) == 0,
            "errors": errors,
            "warnings": warnings,
            "source": vision.get("source", "local"),
            "details": vision.get("details"),
        }

    warnings.append("offline_warning")
    return {"accepted": True, "errors": [], "warnings": warnings, "source": "rules"}


def _openai_vision(
    api_key: str,
    front: Image.Image,
    rear: Image.Image,
    card_recto: Image.Image,
    card_verso: Image.Image,
    brand: str,
    model: str,
    plate: str,
) -> dict:
    from openai import OpenAI

    client = OpenAI(api_key=api_key)
    prompt = f"""Tu contrôles des documents pour une appli de covoiturage au Maroc.
Données déclarées :
- marque: {brand}
- modèle: {model}
- plaque saisie: {plate}

Images dans l'ordre :
1) photo avant du véhicule
2) photo arrière du véhicule
3) carte grise recto
4) carte grise verso

Réponds UNIQUEMENT en JSON :
{{
  "front_is_car": true/false,
  "rear_is_car": true/false,
  "brand_matches": true/false,
  "plate_on_car_matches": true/false/null,
  "card_is_registration": true/false,
  "plate_on_card_matches": true/false/null,
  "detected_plate_on_car": "...",
  "detected_plate_on_card": "...",
  "notes": "court"
}}
Règles :
- front_is_car / rear_is_car : photo d'une vraie voiture (pas personne / paysage / autre document).
- brand_matches : la voiture ressemble à la marque/modèle (false si Dacia vs Range Rover).
- plate_on_car_matches : si plaque lisible sur la voiture, compatible avec « {plate} ».
- card_is_registration : les images 3 et 4 sont bien une carte grise.
- plate_on_card_matches : l'immatriculation sur la carte grise est compatible avec « {plate} ».
"""

    def as_data_url(image: Image.Image) -> str:
        buffer = io.BytesIO()
        image.save(buffer, format="JPEG", quality=85)
        return "data:image/jpeg;base64," + base64.b64encode(buffer.getvalue()).decode("ascii")

    response = client.chat.completions.create(
        model=os.environ.get("OPENAI_VISION_MODEL", "gpt-4o-mini"),
        temperature=0,
        response_format={"type": "json_object"},
        messages=[
            {
                "role": "user",
                "content": [
                    {"type": "text", "text": prompt},
                    {"type": "image_url", "image_url": {"url": as_data_url(front)}},
                    {"type": "image_url", "image_url": {"url": as_data_url(rear)}},
                    {"type": "image_url", "image_url": {"url": as_data_url(card_recto)}},
                    {"type": "image_url", "image_url": {"url": as_data_url(card_verso)}},
                ],
            }
        ],
    )

    raw = response.choices[0].message.content or "{}"
    try:
        data = json.loads(raw)
    except json.JSONDecodeError:
        return {"errors": ["rejected"], "warnings": [], "details": raw}

    errors: list[str] = []
    if data.get("front_is_car") is False:
        errors.append("not_a_car")
    if data.get("rear_is_car") is False:
        errors.append("rear_not_a_car")
    if data.get("brand_matches") is False:
        errors.append("brand_mismatch")
    if data.get("plate_on_car_matches") is False:
        errors.append("plate_mismatch")
    elif data.get("plate_on_car_matches") is None:
        errors.append("plate_unreadable")
    if data.get("card_is_registration") is False:
        errors.append("card_unreadable")
    if data.get("plate_on_card_matches") is False:
        errors.append("plate_card_mismatch")
    elif data.get("plate_on_card_matches") is None and data.get("card_is_registration") is not False:
        errors.append("card_plate_unreadable")

    return {"errors": errors, "warnings": [], "details": data}
