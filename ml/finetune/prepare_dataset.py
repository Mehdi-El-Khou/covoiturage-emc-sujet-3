"""Étape 1 — prépare le jeu Kaggle « Moroccan Vehicle Registration Plates » pour YOLO.

Source : https://www.kaggle.com/datasets/elmehditaf96/moroccan-vehicle-registration-plates
(1 596 photos de voitures marocaines + boîtes de plaques au format YOLO, licence CC0).

Usage (depuis la racine du projet) :
    python ml/finetune/prepare_dataset.py            # télécharge si besoin, découpe 80/10/10

Sortie : ml/data/plates/{images,labels}/{train,val,test}/ + ml/data/plates/data.yaml
Les données restent locales (ignorées par Git).
"""

from __future__ import annotations

import argparse
import random
import shutil
import subprocess
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
KAGGLE_DIR = ROOT / "ml" / "data" / "plates_kaggle"
RAW_DIR = KAGGLE_DIR / "raw"
ZIP_PATH = KAGGLE_DIR / "moroccan-plates.zip"
OUT_DIR = ROOT / "ml" / "data" / "plates"
DATASET_URL = "https://www.kaggle.com/api/v1/datasets/download/elmehditaf96/moroccan-vehicle-registration-plates"
IMAGE_SUFFIXES = {".jpg", ".jpeg", ".png"}


def download_and_extract() -> None:
    if RAW_DIR.is_dir() and any(RAW_DIR.rglob("*.jpg")):
        return
    KAGGLE_DIR.mkdir(parents=True, exist_ok=True)
    if not ZIP_PATH.is_file():
        print("Téléchargement du jeu Kaggle (~400 Mo)…")
        subprocess.run(["curl", "-sS", "-L", "-o", str(ZIP_PATH), DATASET_URL], check=True)
    print("Extraction…")
    with zipfile.ZipFile(ZIP_PATH) as archive:
        archive.extractall(RAW_DIR)


def valid_label(path: Path) -> list[str] | None:
    """Retourne les lignes YOLO valides (classe 0, coordonnées normalisées) ou None."""
    lines: list[str] = []
    for raw in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        parts = raw.split()
        if len(parts) != 5:
            continue
        try:
            cls = int(float(parts[0]))
            x, y, w, h = (float(v) for v in parts[1:])
        except ValueError:
            continue
        if cls != 0 or not (0 < w <= 1 and 0 < h <= 1 and 0 <= x <= 1 and 0 <= y <= 1):
            continue
        lines.append(f"0 {x:.6f} {y:.6f} {w:.6f} {h:.6f}")
    return lines or None


def collect_pairs() -> list[tuple[Path, list[str]]]:
    pairs: list[tuple[Path, list[str]]] = []
    skipped = 0
    for image in sorted(p for p in RAW_DIR.rglob("*") if p.suffix.lower() in IMAGE_SUFFIXES):
        label = image.with_suffix(".txt")
        lines = valid_label(label) if label.is_file() else None
        if lines is None:
            skipped += 1
            continue
        pairs.append((image, lines))
    print(f"{len(pairs)} images annotées retenues, {skipped} ignorées (sans boîte valide)")
    return pairs


def write_split(pairs: list[tuple[Path, list[str]]], split: str) -> None:
    images_dir = OUT_DIR / "images" / split
    labels_dir = OUT_DIR / "labels" / split
    images_dir.mkdir(parents=True, exist_ok=True)
    labels_dir.mkdir(parents=True, exist_ok=True)
    for image, lines in pairs:
        shutil.copy2(image, images_dir / image.name)
        (labels_dir / f"{image.stem}.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--val", type=float, default=0.1)
    parser.add_argument("--test", type=float, default=0.1)
    args = parser.parse_args()

    download_and_extract()
    pairs = collect_pairs()
    if not pairs:
        raise SystemExit("Aucune image annotée trouvée.")

    random.Random(args.seed).shuffle(pairs)
    n_val = int(len(pairs) * args.val)
    n_test = int(len(pairs) * args.test)
    splits = {
        "val": pairs[:n_val],
        "test": pairs[n_val : n_val + n_test],
        "train": pairs[n_val + n_test :],
    }

    if OUT_DIR.exists():
        shutil.rmtree(OUT_DIR)
    for name, items in splits.items():
        write_split(items, name)
        print(f"  {name:5s}: {len(items)} images")

    (OUT_DIR / "data.yaml").write_text(
        f"path: {OUT_DIR.as_posix()}\ntrain: images/train\nval: images/val\ntest: images/test\n"
        "names:\n  0: plate\n",
        encoding="utf-8",
    )
    print(f"data.yaml écrit : {OUT_DIR / 'data.yaml'}")


if __name__ == "__main__":
    main()
