<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;

/**
 * Lecture tolérante des paramètres d'URL : une valeur vide ou invalide vaut
 * « non renseigné » au lieu de provoquer une erreur 400.
 */
trait QueryParamTrait
{
    private function intParam(Request $request, string $key): ?int
    {
        $value = $request->query->all()[$key] ?? null;

        return \is_string($value) && ctype_digit($value) && \strlen($value) < 10 ? (int) $value : null;
    }

    private function dateParam(Request $request, string $key): ?\DateTimeImmutable
    {
        $value = $request->query->all()[$key] ?? null;
        if (!\is_string($value) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
