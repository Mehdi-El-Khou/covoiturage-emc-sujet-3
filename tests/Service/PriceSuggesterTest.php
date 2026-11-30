<?php

namespace App\Tests\Service;

use App\Entity\City;
use App\Service\OsrmClient;
use App\Service\PriceSuggester;
use App\Service\PriceSuggestion;
use App\Service\RoadRouter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PriceSuggesterTest extends TestCase
{
    private City $agadir;
    private City $marrakech;
    private \DateTimeImmutable $departure;

    protected function setUp(): void
    {
        $this->agadir = new City('Agadir', 'Agadir', 'أكادير', 30.4278, -9.5981);
        $this->marrakech = new City('Marrakech', 'Marrakesh', 'مراكش', 31.6295, -7.9811);
        $this->departure = new \DateTimeImmutable('2026-12-05 08:00');
    }

    private function suggester(MockHttpClient $mlClient, string $mlUrl): PriceSuggester
    {
        // OSRM désactivé (URL vide) → distance estimée stable pour les assertions.
        $router = new RoadRouter(new OsrmClient(new MockHttpClient(), new ArrayAdapter(), new NullLogger(), ''));

        return new PriceSuggester($mlClient, new NullLogger(), new ArrayAdapter(), $router, $mlUrl);
    }

    public function testWithoutTheModelServiceItFallsBackToAKilometreEstimate(): void
    {
        $suggester = $this->suggester(new MockHttpClient(), '');

        $suggestion = $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3);

        self::assertSame(PriceSuggestion::SOURCE_ESTIMATE, $suggestion->source);
        self::assertSame(0, $suggestion->price % 5);
        self::assertGreaterThan(60, $suggestion->price);
        self::assertLessThan(120, $suggestion->price);
        self::assertGreaterThanOrEqual($suggestion->price, $suggestion->high);
        self::assertLessThanOrEqual($suggestion->price, $suggestion->low);
    }

    public function testAnUnavailableModelServiceFallsBackToTheEstimate(): void
    {
        $client = new MockHttpClient(static fn () => new MockResponse('', ['error' => 'connection refused']));
        $suggester = $this->suggester($client, 'http://127.0.0.1:5001');

        $suggestion = $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3);

        self::assertSame(PriceSuggestion::SOURCE_ESTIMATE, $suggestion->source);
    }

    public function testAfterAFailureTheModelIsNotCalledAgainForAWhile(): void
    {
        $calls = 0;
        $client = new MockHttpClient(static function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse('', ['error' => 'connection refused']);
        });
        $suggester = $this->suggester($client, 'http://127.0.0.1:5001');

        $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3);
        $second = $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3);

        self::assertSame(1, $calls, 'The second request must skip the unavailable service.');
        self::assertSame(PriceSuggestion::SOURCE_ESTIMATE, $second->source);
    }

    public function testAServerErrorFallsBackToTheEstimate(): void
    {
        $client = new MockHttpClient(new MockResponse('{"error":"boom"}', ['http_code' => 500]));
        $suggester = $this->suggester($client, 'http://127.0.0.1:5001');

        self::assertSame(
            PriceSuggestion::SOURCE_ESTIMATE,
            $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3)->source
        );
    }

    public function testAModelAnswerIsUsedAndTheRequestIsWellFormed(): void
    {
        $captured = null;
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$captured): MockResponse {
            $captured = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'], true)];

            return new MockResponse(json_encode(['price' => 85, 'low' => 80, 'high' => 90, 'source' => 'model']));
        });
        $suggester = $this->suggester($client, 'http://127.0.0.1:5001/');

        $suggestion = $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 9);

        self::assertSame(PriceSuggestion::SOURCE_MODEL, $suggestion->source);
        self::assertSame([85, 80, 90], [$suggestion->price, $suggestion->low, $suggestion->high]);
        self::assertGreaterThan(200, $suggestion->distanceKm);

        self::assertSame('POST', $captured['method']);
        self::assertSame('http://127.0.0.1:5001/suggest', $captured['url']);
        self::assertSame('Agadir', $captured['body']['from']['name']);
        self::assertSame('2026-12-05T08:00', $captured['body']['depart_at']);
        self::assertSame(8, $captured['body']['seats'], 'Seats are clamped to the supported range.');
        self::assertArrayHasKey('road_km', $captured['body']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function incoherentAnswers(): iterable
    {
        yield 'champ manquant' => [['price' => 85]];
        yield 'prix négatif' => [['price' => -5, 'low' => -10, 'high' => 0]];
        yield 'fourchette inversée' => [['price' => 85, 'low' => 90, 'high' => 80]];
        yield 'prix absurde' => [['price' => 99999, 'low' => 99990, 'high' => 99999]];
        yield 'texte' => [['price' => 'abc', 'low' => 'a', 'high' => 'b']];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('incoherentAnswers')]
    public function testAnIncoherentModelAnswerIsIgnored(array $answer): void
    {
        $client = new MockHttpClient(new MockResponse(json_encode($answer)));
        $suggester = $this->suggester($client, 'http://127.0.0.1:5001');

        self::assertSame(
            PriceSuggestion::SOURCE_ESTIMATE,
            $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3)->source
        );
    }

    public function testTheEstimateHasAMinimumPrice(): void
    {
        $suggester = $this->suggester(new MockHttpClient(), '');

        self::assertSame(5, $suggester->estimate(2.0)->price);
    }

    public function testOsrmDistanceIsPreferredWhenAvailable(): void
    {
        $osrmBody = json_encode([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 260_000,
                'duration' => 12_000,
                'geometry' => ['coordinates' => [[-9.6, 30.4], [-8.0, 31.6]]],
            ]],
        ]);
        $osrm = new OsrmClient(
            new MockHttpClient(new MockResponse($osrmBody)),
            new ArrayAdapter(),
            new NullLogger(),
            'https://router.project-osrm.org',
        );
        $suggester = new PriceSuggester(
            new MockHttpClient(),
            new NullLogger(),
            new ArrayAdapter(),
            new RoadRouter($osrm),
            '',
        );

        $suggestion = $suggester->suggest($this->agadir, $this->marrakech, $this->departure, 3);

        self::assertSame(RoadRouter::SOURCE_OSRM, $suggestion->distanceSource);
        self::assertEqualsWithDelta(260.0, $suggestion->distanceKm, 0.1);
    }
}
