<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applique la langue choisie par l'utilisateur (français, anglais ou arabe).
 * Le choix est gardé en session ; à la première visite, on suit la langue du
 * navigateur quand elle fait partie des trois proposées.
 */
final class LocaleSubscriber implements EventSubscriberInterface
{
    public const SUPPORTED = ['fr', 'en', 'ar'];
    public const SESSION_KEY = '_locale';

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $locale = null;

        if ($request->hasPreviousSession()) {
            $locale = $request->getSession()->get(self::SESSION_KEY);
        }

        if (!\is_string($locale) || !\in_array($locale, self::SUPPORTED, true)) {
            $locale = $request->getPreferredLanguage(self::SUPPORTED) ?? 'fr';
        }

        $request->setLocale($locale);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Avant le LocaleListener de Symfony (priorité 16), pour que le traducteur suive.
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
        ];
    }
}
