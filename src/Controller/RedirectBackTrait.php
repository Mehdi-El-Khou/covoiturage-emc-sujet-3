<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

trait RedirectBackTrait
{
    /**
     * Revient à la page précédente, uniquement si elle appartient à ce site
     * (on ne redirige jamais vers une adresse externe fournie par le navigateur).
     */
    private function redirectBack(Request $request, string $fallbackRoute = 'app_home'): RedirectResponse
    {
        $referer = (string) $request->headers->get('referer', '');
        $base = $request->getSchemeAndHttpHost().'/';

        if ('' !== $referer && str_starts_with($referer, $base)) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute($fallbackRoute);
    }
}
