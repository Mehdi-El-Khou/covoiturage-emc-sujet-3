<?php

namespace App\Controller;

use App\Repository\CityRepository;
use App\Service\PriceSuggester;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Prix conseillé pour un tronçon, utilisé par le formulaire « publier un trajet ».
 * Réservé aux utilisateurs connectés (tout ce qui est sous /driver l'est).
 */
final class PriceSuggestionController extends AbstractController
{
    use QueryParamTrait;

    #[Route('/driver/price-suggestion', name: 'app_driver_price_suggestion', methods: ['GET'])]
    public function __invoke(Request $request, CityRepository $cities, PriceSuggester $suggester): JsonResponse
    {
        $fromId = $this->intParam($request, 'from');
        $toId = $this->intParam($request, 'to');
        $from = null !== $fromId ? $cities->find($fromId) : null;
        $to = null !== $toId ? $cities->find($toId) : null;

        if (null === $from || null === $to || $from === $to) {
            return $this->json(['error' => 'invalid_route'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $departure = $this->departure($request);
        $seats = $this->intParam($request, 'seats') ?? 3;

        $response = $this->json($suggester->suggest($from, $to, $departure, $seats)->toArray());
        $response->setPrivate();

        return $response;
    }

    /** Date et heure de départ (« 2026-12-05T08:00 ») ; à défaut, demain 8 h. */
    private function departure(Request $request): \DateTimeImmutable
    {
        $value = $request->query->all()['time'] ?? null;
        if (\is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
            if (false !== $date && $date->format('Y-m-d\TH:i') === $value) {
                return $date;
            }
        }

        return new \DateTimeImmutable('tomorrow 08:00');
    }
}
