<?php

namespace App\Tests\Service;

use App\Service\NominatimClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NominatimClientTest extends TestCase
{
    public function testItGeocodesACity(): void
    {
        $body = json_encode([[
            'lat' => '30.4278',
            'lon' => '-9.5981',
            'display_name' => 'Agadir, Morocco',
        ]]);

        $client = new NominatimClient(
            new MockHttpClient(new MockResponse($body)),
            new ArrayAdapter(),
            new NullLogger(),
            'https://nominatim.openstreetmap.org',
        );

        $hit = $client->geocode('Agadir, Morocco');

        self::assertNotNull($hit);
        self::assertEqualsWithDelta(30.4278, $hit['lat'], 0.0001);
        self::assertEqualsWithDelta(-9.5981, $hit['lng'], 0.0001);
    }

    public function testItCachesTheResult(): void
    {
        $calls = 0;
        $http = new MockHttpClient(static function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse(json_encode([[
                'lat' => '31.63',
                'lon' => '-7.98',
                'display_name' => 'Marrakech',
            ]]));
        });

        $client = new NominatimClient($http, new ArrayAdapter(), new NullLogger(), 'https://nominatim.openstreetmap.org');

        $client->geocode('Marrakech, Morocco');
        $client->geocode('Marrakech, Morocco');

        self::assertSame(1, $calls);
    }
}
