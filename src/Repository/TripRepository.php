<?php

namespace App\Repository;

use App\Entity\City;
use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\TripStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Trip>
 */
class TripRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trip::class);
    }

    /**
     * Trajets publiés qui passent par `from` puis par `to` (dans cet ordre), triés
     * par heure de montée. Une ville absente signifie « départ » / « terminus ».
     *
     * @return list<Trip>
     */
    public function search(?City $from, ?City $to, \DateTimeImmutable $boardingFrom, ?\DateTimeImmutable $boardingBefore = null, int $limit = 60): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.stops', 'a')
            ->innerJoin('t.stops', 'b')
            ->andWhere('t.status = :status')
            ->andWhere('a.position < b.position')
            ->andWhere('a.scheduledAt >= :boardingFrom')
            ->setParameter('status', TripStatus::Published)
            ->setParameter('boardingFrom', $boardingFrom)
            ->orderBy('a.scheduledAt', 'ASC')
            ->setMaxResults($limit);

        if (null !== $from) {
            $qb->andWhere('a.city = :from')->setParameter('from', $from);
        } else {
            $qb->andWhere('a.position = 0');
        }

        if (null !== $to) {
            $qb->andWhere('b.city = :to')->setParameter('to', $to);
        } else {
            $qb->andWhere('b.position = (SELECT MAX(z.position) FROM '.Stop::class.' z WHERE z.trip = t)');
        }

        if (null !== $boardingBefore) {
            $qb->andWhere('a.scheduledAt < :boardingBefore')->setParameter('boardingBefore', $boardingBefore);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Trajets d'un conducteur, du plus récent départ au plus ancien.
     *
     * @return list<Trip>
     */
    public function findByDriver(User $driver): array
    {
        return $this->createQueryBuilder('t')
            ->innerJoin('t.stops', 'd', 'WITH', 'd.position = 0')
            ->andWhere('t.driver = :driver')
            ->setParameter('driver', $driver)
            ->orderBy('d.scheduledAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countByVehicle(Vehicle $vehicle): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Nombre de trajets effectués (non annulés, arrivée passée) par un conducteur. */
    public function countFinishedByDriver(User $driver, \DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.driver = :driver')
            ->andWhere('t.status = :status')
            ->andWhere('(SELECT MAX(s.scheduledAt) FROM '.Stop::class.' s WHERE s.trip = t) <= :now')
            ->setParameter('driver', $driver)
            ->setParameter('status', TripStatus::Published)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Nombre total de trajets effectués sur la plateforme (non annulés, arrivée passée). */
    public function countCompleted(\DateTimeImmutable $now): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.status = :status')
            ->andWhere('(SELECT MAX(s.scheduledAt) FROM '.Stop::class.' s WHERE s.trip = t) <= :now')
            ->setParameter('status', TripStatus::Published)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countCancelledByDriver(User $driver): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.driver = :driver')
            ->andWhere('t.status = :status')
            ->setParameter('driver', $driver)
            ->setParameter('status', TripStatus::Cancelled)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
