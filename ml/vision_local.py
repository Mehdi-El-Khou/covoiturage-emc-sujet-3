"""Validation visuelle locale via modèles pré-entraînés.

- YOLOv8n (Ultralytics, COCO) : détecte voiture / camionnette / bus / moto
- EasyOCR : lit l'immatriculation sur la photo arrière et sur la carte grise

Aucun appel cloud. Les poids se téléchargent au premier lancement.
"""

from __future__ import annotations

import re
import threading
from functools import lru_cache
from typing import Any

import numpy as np
from PIL import Image

# Classes COCO utiles pour un véhicule de covoiturage.
VEHICLE_CLASS_IDS = {2, 3, 5, 7}  # car, motorcycle, bus, truck
VEHICLE_CONFIDENCE = 0.35
OCR_MIN_CONFIDENCE = 0.25

# Motifs proches des plaques marocaines (ex. 48213-A-33, 12345 B 1).
_PLATE_TOKEN = re.compile(r"(?i)(?<![A-Z0-9])(\d{1,6}\s*[-|]?\s*[A-Z]{1,2}\s*[-|]?\s*\d{1,2})(?![A-Z0-9])")
_COMPACT_PLATE = re.compile(r"(?i)(?<![A-Z0-9])(\d{4,6}[A-Z]{1,2}\d{1,2})(?![A-Z0-9])")

_lock = threading.Lock()
_yolo = None
_ocr = None
_init_error: str | None = None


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


def local_vision_available() -> bool:
    """True si ultralytics + easyocr sont importables."""
    try:
        import easyocr  # noqa: F401
        import ultralytics  # noqa: F401
    except ImportError:
        return False
    return True


def vision_status() -> str:
    if local_vision_available():
        return "local"
    return "rules"


def _load_yolo():
    global _yolo, _init_error
    if _yolo is not None or _init_error:
        return _yolo
    with _lock:
        if _yolo is not None or _init_error:
            return _yolo
        try:
            from ultralytics import YOLO

            # yolov8n.pt : nano, pré-entraîné COCO — téléchargé au premier appel.
            _yolo = YOLO("yolov8n.pt")
        except Exception as error:  # noqa: BLE001
            _init_error = f"yolo:{error}"
            _yolo = None
        return _yolo


def _load_ocr():
    global _ocr, _init_error
    if _ocr is not None or _init_error:
        return _ocr
    with _lock:
        if _ocr is not None or _init_error:
            return _ocr
        try:
            import easyocr

            # FR + EN couvrent chiffres/latin des plaques et cartes marocaines.
            _ocr = easyocr.Reader(["fr", "en"], gpu=False, verbose=False)
        except Exception as error:  # noqa: BLE001
            _init_error = f"ocr:{error}"
            _ocr = None
        return _ocr


def _to_numpy(image: Image.Image) -> np.ndarray:
    rgb = image.convert("RGB")
    # Limiter la taille pour garder YOLO/OCR rapides en démo.
    max_side = 960
    width, height = rgb.size
    scale = min(1.0, max_side / max(width, height))
    if scale < 1.0:
        rgb = rgb.resize((max(1, int(width * scale)), max(1, int(height * scale))), Image.Resampling.BILINEAR)
    return np.asarray(rgb)


def detect_vehicle(image: Image.Image) -> dict[str, Any]:
    """Retourne {found, label, confidence, boxes}."""
    model = _load_yolo()
    if model is None:
        return {"found": False, "label": None, "confidence": 0.0, "error": _init_error}

    array = _to_numpy(image)
    results = model.predict(array, verbose=False, conf=VEHICLE_CONFIDENCE)
    best_label = None
    best_conf = 0.0
    boxes = 0
    names = results[0].names if results else {}
    for result in results:
        if result.boxes is None:
            continue
        for box in result.boxes:
            cls_id = int(box.cls.item())
            conf = float(box.conf.item())
            if cls_id not in VEHICLE_CLASS_IDS:
                continue
            boxes += 1
            if conf > best_conf:
                best_conf = conf
                best_label = names.get(cls_id, str(cls_id))
    return {"found": boxes > 0, "label": best_label, "confidence": round(best_conf, 3), "boxes": boxes}


def read_text(image: Image.Image) -> list[tuple[str, float]]:
    """Liste (texte, confiance) lue par EasyOCR."""
    reader = _load_ocr()
    if reader is None:
        return []
    array = _to_numpy(image)
    rows = reader.readtext(array, detail=1, paragraph=False)
    out: list[tuple[str, float]] = []
    for row in rows:
        if len(row) < 3:
            continue
        text = str(row[1]).strip()
        conf = float(row[2])
        if text and conf >= OCR_MIN_CONFIDENCE:
            out.append((text, conf))
    return out


