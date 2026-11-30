# Covoiturage EMC

Sujet 3 du PFE Challenge Education Media Company — plateforme de covoiturage régional (villes marocaines, trajets à étapes).

## Ce qui fonctionne

- Comptes uniques (mode passager / conducteur), recherche, réservation par portion, annulation, avis après trajet
- Places justes par segment, pas de surréservation, fixtures réalistes
- Carte Leaflet avec **tracé routier OSRM** ; prix suggéré basé sur la **distance OSRM** (+ ML Random Forest optionnel)
- Géocodage **Nominatim** (`app:geo:refresh-cities`)
- Vision locale des photos véhicule (YOLO + EasyOCR)
- Interface **FR / EN / AR** (RTL)
- **Docker** prêt à l’emploi + `INSTALL.md`

## Ce qui reste / limites

- Back-office admin générique non fourni (gestion via l’espace conducteur / fixtures)
- APIs OSRM/Nominatim publiques : usage raisonnable + cache ; repli estimation si hors-ligne
- Le modèle de prix ML s’entraîne surtout sur données simulées (voir `ml/README.md`)

## Stack

- Symfony **7.4** + PHP **8.2+**
- MySQL **8** (MariaDB XAMPP OK en local)
- Twig + AssetMapper + Stimulus + Turbo
- Nominatim + OSRM (niveau 4)
- Couche ML optionnelle dans `ml/`

## Lancer rapidement

### Docker (recommandé pour le rendu)

```bash
docker compose up --build -d
```

→ http://127.0.0.1:8080 — détails dans [`INSTALL.md`](INSTALL.md)

### Local

```bash
composer install
# .env.local avec DATABASE_URL (voir .env.example)
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --no-interaction
php bin/console asset-map:compile
php -S 127.0.0.1:8000 -t public bin/dev-router.php
```

## Comptes de démonstration

Mot de passe : `demo1234`

| E-mail | Rôle |
|--------|------|
| `passager@demo.ma` | Passager |
| `conducteur@demo.ma` | Conducteur |

## Niveaux du challenge

| Niveau | Statut |
|--------|--------|
| 1 Modéliser | Fait |
| 2 Règles + tests | Fait |
| 3 Produit | Fait |
| 4 API externe (Nominatim + OSRM) | Fait |
| 5 Docker + INSTALL.md | Fait |

## Documentation

- [`INSTALL.md`](INSTALL.md) — installation pas à pas
- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — décisions et questions à trancher
- [`ml/README.md`](ml/README.md) — couche Machine Learning

## Tests

```bash
php bin/phpunit
python -m unittest discover -s ml/tests
```
