<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Valide les photos d'un véhicule et de sa carte grise avant enregistrement.
 *
 * Le service IA (Python) vérifie : voiture réelle, cohérence marque, plaque
 * lue sur la photo arrière, et cohérence plaque ↔ carte grise (recto/verso).
 */
class VehicleVisionChecker
{
    /** Premier appel local : téléchargement éventuel des poids YOLO/EasyOCR. */
    private const TIMEOUT_SECONDS = 180;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(ML_SERVICE_URL)%')]
        private readonly string $serviceUrl = '',
    ) {
    }

    public function check(
        UploadedFile $front,
        UploadedFile $rear,
        UploadedFile $cardRecto,
        UploadedFile $cardVerso,
        string $brand,
        string $model,
        string $plate,
    ): VehicleVisionResult {
        // Mode strict : sans service IA, aucune photo n'est acceptée sans contrôle.
        if ('' === trim($this->serviceUrl)) {
            return VehicleVisionResult::reject(['vehicle.ai.service_unavailable'], 'offline');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->serviceUrl, '/').'/validate-vehicle', [
                'json' => [
                    'brand' => $brand,
                    'model' => $model,
                    'plate' => $plate,
                    'front' => $this->encode($front),
                    'rear' => $this->encode($rear),
                    'card_recto' => $this->encode($cardRecto),
                    'card_verso' => $this->encode($cardVerso),
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS + 5,
            ]);
            $data = $response->toArray();
        } catch (\Throwable $e) {
            $this->logger->warning('Validation visuelle du véhicule indisponible.', ['reason' => $e->getMessage()]);

            return VehicleVisionResult::reject(['vehicle.ai.service_unavailable'], 'offline');
        }

        $errors = $this->mapCodes($data['errors'] ?? []);
        $warnings = $this->mapCodes($data['warnings'] ?? []);
        $source = \is_string($data['source'] ?? null) ? $data['source'] : 'model';

        if (!empty($errors) || false === ($data['accepted'] ?? false)) {
            return VehicleVisionResult::reject(
                $errors ?: ['vehicle.ai.rejected'],
                $source,
                $warnings
            );
        }

        // Le service a répondu sans modèle IA (repli « rules ») : refus strict.
        if ('rules' === $source) {
            return VehicleVisionResult::reject(['vehicle.ai.service_unavailable'], $source, $warnings);
        }

        return VehicleVisionResult::ok($source, $warnings);
    }

    /**
     * @return array{mime: string, data: string}
     */
    private function encode(UploadedFile $file): array
    {
        $contents = file_get_contents($file->getPathname());
        if (false === $contents) {
            throw new \RuntimeException('Unable to read uploaded image.');
        }

        return [
            'mime' => $file->getMimeType() ?: 'image/jpeg',
            'data' => base64_encode($contents),
        ];
    }

    /**
     * @param mixed $codes
     *
     * @return list<string>
     */
    private function mapCodes(mixed $codes): array
    {
        if (!\is_array($codes)) {
            return [];
        }

        $allowed = [
            'not_a_car', 'brand_mismatch', 'plate_mismatch', 'rear_not_a_car',
            'front_unreadable', 'rear_unreadable', 'rejected', 'offline_warning',
            'card_unreadable', 'plate_card_mismatch',
            'plate_unreadable', 'card_plate_unreadable', 'service_unavailable',
        ];
        $mapped = [];
        foreach ($codes as $code) {
            if (!\is_string($code) || !\in_array($code, $allowed, true)) {
                continue;
            }
            $mapped[] = 'vehicle.ai.'.$code;
        }

        return array_values(array_unique($mapped));
    }
}
