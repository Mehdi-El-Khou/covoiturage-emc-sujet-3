<?php

namespace App\Controller;

use App\EventSubscriber\LocaleSubscriber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LocaleController extends AbstractController
{
    use RedirectBackTrait;

    #[Route('/locale/{locale}', name: 'app_locale_switch', requirements: ['locale' => 'fr|en|ar'], methods: ['GET'])]
    public function switch(string $locale, Request $request): Response
    {
        $request->getSession()->set(LocaleSubscriber::SESSION_KEY, $locale);

        return $this->redirectBack($request);
    }
}
