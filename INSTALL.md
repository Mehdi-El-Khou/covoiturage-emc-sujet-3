# Installation — Covoiturage EMC

## Prérequis

- Docker Desktop (recommandé pour le rendu), **ou**
- PHP 8.2+, Composer, MySQL 8 / MariaDB, et éventuellement Python 3.11+ (ML)

---

## Option A — Docker (une commande)

Prérequis : **Docker Desktop démarré**.

```bash
docker compose up --build -d
```

Puis ouvrir : **http://127.0.0.1:8080**

Au démarrage, le conteneur :

1. attend MySQL ;
2. exécute les migrations ;
3. charge les fixtures de démonstration (une seule fois) ;
4. démarre Apache.

MySQL est aussi exposé sur le port **3307** (utilisateur `app` / `app`).

Arrêt :

```bash
docker compose down
```

---

## Option B — Local (XAMPP / MySQL)

1. Démarrer MySQL.
2. Copier `.env.example` → `.env.local` et régler `DATABASE_URL` + `APP_SECRET`.
3. Installer et préparer :

```bash
composer install
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:fixtures:load --no-interaction
php bin/console asset-map:compile
```

4. Lancer :

```bash
php -S 127.0.0.1:8000 -t public bin/dev-router.php
```

Ou double-clic sur `start-server.bat`.

Ouvrir : **http://127.0.0.1:8000**

### Service ML (facultatif)

```bash
pip install -r ml/requirements.txt
php bin/console app:ml:export
python ml/train.py
python ml/serve.py
```

Sans ce service, le prix conseillé utilise la distance OSRM (ou une estimation) × tarif au km.

### Géocodage Nominatim (facultatif)

```bash
php bin/console app:geo:refresh-cities          # aperçu
php bin/console app:geo:refresh-cities --apply  # écrit en base
```

Respecte la politique Nominatim (User-Agent, cache, ~1 req/s).

---

## Comptes de démonstration

Mot de passe commun : `demo1234`

| E-mail | Rôle |
|--------|------|
| `passager@demo.ma` | Passager |
| `conducteur@demo.ma` | Conducteur |

---

## Dépannage

| Problème | Piste |
|----------|--------|
| CSS / JS 404 en local | Utiliser `bin/dev-router.php` et `asset-map:compile` |
| Page login / templates figés | `php bin/console cache:clear` (surtout si `APP_DEBUG=0`) |
| Docker build échoue | Vérifier Docker Desktop démarré ; `docker compose build --no-cache` |
| OSRM / Nominatim lents | Repli automatique sur estimation ; résultats mis en cache |
| Vision photos lente | Premier appel télécharge YOLO/EasyOCR ; patience ~1–2 min |
