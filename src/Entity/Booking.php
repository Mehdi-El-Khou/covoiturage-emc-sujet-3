<?php

namespace App\Entity;

use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une portion de trajet (étape de montée → étape de descente)
 * pour une ou plusieurs places. Le prix est figé au moment de la réservation.
 */
#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Index(name: 'idx_booking_trip_status', columns: ['trip_id', 'status'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, enumType: BookingStatus::class)]
    private BookingStatus $status = BookingStatus::Confirmed;

    /** Référence du paiement simulé (aucun vrai paiement n'est effectué). */
    #[ORM\Column(length: 32)]
    private string $paymentReference;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** Montant remboursé (simulé) en cas d'annulation, en dirhams. */
    #[ORM\Column(nullable: true)]
    private ?int $refundAmount = null;

    /** @var Collection<int, Review> */
    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'booking')]
    private Collection $reviews;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'bookings')]
        #[ORM\JoinColumn(nullable: false)]
        private Trip $trip,
        #[ORM\ManyToOne(inversedBy: 'bookings')]
        #[ORM\JoinColumn(nullable: false)]
        private User $passenger,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Stop $fromStop,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Stop $toStop,
        #[ORM\Column(type: Types::SMALLINT)]
        private int $seats,
        /** Prix total payé, en dirhams : prix de la portion × nombre de places. */
        #[ORM\Column]
        private int $totalPrice,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->paymentReference = 'RIH-'.strtoupper(bin2hex(random_bytes(5)));
        $this->reviews = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getPassenger(): User
    {
        return $this->passenger;
    }

    public function getFromStop(): Stop
    {
        return $this->fromStop;
    }

    public function getToStop(): Stop
    {
        return $this->toStop;
    }

    public function getSeats(): int
    {
        return $this->seats;
    }

    public function getTotalPrice(): int
    {
        return $this->totalPrice;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function getPaymentReference(): string
    {
        return $this->paymentReference;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getRefundAmount(): ?int
    {
        return $this->refundAmount;
    }

    public function cancel(BookingStatus $status, int $refundAmount, \DateTimeImmutable $now): void
    {
        if (BookingStatus::Confirmed === $status) {
            throw new \InvalidArgumentException('A cancellation status is expected.');
        }

        $this->status = $status;
        $this->refundAmount = $refundAmount;
        $this->cancelledAt = $now;
    }

    /** Le passager a-t-il terminé sa portion (heure de descente passée, ou trajet marqué terminé) ? */
    public function isCompleted(\DateTimeImmutable $now): bool
    {
        if (!$this->isActive() || $this->trip->isCancelled()) {
            return false;
        }

        if ($this->trip->isFinished($now)) {
            return true;
        }

        return $this->toStop->getScheduledAt() <= $now;
    }

    /** Annulation bloquée à partir de l'heure de montée de CE passager (pas du départ global). */
    public function hasStarted(\DateTimeImmutable $now): bool
    {
        return $this->fromStop->getScheduledAt() <= $now;
    }

    /** @return Collection<int, Review> */
    public function getReviews(): Collection
    {
        return $this->reviews;
    }

    public function getReviewBy(User $author): ?Review
    {
        foreach ($this->reviews as $review) {
            if ($review->getAuthor() === $author) {
                return $review;
            }
        }

        return null;
    }
}
