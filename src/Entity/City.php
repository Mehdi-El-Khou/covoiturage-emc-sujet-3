<?php

namespace App\Entity;

use App\Repository\CityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ville desservie. Le nom est stocké dans les trois langues de l'interface.
 * Les coordonnées serviront au calcul d'itinéraire (niveau 4).
 */
#[ORM\Entity(repositoryClass: CityRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_city_name', columns: ['name'])]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 80)]
        private string $name,
        #[ORM\Column(length: 80)]
        private string $nameEn,
        #[ORM\Column(length: 80)]
        private string $nameAr,
        #[ORM\Column]
        private float $latitude,
        #[ORM\Column]
        private float $longitude,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Nom français (référence). */
    public function getName(): string
    {
        return $this->name;
    }

    public function getNameEn(): string
    {
        return $this->nameEn;
    }

    public function getNameAr(): string
    {
        return $this->nameAr;
    }

    public function getLabel(string $locale = 'fr'): string
    {
        return match ($locale) {
            'ar' => $this->nameAr,
            'en' => $this->nameEn,
            default => $this->name,
        };
    }

    public function getLatitude(): float
    {
        return $this->latitude;
    }

    public function getLongitude(): float
    {
        return $this->longitude;
    }

    public function setCoordinates(float $latitude, float $longitude): static
    {
        $this->latitude = $latitude;
        $this->longitude = $longitude;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
