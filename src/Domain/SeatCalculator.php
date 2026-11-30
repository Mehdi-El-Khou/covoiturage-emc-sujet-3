<?php

namespace App\Domain;

/**
 * Calcul des places libres par segment.
 *
 * Un trajet à N étapes compte N - 1 segments ; le segment i relie l'étape i à
 * l'étape i + 1. Une réservation de l'étape `from` à l'étape `to` occupe les
 * segments from, from + 1, …, to - 1 et seulement ceux-là.
 *
 * Conséquence : deux passagers peuvent utiliser la même place l'un après
 * l'autre (Agadir → Essaouira, puis Essaouira → Marrakech) sans qu'il y ait
 * de surréservation.
 *
 * Classe sans dépendance, volontairement testable sans base de données.
 */
final class SeatCalculator
{
    /**
     * @param iterable<array{from: int, to: int, seats: int}> $occupations
     *
     * @return list<int> nombre de places occupées sur chaque segment
     */
    public static function takenPerSegment(int $stopCount, iterable $occupations): array
    {
        $segmentCount = max(0, $stopCount - 1);
        $taken = array_fill(0, $segmentCount, 0);

        foreach ($occupations as $occupation) {
            $from = max(0, $occupation['from']);
            $to = min($segmentCount, $occupation['to']);

            for ($segment = $from; $segment < $to; ++$segment) {
                $taken[$segment] += $occupation['seats'];
            }
        }

        return array_values($taken);
    }

    /**
     * @param iterable<array{from: int, to: int, seats: int}> $occupations
     *
     * @return list<int> nombre de places libres sur chaque segment (jamais négatif)
     */
    public static function availablePerSegment(int $seatsTotal, int $stopCount, iterable $occupations): array
    {
        return array_map(
            static fn (int $taken): int => max(0, $seatsTotal - $taken),
            self::takenPerSegment($stopCount, $occupations),
        );
    }

    /**
     * Places réservables de l'étape `from` à l'étape `to` : c'est le segment le
     * plus chargé de la portion qui limite.
     *
     * @param iterable<array{from: int, to: int, seats: int}> $occupations
     */
    public static function available(int $seatsTotal, int $stopCount, iterable $occupations, int $from, int $to): int
    {
        if ($from < 0 || $to <= $from || $to > $stopCount - 1) {
            throw new \InvalidArgumentException(sprintf('Invalid portion %d → %d for a trip with %d stops.', $from, $to, $stopCount));
        }

        $perSegment = self::availablePerSegment($seatsTotal, $stopCount, $occupations);

        return min(\array_slice($perSegment, $from, $to - $from));
    }
}
