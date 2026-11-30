<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /**
     * Occupation des places par les réservations actives, lue directement en base.
     * Utilisée au moment de réserver, après verrouillage du trajet, pour ne jamais
     * décider à partir de données en mémoire périmées.
     *
     * @return list<array{from: int, to: int, seats: int}>
     */
    public function findOccupations(Trip $trip): array
    {
        $rows = $this->createQueryBuilder('b')
            ->select('fs.position AS fromPosition', 'ts.position AS toPosition', 'b.seats AS seats')
            ->innerJoin('b.fromStop', 'fs')
            ->innerJoin('b.toStop', 'ts')
            ->andWhere('b.trip = :trip')
            ->andWhere('b.status = :status')
            ->setParameter('trip', $trip)
            ->setParameter('status', BookingStatus::Confirmed)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'from' => (int) $row['fromPosition'],
            'to' => (int) $row['toPosition'],
            'seats' => (int) $row['seats'],
        ], $rows);
    }

    /**
     * Réservations d'un passager, de la montée la plus récente à la plus ancienne.
     *
     * @return list<Booking>
     */
    public function findByPassenger(User $passenger): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('t', 'fs', 'ts')
            ->innerJoin('b.trip', 't')
            ->innerJoin('b.fromStop', 'fs')
            ->innerJoin('b.toStop', 'ts')
            ->andWhere('b.passenger = :passenger')
            ->setParameter('passenger', $passenger)
            ->orderBy('fs.scheduledAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Nombre de portions effectuées par un passager (réservation maintenue, descente passée). */
    public function countCompletedByPassenger(User $passenger, \DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->innerJoin('b.toStop', 'ts')
            ->andWhere('b.passenger = :passenger')
            ->andWhere('b.status = :status')
            ->andWhere('ts.scheduledAt <= :now')
            ->setParameter('passenger', $passenger)
            ->setParameter('status', BookingStatus::Confirmed)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
