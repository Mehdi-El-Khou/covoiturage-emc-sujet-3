<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Mode d'affichage choisi par l'utilisateur : passager ou conducteur.
 * C'est une préférence d'interface (stockée en session), pas un droit d'accès :
 * un même compte peut réserver et publier des trajets.
 */
final class ModeContext
{
    public const PASSENGER = 'passenger';
    public const DRIVER = 'driver';

    private const SESSION_KEY = '_app_mode';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function get(): string
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request || !$request->hasSession()) {
            return self::PASSENGER;
        }

        $mode = $request->getSession()->get(self::SESSION_KEY, self::PASSENGER);

        return self::DRIVER === $mode ? self::DRIVER : self::PASSENGER;
    }

    public function set(string $mode): void
    {
        $this->requestStack->getSession()->set(
            self::SESSION_KEY,
            self::DRIVER === $mode ? self::DRIVER : self::PASSENGER,
        );
    }

    public function isDriver(): bool
    {
        return self::DRIVER === $this->get();
    }
}
