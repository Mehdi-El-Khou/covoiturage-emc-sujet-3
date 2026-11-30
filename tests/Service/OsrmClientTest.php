<?php

namespace App\Tests\Service;

use App\Service\OsrmClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OsrmClientTest extends TestCase
{
    public function testItParsesADrivingRouteAndConvertsGeoJsonToLatLng(): void
    {
        $body = json_encode([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 87_500,
                'duration' => 4_200,
                'geometry' => [
                    'type' => 'LineString',
                    'coordinates' => [[-7.59, 33.57], [-6.84, 34.02]],
                ],
            ]],
        ]);

        $client = new OsrmClient(
            new MockHttpClient(new MockResponse($body)),
            new ArrayAdapter(),
            new NullLogger(),
            'https://router.project-osrm.org',
        );

        $route = $client->driving(33.57, -7.59, 34.02, -6.84);

        self::assertNotNull($route);
        self::assertEqualsWithDelta(87.5, $route['distance_km'], 0.01);
        self::assertSame([[33.57, -7.59], [34.02, -6.84]], $route['geometry']);
    }

    public function testItReturnsNullWhenTheServiceFails(): void
    {
        $client = new OsrmClient(
            new MockHttpClient(static fn () => new MockResponse('', ['error' => 'down'])),
            new ArrayAdapter(),
            new NullLogger(),
            'https://router.project-osrm.org',
        );

        self::assertNull($client->driving(30.4, -9.6, 31.6, -8.0));
    }
}
