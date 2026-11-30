<?php

namespace App\Service;

use App\Entity\Vehicle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Photos véhicule (avant / arrière) et carte grise (recto / verso).
 */
final class VehiclePhotoUploader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/vehicles')]
        private readonly string $targetDirectory,
    ) {
    }

    public function uploadFront(UploadedFile $file, Vehicle $vehicle): void
    {
        $this->replace($file, $vehicle, 'front');
    }

    public function uploadRear(UploadedFile $file, Vehicle $vehicle): void
    {
        $this->replace($file, $vehicle, 'rear');
    }

    public function uploadRegistrationRecto(UploadedFile $file, Vehicle $vehicle): void
    {
        $this->replace($file, $vehicle, 'card-recto');
    }

    public function uploadRegistrationVerso(UploadedFile $file, Vehicle $vehicle): void
    {
        $this->replace($file, $vehicle, 'card-verso');
    }

    public function remove(Vehicle $vehicle): void
    {
        $this->deleteFile($vehicle->getPhotoFront());
        $this->deleteFile($vehicle->getPhotoRear());
        $this->deleteFile($vehicle->getRegistrationCardRecto());
        $this->deleteFile($vehicle->getRegistrationCardVerso());
        $vehicle->setPhotoFront(null);
        $vehicle->setPhotoRear(null);
        $vehicle->setRegistrationCardRecto(null);
        $vehicle->setRegistrationCardVerso(null);
    }

    private function replace(UploadedFile $file, Vehicle $vehicle, string $side): void
    {
        $previous = match ($side) {
            'front' => $vehicle->getPhotoFront(),
            'rear' => $vehicle->getPhotoRear(),
            'card-recto' => $vehicle->getRegistrationCardRecto(),
            'card-verso' => $vehicle->getRegistrationCardVerso(),
            default => null,
        };
        $this->deleteFile($previous);

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('vehicle-%s-%s.%s', $side, bin2hex(random_bytes(8)), $extension);

        if (!is_dir($this->targetDirectory) && !mkdir($this->targetDirectory, 0775, true) && !is_dir($this->targetDirectory)) {
            throw new FileException(sprintf('Unable to create directory "%s".', $this->targetDirectory));
        }

        $file->move($this->targetDirectory, $filename);

        match ($side) {
            'front' => $vehicle->setPhotoFront($filename),
            'rear' => $vehicle->setPhotoRear($filename),
            'card-recto' => $vehicle->setRegistrationCardRecto($filename),
            'card-verso' => $vehicle->setRegistrationCardVerso($filename),
            default => null,
        };
    }

    private function deleteFile(?string $photo): void
    {
        if (null === $photo || '' === $photo) {
            return;
        }

        $path = $this->targetDirectory.\DIRECTORY_SEPARATOR.$photo;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
