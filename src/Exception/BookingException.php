<?php

namespace App\Exception;

/**
 * Refus d'une opération par une règle métier. Le message est une clé de
 * traduction, affichée à l'utilisateur dans sa langue.
 */
final class BookingException extends \DomainException
{
    /** @param array<string, string|int> $parameters */
    public function __construct(
        public readonly string $messageKey,
        public readonly array $parameters = [],
    ) {
        parent::__construct($messageKey);
    }
}
