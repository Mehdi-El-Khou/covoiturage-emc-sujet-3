"""Étape 2 — fine-tuning de YOLOv8n pour détecter les plaques marocaines.

Usage (depuis la racine du projet) :
    python ml/finetune/train_plates.py --epochs 50

Point de départ : yolov8n.pt (COCO, pré-entraîné). On continue l'entraînement sur
le jeu de plaques marocaines (classe unique « plate »), puis on évalue sur le jeu de test
et on compare au modèle de base. Sorties :
    ml/models/plate_detector.pt   poids fine-tunés (utilisés par ml/vision_local.py)
    ml/models/plate_metrics.json  précision / rappel / mAP (val + test) et baseline
"""

from __future__ import annotations

import argparse
import json
import shutil
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
DATA_YAML = ROOT / "ml" / "data" / "plates" / "data.yaml"
MODELS_DIR = ROOT / "ml" / "models"
RUNS_DIR = ROOT / "ml" / "runs"
OUT_WEIGHTS = MODELS_DIR / "plate_detector.pt"
OUT_METRICS = MODELS_DIR / "plate_metrics.json"


def metrics_of(result) -> dict[str, float]:
    box = result.box
    return {
        "precision": round(float(box.mp), 4),
        "rappel": round(float(box.mr), 4),
        "map50": round(float(box.map50), 4),
        "map50_95": round(float(box.map), 4),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--epochs", type=int, default=50)
    parser.add_argument("--batch", type=int, default=16)
    parser.add_argument("--imgsz", type=int, default=640)
    parser.add_argument("--base", default="yolov8n.pt")
    parser.add_argument("--device", default=None, help="0 (GPU) ou cpu ; auto par défaut")
    parser.add_argument(
        "--resume",
        action="store_true",
        help="Reprend l'entraînement interrompu depuis ml/runs/plates/weights/last.pt",
    )
    args = parser.parse_args()

    if not DATA_YAML.is_file():
        raise SystemExit("Lancez d'abord : python ml/finetune/prepare_dataset.py")

    from ultralytics import YOLO

    device = args.device
    if device is None:
        import torch

        device = 0 if torch.cuda.is_available() else "cpu"
    print(f"Appareil d'entraînement : {device}")

    if args.resume:
        last = RUNS_DIR / "plates" / "weights" / "last.pt"
        if not last.is_file():
            raise SystemExit(f"Rien à reprendre : {last} introuvable")
        print(f"Reprise depuis {last}")
        YOLO(str(last)).train(resume=True)
    else:
        # YOLOv8n COCO n'a pas de classe « plate » : la tête de détection est réinitialisée (nc=1).
        YOLO(args.base).train(
            data=str(DATA_YAML),
            epochs=args.epochs,
            imgsz=args.imgsz,
            batch=args.batch,
            device=device,
            project=str(RUNS_DIR),
            name="plates",
            exist_ok=True,
            patience=15,
            seed=42,
            workers=2,
            verbose=True,
        )

    best = RUNS_DIR / "plates" / "weights" / "best.pt"
    if not best.is_file():
        raise SystemExit(f"Poids introuvables : {best}")
    MODELS_DIR.mkdir(parents=True, exist_ok=True)
    shutil.copy2(best, OUT_WEIGHTS)

    tuned = YOLO(str(OUT_WEIGHTS))
    report = {
        "base": args.base,
        "epochs_demandes": args.epochs,
        "imgsz": args.imgsz,
        "val": metrics_of(tuned.val(data=str(DATA_YAML), split="val", device=device, verbose=False)),
        "test": metrics_of(tuned.val(data=str(DATA_YAML), split="test", device=device, verbose=False)),
    }
    OUT_METRICS.write_text(json.dumps(report, indent=2, ensure_ascii=False), encoding="utf-8")
    print(json.dumps(report, indent=2, ensure_ascii=False))
    print(f"Poids : {OUT_WEIGHTS}")


if __name__ == "__main__":
    main()
