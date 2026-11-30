<?php

namespace App\Controller;

use App\Service\ModeContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ModeController extends AbstractController
{
    #[Route('/mode/{mode}', name: 'app_mode_switch', requirements: ['mode' => 'passenger|driver'], methods: ['GET'])]
    public function switch(string $mode, ModeContext $modeContext): Response
    {
        $modeContext->set($mode);

        // Chaque mode a sa page d'accueil : le tableau de bord conducteur ou la recherche de trajets.
        return $this->redirectToRoute(ModeContext::DRIVER === $mode ? 'app_driver_dashboard' : 'app_trip_search');
    }
}