def extract_plate_candidates(texts: list[tuple[str, float]]) -> list[str]:
    joined = " ".join(text for text, _ in texts)
    compact_joined = compact_plate(joined)
    found: list[str] = []
    for match in _PLATE_TOKEN.finditer(joined):
        found.append(normalize_plate(match.group(1)))
    for match in _COMPACT_PLATE.finditer(compact_joined):
        found.append(normalize_plate(match.group(1)))
    # Aussi chaque fragment OCR isolé.
    for text, _ in texts:
        token = normalize_plate(text)
        if len(compact_plate(token)) >= 5:
            found.append(token)
    # Dédupliquer en gardant l'ordre.
    return list(dict.fromkeys(f for f in found if f))


def plate_found_in_texts(declared: str, texts: list[tuple[str, float]]) -> bool:
    if not declared:
        return False
    candidates = extract_plate_candidates(texts)
    if any(plates_match(declared, candidate) for candidate in candidates):
        return True
    # Fallback : la plaque compacte apparaît dans tout le texte OCR.
    blob = compact_plate(" ".join(text for text, _ in texts))
    needle = compact_plate(declared)
    return bool(needle) and needle in blob


def brand_found_in_texts(brand: str, texts: list[tuple[str, float]]) -> bool:
    needle = re.sub(r"[^a-z0-9]", "", brand.lower())
    if len(needle) < 3:
        return False
    blob = re.sub(r"[^a-z0-9]", "", " ".join(text for text, _ in texts).lower())
    return needle in blob


def looks_like_document(texts: list[tuple[str, float]], min_chars: int = 18) -> bool:
    total = sum(len(text) for text, _ in texts)
    return total >= min_chars and len(texts) >= 2


def validate_with_local_models(
    front: Image.Image,
    rear: Image.Image,
    card_recto: Image.Image,
    card_verso: Image.Image,
    brand: str,
    model: str,
    plate: str,
) -> dict[str, Any]:
    """Contrôles locaux. Renvoie le même format d'erreurs que la branche OpenAI."""
    if not local_vision_available():
        return {
            "errors": [],
            "warnings": ["offline_warning"],
            "details": {"backend": "unavailable"},
            "source": "rules",
        }

    errors: list[str] = []
    warnings: list[str] = []
    details: dict[str, Any] = {"backend": "yolo+easyocr"}

    front_det = detect_vehicle(front)
    rear_det = detect_vehicle(rear)
    details["front_detection"] = front_det
    details["rear_detection"] = rear_det

    if not front_det.get("found"):
        errors.append("not_a_car")
    if not rear_det.get("found"):
        errors.append("rear_not_a_car")

    rear_texts = read_text(rear)
    recto_texts = read_text(card_recto)
    verso_texts = read_text(card_verso)
    card_texts = recto_texts + verso_texts
    details["rear_ocr"] = [text for text, _ in rear_texts][:12]
    details["card_ocr"] = [text for text, _ in card_texts][:16]

    if plate:
        if not rear_texts:
            # Aucun texte lisible → demander de renvoyer la photo arrière.
            errors.append("plate_unreadable")
        elif not plate_found_in_texts(plate, rear_texts):
            candidates = extract_plate_candidates(rear_texts)
            if candidates:
                errors.append("plate_mismatch")
            else:
                # Texte présent mais plaque non lisible → renvoyer la photo.
                errors.append("plate_unreadable")

        if not looks_like_document(card_texts):
            errors.append("card_unreadable")
        elif not plate_found_in_texts(plate, card_texts):
            candidates = extract_plate_candidates(card_texts)
            if candidates:
                errors.append("plate_card_mismatch")
            else:
                # Carte lue mais immatriculation invisible → renvoyer les photos.
                errors.append("card_plate_unreadable")

    if brand:
        brand_ok = brand_found_in_texts(brand, rear_texts + card_texts) or brand_found_in_texts(
            f"{brand} {model}".strip(), card_texts
        )
        details["brand_matched"] = brand_ok
        if not brand_ok:
            # Pas assez fiable en local pour bloquer : on avertit seulement.
            warnings.append("brand_mismatch")

    errors = list(dict.fromkeys(errors))
    warnings = list(dict.fromkeys(warnings))
    return {
        "errors": errors,
        "warnings": warnings,
        "details": details,
        "source": "local",
    }


@lru_cache(maxsize=1)
def warmup() -> dict[str, str]:
    """Précharge les poids (utile au démarrage du service)."""
    if not local_vision_available():
        return {"status": "missing_deps"}
    _load_yolo()
    _load_ocr()
    if _init_error:
        return {"status": "error", "detail": _init_error}
    return {"status": "ready"}
