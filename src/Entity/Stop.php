<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Étape d'un trajet : une ville, une heure de passage, et le prix par place
 * du tronçon qui y mène depuis l'étape précédente.
 *
 * Deux étapes consécutives forment un « segment ». Le segment n° i relie
 * l'étape de position i à celle de position i + 1.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_stop_trip_position', columns: ['trip_id', 'position'])]
class Stop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Trip $trip = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'stop.city.required')]
    private ?City $city = null;

    /** Rang de l'étape dans le trajet, à partir de 0. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $position = 0;

    #[ORM\Column]
    #[Assert\NotNull(message: 'stop.time.required')]
    private ?\DateTimeImmutable $scheduledAt = null;

    /** Prix par place, en dirhams, du segment précédent → cette étape (0 pour le départ). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(2000)]
    private ?int $priceFromPrevious = 0;

    public function __construct(?City $city = null, ?\DateTimeImmutable $scheduledAt = null, int $priceFromPrevious = 0)
    {
        $this->city = $city;
        $this->scheduledAt = $scheduledAt;
        $this->priceFromPrevious = $priceFromPrevious;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): ?Trip
    {
        return $this->trip;
    }

    public function setTrip(?Trip $trip): static
    {
        $this->trip = $trip;

        return $this;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getScheduledAt(): ?\DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(?\DateTimeImmutable $scheduledAt): static
    {
        $this->scheduledAt = $scheduledAt;

        return $this;
    }

    public function getPriceFromPrevious(): ?int
    {
        return $this->priceFromPrevious;
    }

    public function setPriceFromPrevious(?int $priceFromPrevious): static
    {
        $this->priceFromPrevious = $priceFromPrevious;

        return $this;
    }
}
