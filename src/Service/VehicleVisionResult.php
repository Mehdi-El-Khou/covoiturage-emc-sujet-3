<?php

namespace App\Service;

/**
 * Verdict de l'IA sur les photos d'un véhicule.
 */
final readonly class VehicleVisionResult
{
    /**
     * @param list<string> $errors   clés de traduction (ex. vehicle.ai.not_a_car)
     * @param list<string> $warnings clés de traduction (alertes non bloquantes)
     */
    public function __construct(
        public bool $accepted,
        public array $errors = [],
        public array $warnings = [],
        public string $source = 'rules',
    ) {
    }

    public static function ok(string $source = 'rules', array $warnings = []): self
    {
        return new self(true, [], $warnings, $source);
    }

    /** @param list<string> $errors */
    public static function reject(array $errors, string $source = 'rules', array $warnings = []): self
    {
        return new self(false, $errors, $warnings, $source);
    }
}
