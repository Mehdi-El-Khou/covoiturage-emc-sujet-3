<?php

namespace App\Controller;

use App\Repository\TripRepository;
use App\Repository\UserRepository;
use App\Service\MapRouteBuilder;
use App\Service\ModeContext;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * Page vitrine : présentation du service + mini-carte des trajets à venir.
     * Les fonctionnalités (recherche, réservation…) restent après connexion.
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        Request $request,
        ModeContext $modeContext,
        TripRepository $trips,
        MapRouteBuilder $mapRoutes,
        ClockInterface $clock,
        UserRepository $users,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute($modeContext->isDriver() ? 'app_driver_dashboard' : 'app_trip_search');
        }

        $locale = $request->getLocale();
        $loginUrl = $this->generateUrl('app_login');
        $routes = [];

        foreach ($trips->search(null, null, $clock->now(), null, 10) as $trip) {
            $route = $mapRoutes->fromTrip($trip, $locale);
            $route['url'] = $loginUrl;
            $routes[] = $route;
        }

        return $this->render('home/index.html.twig', [
            'map_routes' => $routes,
            'stats' => [
                'trips' => $trips->countCompleted($clock->now()),
                'users' => $users->count([]),
            ],
        ]);
    }
}
