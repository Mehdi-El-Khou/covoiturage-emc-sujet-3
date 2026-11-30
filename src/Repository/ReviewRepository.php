<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /**
     * Note moyenne et nombre d'avis reçus.
     *
     * @return array{average: float|null, count: int}
     */
    public function getRatingSummary(User $target): array
    {
        $row = $this->createQueryBuilder('r')
            ->select('AVG(r.rating) AS average', 'COUNT(r.id) AS total')
            ->andWhere('r.target = :target')
            ->setParameter('target', $target)
            ->getQuery()
            ->getSingleResult();

        $count = (int) $row['total'];

        return [
            'average' => $count > 0 ? round((float) $row['average'], 1) : null,
            'count' => $count,
        ];
    }

    /**
     * Notes moyennes d'un ensemble d'utilisateurs, en une seule requête.
     *
     * @param list<User> $targets
     *
     * @return array<int, array{average: float, count: int}> indexé par identifiant d'utilisateur
     */
    public function getRatingSummaries(array $targets): array
    {
        if ([] === $targets) {
            return [];
        }

        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.target) AS targetId', 'AVG(r.rating) AS average', 'COUNT(r.id) AS total')
            ->andWhere('r.target IN (:targets)')
            ->setParameter('targets', $targets)
            ->groupBy('r.target')
            ->getQuery()
            ->getArrayResult();

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[(int) $row['targetId']] = [
                'average' => round((float) $row['average'], 1),
                'count' => (int) $row['total'],
            ];
        }

        return $summaries;
    }

    /** @return list<Review> */
    public function findLatestForTarget(User $target, int $limit = 20): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('a')
            ->innerJoin('r.author', 'a')
            ->andWhere('r.target = :target')
            ->setParameter('target', $target)
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
