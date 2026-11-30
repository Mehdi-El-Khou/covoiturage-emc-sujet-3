# Journal des décisions — Covoiturage EMC

## Questions à trancher (sujet 3)

### 1. Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?

**Oui.**

Les places sont un stock **par segment** (tronçon entre deux étapes successives), pas une place « siège numéro 3 pour tout le trajet ».

Exemple : Agadir → Essaouira → Marrakech, 3 places. Un passager réserve Agadir→Essaouira : il occupe 1 place sur le 1er segment seulement. Dès Essaouira, cette place est **revendable** vers Marrakech.

**Pourquoi :** c’est le cœur du besoin client (« ne payer que sa portion ») ; ça maximise le remplissage sans double-vente sur le même tronçon. Couvert par les tests de disponibilité / réservation concurrente.

### 2. Comment se calcule le prix d’une portion de trajet ?

**Somme des prix des tronçons** entre l’étape de montée et l’étape de descente.

Chaque étape (sauf le départ) porte un `priceFromPrevious` = prix **par place** du segment qui y mène. Portion A→C = prix(A→B) + prix(B→C). Total payé = ce montant × nombre de places.

À la publication, le conducteur fixe librement ces prix ; l’UI propose une **suggestion** (distance OSRM + modèle ML, sinon ~0,33 MAD/km).

**Pourquoi :** simple à expliquer, cohérent avec des étapes tarifées, et indépendant d’un « prix global » opaque.

### 3. Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?

**Pas de modification structurelle** (horaires / étapes) une fois le trajet publié avec des réservations.

Le conducteur peut **annuler tout le trajet** → remboursement intégral des passagers actifs.

**Pourquoi :** changer une étape après paiement casserait les portions déjà vendues (prix, places, points de montée). Annulation claire > édition ambiguë. Une édition libre sans réservation pourrait être ajoutée plus tard ; hors périmètre actuel.

### 4. Un passager peut-il réserver plusieurs places en une fois ?

**Oui**, jusqu’à la limite métier (`MAX_SEATS_PER_BOOKING`) et au **minimum** des places libres sur **tous** les segments de sa portion.

**Pourquoi :** familles / binômes voyagent ensemble ; vérifier le goulot d’étranglement sur la portion évite la surréservation locale.

### 5. Qui note qui, et quand ?

**Quand :** uniquement après trajet **effectué** (arrivée confirmée via `finished_at`, ou horaire d’arrivée dépassé).

**Qui :**
- le **passager** note le **conducteur** ;
- le **conducteur** note **chaque passager** de la réservation ;
- **un avis par couple** (auteur → cible) pour une réservation donnée.

**Pourquoi :** évite les notes avant le voyage et les doublons ; les deux rôles ont une voix, ce qui alimente le profil affiché.

---

## Règles métier tranchées (niveaux 2–3)

### Aucune surréservation, même en concurrent

**Décision :** réservation dans une **transaction** Doctrine avec verrou `PESSIMISTIC_WRITE` sur le trajet (`BookingService::book`). Les places libres sont recalculées **par segment** pendant le verrou.

**Pourquoi :** deux clics simultanés ne peuvent pas allouer la même place ; le second échoue proprement.

### Annulation passager ≠ annulation conducteur

**Décision (`RefundPolicy`) :**
- **Passager** : 100 % si ≥ 24 h avant montée, 50 % entre 24 h et 2 h, 0 % ensuite.
- **Conducteur** : annule le trajet entier → **100 %** remboursé à chaque réservation active.

**Pourquoi :** le passager choisit de se désister (barème transparent) ; le conducteur casse le contrat pour tous.

### Avis uniquement après trajet effectué

**Décision :** `Booking::isCompleted` ; `getReviewTarget` refuse tout avis avant. Un auteur ne note qu’**une fois**.

### Compte unique, deux modes

**Décision :** un seul `User` ; bascule Passager / Conducteur dans le menu. Publier un trajet exige un véhicule.

### Produit

Recherche départ / arrivée / date → réservation de portion ; espace conducteur (trajets, passagers, historique) ; profils avec notes et avis.

---

## Journal chronologique

## 2026-03-30 — Compte unique + modes

**Décision :** un utilisateur crée un compte normal. Dans la plateforme, il bascule entre **mode passager** et **mode conducteur**.

**Pourquoi :**
- conforme au sujet (« une même personne peut être les deux ») ;
- inscription plus simple ;
- UX proche des apps de covoiturage réelles.

**Règle associée :** pour publier un trajet, le profil véhicule doit être complété.

