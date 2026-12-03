# Couche ML — prix conseillé

Quand un conducteur publie un trajet, la plateforme lui propose un **prix par place** pour chaque tronçon, avec une fourchette (« entre 90 et 105 MAD »). Il peut l'appliquer d'un clic, l'ignorer ou saisir son propre prix : **la suggestion n'est jamais imposée**.

## Ce que fait le modèle

| | |
|---|---|
| Question | Combien vaut une place sur ce tronçon, à cette heure ? |
| Modèle | Random Forest Regressor (scikit-learn), 150 arbres |
| Variables | distance routière estimée, heure et jour de départ, nombre de places, ville d'origine / d'arrivée = grande ville ou non (`features.py`) |
| Cible | prix par place d'un tronçon, en MAD |
| Sortie | prix arrondi à 5 MAD + fourchette (quantiles 10 % / 90 % des erreurs mesurées sur le jeu mis de côté) |

## D'où viennent les données — en toute transparence

La plateforme est neuve : elle n'a **pas d'historique réel**. Le modèle est donc entraîné sur :

1. **un jeu d'amorçage simulé** (8 000 tronçons) fabriqué par `generate_data.py` à partir d'hypothèses écrites noir sur blanc (≈ 3 MAD + 0,31 MAD/km, majoration aux heures de pointe, le week-end et sur les grands axes, bruit de ±5 %), calibrées sur les ordres de grandeur du covoiturage marocain ;
2. **les tronçons de la base** exportés par `php bin/console app:ml:export`, qui comptent **3 fois plus** que les simulés. Aujourd'hui ce sont les trajets de démonstration ; plus la plateforme sera utilisée, plus ils pèseront.

Aucun site concurrent n'est « scrapé ». L'export ne contient ni conducteur, ni passager, ni e-mail.

## Résultats (`models/metrics.json`)

| | Erreur moyenne (MAE) | Lecture |
|---|---|---|
| Jeu simulé mis de côté (1 600 tronçons) | Random Forest **7,4 MAD** · repère « 0,33 MAD/km » 13,5 MAD | Le plancher est 5,9 MAD (bruit + arrondi) : le modèle s'en approche. |
| Tronçons de la base (29, jamais vus au réglage) | Random Forest **6,4 MAD** · repère 7,6 MAD | Petit échantillon : indicatif seulement. |

À lire avec recul :

- Sur le jeu simulé, le résultat prouve que le modèle **retrouve les règles qu'on lui a données**, pas qu'il connaît le marché. La vraie validation viendra des prix réels.
- La distance explique ~98 % des prédictions. L'heure et le jour jouent peu parce que, dans les hypothèses de simulation, leur effet est limité à quelques pour cent.
- Symfony envoie désormais `road_km` depuis OSRM (niveau 4). Sans OSRM, repli ligne droite × 1,25.

## Utilisation

```bash
pip install -r ml/requirements.txt

php bin/console app:ml:export       # villes + tronçons de la base -> ml/data/
python ml/train.py                  # entraîne, mesure, enregistre ml/models/ (≈ 30 s)
python ml/serve.py                  # service sur http://127.0.0.1:5001
python -m unittest discover -s ml/tests
```

`start-server.bat` lance le service tout seul si le modèle existe.

## Comment Symfony l'utilise

```
formulaire "publier un trajet"  ->  GET /driver/price-suggestion
                                       |
                                  PriceSuggester ---- POST /suggest ---> ml/serve.py (modèle)
                                       |                                       |
                                       +<---- si éteint, trop lent ou incohérent ----+
                                       |
                                  estimation au kilomètre (0,33 MAD/km)
```

- Délai maximal d'attente : 1,5 s. Après un échec, le modèle n'est plus appelé pendant 30 s.
- Une réponse incohérente (prix négatif, fourchette inversée…) est ignorée.
- Variable d'environnement `ML_SERVICE_URL` (vide = IA désactivée ; c'est le cas dans les tests).
- Le service n'a pas d'authentification : il n'écoute que sur `127.0.0.1`.

## Fichiers

| Fichier | Rôle |
|---|---|
| `features.py` | variables partagées entre entraînement et service (évite tout décalage) |
| `generate_data.py` | jeu d'amorçage simulé et ses hypothèses |
| `train.py` | entraînement, comparaison au repère, mesures, sauvegarde |
| `serve.py` | service HTTP (`/health`, `/suggest`) |
| `data/cities.csv` | villes et coordonnées |
| `models/metrics.json` | mesures du dernier entraînement |
| `tests/` | tests unitaires Python |

Le modèle (`*.joblib`) et `data/real_segments.csv` ne sont pas versionnés : `train.py` et `app:ml:export` les régénèrent.

## Validation visuelle des véhicules (2ᵉ modèle)

Quand un conducteur ajoute un véhicule (photos **avant** + **arrière**, carte grise recto/verso) :

| Priorité | Backend | Rôle |
|---|---|---|
| 1 | `OPENAI_API_KEY` (optionnel) | GPT-4o-mini : voiture, marque, plaque, carte grise |
| 2 | **YOLOv8n + EasyOCR** (local) + **détecteur de plaques fine-tuné** | détection véhicule (COCO), plaque localisée puis lue par OCR, texte carte grise |
| 3 | Règles | image lisible, pas un scan blanc |

```bash
pip install -r ml/requirements.txt   # ultralytics + easyocr (+ torch CPU)
python ml/serve.py                   # /health → "vision": "local"
```

Au premier lancement, YOLOv8n (`yolov8n.pt`) et les poids EasyOCR se téléchargent seuls.  
Variable `EMC_VISION_BACKEND=auto|local|openai|rules` pour forcer un mode.

Sans OpenAI, le 2ᵉ modèle local vérifie déjà : vraie voiture (avant/arrière), plaque lue vs saisie, texte carte grise vs plaque. La marque n’est qu’un **avertissement** en local (OCR), pas un refus dur.

### Fine-tuning du détecteur de plaques marocaines

YOLOv8n (COCO) trouve la voiture mais n'a pas de classe « plaque ». On le **fine-tune** sur le jeu public
[Moroccan Vehicle Registration Plates](https://www.kaggle.com/datasets/elmehditaf96/moroccan-vehicle-registration-plates)
(1 596 photos, boîtes de plaques, licence CC0) : même architecture, poids de départ `yolov8n.pt`, entraînement continué sur une classe `plate`.

```bash
python ml/finetune/prepare_dataset.py              # télécharge + découpe 80/10/10 (train/val/test)
python ml/finetune/train_plates.py --epochs 30 --imgsz 512   # GPU auto, sinon CPU (~2,5 min/époque)
```

Sorties : `ml/models/plate_detector.pt` (poids, versionnés, ~6 Mo) et `ml/models/plate_metrics.json` (précision, rappel, mAP50 sur val et test).
À l'exécution, `vision_local.py` charge ces poids s'ils existent : la plaque est détectée sur la photo arrière,
recadrée et agrandie, puis lue par EasyOCR (sinon, repli sur l'OCR de l'image entière). Le jeu de données et les `runs/` restent locaux (ignorés par Git).

## Pistes

- **Distance et durée réelles** via OSRM (niveau 4) ; entraîner sur `road_km` au lieu de l'estimation.
- **Réentraîner** régulièrement avec les vrais tronçons (la colonne `booked_seats` de l'export permettrait aussi d'apprendre quels prix se remplissent).
- **Score de fiabilité** des conducteurs : volontairement reporté, il faut d'abord assez de réservations et d'avis réels.
- **Fine-tuning d'EasyOCR** sur des plaques marocaines recadrées (le détecteur est fait ; la lecture reste générique).
