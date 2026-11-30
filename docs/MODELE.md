# Modèle de données — Covoiturage EMC

## Vue d’ensemble

Un **compte unique** (`User`) peut agir en passager et/ou conducteur. Un conducteur publie un `Trip` avec des `Stop` ordonnés ; chaque portion entre deux étapes a un prix porté par l’étape d’arrivée. Une `Booking` réserve une portion (de stop A à stop B) pour N places. Les `Review` ne s’ouvrent qu’après trajet effectué.

```mermaid
erDiagram
    User ||--o{ Vehicle : owns
    User ||--o{ Trip : drives
    User ||--o{ Booking : books
    User ||--o{ Review : writes
    Vehicle ||--o{ Trip : used_on
    Trip ||--|{ Stop : has
    City ||--o{ Stop : at
    Trip ||--o{ Booking : receives
    Trip ||--o{ Review : about
    Booking }o--|| Stop : from
    Booking }o--|| Stop : to

    User {
        string email UK
        string password
        string firstName
        string lastName
        float ratingAvg
    }
    Vehicle {
        string brand
        string model
        string plate
        string photoFront
        string cardRecto
    }
    City {
        string name UK
        float latitude
        float longitude
    }
    Trip {
        int seatsTotal
        datetime startedAt
        datetime finishedAt
        bool cancelled
    }
    Stop {
        int position
        datetime scheduledAt
        int priceFromPrevious
    }
    Booking {
        int seats
        int pricePaid
        string status
    }
    Review {
        int rating
        string comment
    }
```

## Choix principaux

| Choix | Pourquoi |
|-------|----------|
| Prix sur l’étape d’arrivée | Chaque tronçon a son tarif ; la portion A→C = somme des tronçons |
| Places par segment | Évite la surréservation quand des portions se chevauchent |
| Coordonnées sur `City` | Alimentent OSRM (distance / tracé) et la carte Leaflet |
| `started_at` / `finished_at` | Le conducteur confirme départ/arrivée pour ouvrir les avis |
