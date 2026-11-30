<?php

namespace App\Service;

/**
 * Vérifie que le numéro de plaque et celui de la carte grise désignent
 * le même véhicule (comparaison normalisée, sans IA).
 */
final class RegistrationMatch
{
    public static function normalize(?string $value): string
    {
        if (null === $value) {
            return '';
        }

        $value = strtoupper(trim($value));
        $value = str_replace(['–', '—', ' '], ['-', '-', ''], $value);
        $value = preg_replace('/[^A-Z0-9\-]/', '', $value) ?? '';

        return $value;
    }

    /** Forme compacte : uniquement lettres et chiffres. */
    public static function compact(?string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', self::normalize($value)) ?? '';
    }

    public static function matches(?string $plate, ?string $registrationCard): bool
    {
        $plateCompact = self::compact($plate);
        $cardCompact = self::compact($registrationCard);

        if ('' === $plateCompact || '' === $cardCompact) {
            return false;
        }

        if ($plateCompact === $cardCompact) {
            return true;
        }

        // La carte grise contient parfois la plaque plus un préfixe / suffixe administratif.
        return str_contains($cardCompact, $plateCompact) || str_contains($plateCompact, $cardCompact);
    }
}