## 2026-03-30 — Langues

**Décision :** interface en **français**, **anglais** et **arabe**, avec switcher + RTL pour l’arabe.

## 2026-03-30 — Stack ML (hors barème de base, atout profil AI/DS)

**Décision :** Random Forest pour le prix suggéré, à partir des données internes + features OSRM/Nominatim (pas de scraping illégal de sites concurrents).

## 2026-11-30 — Prix conseillé par Random Forest (couche ML branchée)

**Décision :** le formulaire de publication propose un prix par place pour chaque tronçon (modèle Random Forest, service Python séparé appelé par Symfony). Le conducteur reste libre : la suggestion s'applique d'un clic, et un prix saisi à la main n'est jamais écrasé.

**Données d'entraînement :** la plateforme n'a pas d'historique réel. Le modèle est amorcé avec un **jeu simulé** (hypothèses écrites dans `ml/generate_data.py`, calibrées sur les ordres de grandeur du covoiturage marocain) et complété par les tronçons réels de la base (poids ×3). Nous le disons explicitement dans `ml/README.md` : les bonnes mesures sur le jeu simulé prouvent que le modèle retrouve ses règles, pas qu'il connaît le marché. Pas de scraping de sites concurrents.

**Pourquoi un service séparé et pas du PHP :** scikit-learn est l'outil naturel du Data Science ; le service est minuscule (bibliothèque standard + joblib) et n'écoute qu'en local.

**Robustesse :** la publication d'un trajet ne dépend jamais de l'IA. Si le service est éteint, lent (> 1,5 s) ou renvoie une réponse incohérente, Symfony utilise une estimation au kilomètre (0,33 MAD/km) et le dit à l'utilisateur (« estimation selon la distance »). Un coupe-circuit de 30 s évite de ralentir chaque requête quand le service est arrêté.

**Distance :** OSRM en priorité (niveau 4) ; secours ligne droite × 1,25 si l’API est indisponible.

**Reporté :** le score de fiabilité des conducteurs (trop peu de réservations et d'avis réels pour apprendre quoi que ce soit de sérieux).

## 2026-11-30 — Contrôle IA des photos véhicule + pièces d'identité

**Décision :** un véhicule exige des photos avant/arrière et carte grise recto/verso. Le profil peut porter CNIE et permis (recto/verso).

**Contrôle automatique (chaîne de backends) :**
1. heuristiques (image lisible, pas un scan blanc) ;
2. **2ᵉ modèle local pré-entraîné** — YOLOv8n (détection voiture COCO) + EasyOCR (lecture plaque / texte carte grise), sans cloud ;
3. optionnel : si `OPENAI_API_KEY` est défini, GPT-4o-mini prend le relais (marque fine, jugement document).

**Pourquoi un 2ᵉ modèle local :** le sujet AI/DS demande une vraie couche ML ; dépendre uniquement d’OpenAI fragilise la démo. YOLO + EasyOCR tournent offline, poids téléchargés au premier lancement (`vision: "local"` dans `/health`).

La marque en mode local est un **avertissement** (OCR), pas un refus dur — trop de faux positifs sinon. La publication d’un trajet ne dépend jamais de la vision.

## 2026-11-30 — Départ et arrivée confirmés par le conducteur

**Décision :** le conducteur peut cliquer **Confirmer le départ** puis **Confirmer l’arrivée** sur la fiche trajet (`started_at` / `finished_at`). Sans clic, les horaires des étapes restent la référence (comme avant).

**Pourquoi :** pour la démo et le parcours métier (avis), on ne peut pas attendre passivement l’horloge. Après l’arrivée confirmée, les avis croisés passager ↔ conducteur s’ouvrent immédiatement. Commande de smoke : `php bin/console app:demo:lifecycle`.

## 2026-11-30 — Niveau 4 : Nominatim + OSRM

**Décision :**
- **OSRM** (`router.project-osrm.org`) calcule la distance routière et le tracé GeoJSON pour le prix suggéré et la carte Leaflet.
- **Nominatim** géocode les villes (`app:geo:refresh-cities`) ; les fixtures embarquent déjà des coordonnées pour démarrer hors-ligne.
- Cache Symfony + User-Agent explicite ; repli estimation si l’API échoue — la publication ne bloque jamais.

## 2026-11-30 — Niveau 5 : Docker

**Décision :** `docker compose up --build` lance MySQL 8 + Apache/PHP 8.2, migrations et fixtures au premier démarrage. Guide : `INSTALL.md`.
