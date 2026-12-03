<?php

namespace App\Tests\Service;

use App\Service\VehicleVisionChecker;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Mode strict : un véhicule n'est accepté que si l'IA a réellement contrôlé ses photos.
 */
final class VehicleVisionCheckerTest extends TestCase
{
    private string $photo;

    protected function setUp(): void
    {
        $this->photo = (string) tempnam(sys_get_temp_dir(), 'veh');
        file_put_contents($this->photo, 'fake-jpeg-bytes');
    }

    protected function tearDown(): void
    {
        @unlink($this->photo);
    }

    private function file(): UploadedFile
    {
        return new UploadedFile($this->photo, 'photo.jpg', 'image/jpeg', null, true);
    }

    private function check(VehicleVisionChecker $checker): \App\Service\VehicleVisionResult
    {
        return $checker->check($this->file(), $this->file(), $this->file(), $this->file(), 'Dacia', 'Logan', '48213-A-33');
    }

    public function testWithoutServiceUrlTheVehicleIsRejected(): void
    {
        $result = $this->check(new VehicleVisionChecker(new MockHttpClient(), new NullLogger(), ''));

        self::assertFalse($result->accepted);
        self::assertSame(['vehicle.ai.service_unavailable'], $result->errors);
    }

    public function testWhenTheServiceIsUnreachableTheVehicleIsRejected(): void
    {
        $client = new MockHttpClient(static fn () => throw new TransportException('connection refused'));
        $result = $this->check(new VehicleVisionChecker($client, new NullLogger(), 'http://127.0.0.1:5001'));

        self::assertFalse($result->accepted);
        self::assertSame(['vehicle.ai.service_unavailable'], $result->errors);
    }

    public function testWhenTheServiceAnswersWithoutAiTheVehicleIsRejected(): void
    {
        $client = new MockHttpClient(static fn () => new MockResponse((string) json_encode([
            'accepted' => true, 'errors' => [], 'warnings' => ['offline_warning'], 'source' => 'rules',
        ])));
        $result = $this->check(new VehicleVisionChecker($client, new NullLogger(), 'http://127.0.0.1:5001'));

        self::assertFalse($result->accepted);
        self::assertSame(['vehicle.ai.service_unavailable'], $result->errors);
    }

    public function testWhenTheAiAcceptsTheVehicleIsAccepted(): void
    {
        $client = new MockHttpClient(static fn () => new MockResponse((string) json_encode([
            'accepted' => true, 'errors' => [], 'warnings' => [], 'source' => 'local',
        ])));
        $result = $this->check(new VehicleVisionChecker($client, new NullLogger(), 'http://127.0.0.1:5001'));

        self::assertTrue($result->accepted);
        self::assertSame([], $result->errors);
    }

    public function testWhenTheAiRejectsTheErrorIsTranslated(): void
    {
        $client = new MockHttpClient(static fn () => new MockResponse((string) json_encode([
            'accepted' => false, 'errors' => ['not_a_car'], 'warnings' => [], 'source' => 'local',
        ])));
        $result = $this->check(new VehicleVisionChecker($client, new NullLogger(), 'http://127.0.0.1:5001'));

        self::assertFalse($result->accepted);
        self::assertSame(['vehicle.ai.not_a_car'], $result->errors);
    }
}
