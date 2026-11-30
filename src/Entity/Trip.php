<?php

namespace App\Entity;

use App\Domain\SeatCalculator;
use App\Enum\TripStatus;
use App\Repository\TripRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Trajet publié par un conducteur : une suite ordonnée d'étapes.
 *
 * Il n'y a pas de table « segment » : un segment est simplement l'intervalle
 * entre deux étapes consécutives, et son prix est porté par l'étape d'arrivée.
 * Les places libres se calculent segment par segment (voir SeatCalculator).
 */
#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Index(name: 'idx_trip_status', columns: ['status'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'trips')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $driver = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'trip.vehicle.required')]
    private ?Vehicle $vehicle = null;

    /** Places proposées aux passagers sur ce trajet. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 8)]
    private ?int $seatsTotal = 3;

    #[ORM\Column(length: 20, enumType: TripStatus::class)]
    private TripStatus $status = TripStatus::Published;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 600)]
    private ?string $description = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** Départ confirmé par le conducteur (sinon l'heure de la 1ʳᵉ étape s'applique). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    /** Arrivée confirmée par le conducteur (sinon l'heure de la dernière étape s'applique). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /** @var Collection<int, Stop> */
    #[ORM\OneToMany(targetEntity: Stop::class, mappedBy: 'trip', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Valid]
    private Collection $stops;

    /** @var Collection<int, Booking> */
    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'trip')]
    private Collection $bookings;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->stops = new ArrayCollection();
        $this->bookings = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?User
    {
        return $this->driver;
    }

    public function setDriver(?User $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getSeatsTotal(): ?int
    {
        return $this->seatsTotal;
    }

    public function setSeatsTotal(?int $seatsTotal): static
    {
        $this->seatsTotal = $seatsTotal;

        return $this;
    }

    public function getStatus(): TripStatus
    {
        return $this->status;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    // ----- Étapes -----------------------------------------------------------

    /** @return Collection<int, Stop> */
    public function getStops(): Collection
    {
        return $this->stops;
    }

    public function addStop(Stop $stop): static
    {
        if (!$this->stops->contains($stop)) {
            $stop->setTrip($this);
            $stop->setPosition($this->stops->count());
            $this->stops->add($stop);
        }

        return $this;
    }

    public function removeStop(Stop $stop): static
    {
        $this->stops->removeElement($stop);

        return $this;
    }

    /** Renumérote les étapes de 0 à n-1 dans l'ordre courant de la collection. */
    public function renumberStops(): void
    {
        $position = 0;
        foreach ($this->stops as $stop) {
            $stop->setPosition($position++);
        }
    }

    /** @return list<Stop> étapes triées par position */
    public function getOrderedStops(): array
    {
        $stops = $this->stops->getValues();
        usort($stops, static fn (Stop $a, Stop $b): int => $a->getPosition() <=> $b->getPosition());

        return $stops;
    }

    public function getDepartureStop(): ?Stop
    {
        return $this->getOrderedStops()[0] ?? null;
    }

    public function getArrivalStop(): ?Stop
    {
        $stops = $this->getOrderedStops();

        return [] === $stops ? null : $stops[\count($stops) - 1];
    }

    public function getDepartureAt(): ?\DateTimeImmutable
    {
        return $this->getDepartureStop()?->getScheduledAt();
    }

    public function getArrivalAt(): ?\DateTimeImmutable
    {
        return $this->getArrivalStop()?->getScheduledAt();
    }

    public function getStopById(int $id): ?Stop
    {
        foreach ($this->stops as $stop) {
            if ($stop->getId() === $id) {
                return $stop;
            }
        }

        return null;
    }

    /**
     * Trouve la portion correspondant à une recherche ville de départ → ville d'arrivée.
     * Une ville absente de la recherche vaut « depuis le départ » / « jusqu'au terminus ».
     *
     * @return array{0: Stop, 1: Stop}|null
     */
    public function resolvePortion(?City $from, ?City $to): ?array
    {
        $stops = $this->getOrderedStops();
        if (\count($stops) < 2) {
            return null;
        }

        $fromStop = $stops[0];
        $toStop = $stops[\count($stops) - 1];

        if (null !== $from) {
            $fromStop = null;
            foreach ($stops as $stop) {
                if ($stop->getCity() === $from) {
                    $fromStop = $stop;
                    break;
                }
            }
        }

        if (null !== $to) {
            $toStop = null;
            foreach ($stops as $stop) {
                if ($stop->getCity() === $to) {
                    $toStop = $stop;
                    break;
                }
            }
        }

        if (null === $fromStop || null === $toStop || $fromStop->getPosition() >= $toStop->getPosition()) {
            return null;
        }

        return [$fromStop, $toStop];
    }

    // ----- Prix -------------------------------------------------------------

    /** Prix par place d'une portion : somme des prix des segments parcourus. */
    public function getPrice(Stop $from, Stop $to): int
    {
        $price = 0;
        foreach ($this->stops as $stop) {
            if ($stop->getPosition() > $from->getPosition() && $stop->getPosition() <= $to->getPosition()) {
                $price += (int) $stop->getPriceFromPrevious();
            }
        }

        return $price;
    }

    public function getFullPrice(): int
    {
        $from = $this->getDepartureStop();
        $to = $this->getArrivalStop();

        return null === $from || null === $to ? 0 : $this->getPrice($from, $to);
    }

    // ----- Réservations et places -------------------------------------------

    /** @return Collection<int, Booking> */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }

    /** @return list<Booking> */
    public function getActiveBookings(): array
    {
        return array_values(array_filter(
            $this->bookings->getValues(),
            static fn (Booking $booking): bool => $booking->getStatus()->isActive(),
        ));
    }

    /**
     * Occupation des places par les réservations actives.
     *
     * @return list<array{from: int, to: int, seats: int}>
     */
    public function getOccupations(): array
    {
        return array_map(
            static fn (Booking $booking): array => [
                'from' => $booking->getFromStop()->getPosition(),
                'to' => $booking->getToStop()->getPosition(),
                'seats' => $booking->getSeats(),
            ],
            $this->getActiveBookings(),
        );
    }

    /**
     * Places libres sur chaque segment (index i = étape i → étape i + 1).
     *
     * @return list<int>
     */
    public function getAvailabilityPerSegment(): array
    {
        return SeatCalculator::availablePerSegment(
            (int) $this->seatsTotal,
            $this->stops->count(),
            $this->getOccupations(),
        );
    }

    /** Places réservables sur une portion : le minimum des places libres de ses segments. */
    public function getAvailableSeats(Stop $from, Stop $to): int
    {
        return SeatCalculator::available(
            (int) $this->seatsTotal,
            $this->stops->count(),
            $this->getOccupations(),
            $from->getPosition(),
            $to->getPosition(),
        );
    }

    public function getBookedSeatsCount(): int
    {
        return array_sum(array_map(static fn (Booking $b): int => $b->getSeats(), $this->getActiveBookings()));
    }

    public function getExpectedRevenue(): int
    {
        return array_sum(array_map(static fn (Booking $b): int => $b->getTotalPrice(), $this->getActiveBookings()));
    }

    // ----- Cycle de vie -----------------------------------------------------

    public function isCancelled(): bool
    {
        return TripStatus::Cancelled === $this->status;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function hasDeparted(\DateTimeImmutable $now): bool
    {
        if (null !== $this->startedAt) {
            return true;
        }

        $departure = $this->getDepartureAt();

        return null !== $departure && $departure <= $now;
    }

    /** Un trajet est « effectué » quand le conducteur a confirmé l'arrivée, ou que l'heure d'arrivée est passée. */
    public function isFinished(\DateTimeImmutable $now): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        if (null !== $this->finishedAt) {
            return true;
        }

        $arrival = $this->getArrivalAt();

        return null !== $arrival && $arrival <= $now;
    }

    public function markStarted(\DateTimeImmutable $now): void
    {
        if ($this->isCancelled() || null !== $this->startedAt) {
            return;
        }

        $this->startedAt = $now;
    }

    public function markFinished(\DateTimeImmutable $now): void
    {
        if ($this->isCancelled() || null !== $this->finishedAt) {
            return;
        }

        if (null === $this->startedAt) {
            $this->startedAt = $now;
        }

        $this->finishedAt = $now;
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        $this->status = TripStatus::Cancelled;
        $this->cancelledAt = $now;
    }

    // ----- Validation -------------------------------------------------------

    #[Assert\Callback]
    public function validateItinerary(ExecutionContextInterface $context): void
    {
        $stops = $this->stops->getValues();

        if (\count($stops) < 2) {
            $context->buildViolation('trip.stops.min')->atPath('stops')->addViolation();

            return;
        }

        $seenCities = [];
        $previous = null;

        foreach ($this->stops as $key => $stop) {
            $city = $stop->getCity();
            $time = $stop->getScheduledAt();

            if (null !== $city) {
                $cityKey = spl_object_id($city);
                if (isset($seenCities[$cityKey])) {
                    $context->buildViolation('trip.stops.duplicate_city')
                        ->atPath('stops['.$key.'].city')
                        ->addViolation();
                }
                $seenCities[$cityKey] = true;
            }

            if (null !== $previous) {
                $previousTime = $previous->getScheduledAt();
                if (null !== $time && null !== $previousTime && $time <= $previousTime) {
                    $context->buildViolation('trip.stops.chronology')
                        ->atPath('stops['.$key.'].scheduledAt')
                        ->addViolation();
                }

                if ((int) $stop->getPriceFromPrevious() < 1) {
                    $context->buildViolation('trip.stops.price')
                        ->atPath('stops['.$key.'].priceFromPrevious')
                        ->addViolation();
                }
            }

            $previous = $stop;
        }

        if (null !== $this->vehicle && null !== $this->seatsTotal && $this->seatsTotal > $this->vehicle->getSeats()) {
            $context->buildViolation('trip.seats.exceeds_vehicle')
                ->setParameter('{{ limit }}', (string) $this->vehicle->getSeats())
                ->atPath('seatsTotal')
                ->addViolation();
        }
    }
}
