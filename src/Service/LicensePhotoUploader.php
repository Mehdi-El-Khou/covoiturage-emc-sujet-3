<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Photos recto / verso du permis → public/uploads/licenses. */
final class LicensePhotoUploader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/licenses')]
        private readonly string $targetDirectory,
    ) {
    }

    public function uploadRecto(UploadedFile $file, User $user): void
    {
        $this->replace($file, $user, 'recto');
    }

    public function uploadVerso(UploadedFile $file, User $user): void
    {
        $this->replace($file, $user, 'verso');
    }

    public function remove(User $user): void
    {
        $this->deleteFile($user->getLicensePhotoRecto());
        $this->deleteFile($user->getLicensePhotoVerso());
        $user->setLicensePhotoRecto(null);
        $user->setLicensePhotoVerso(null);
    }

    private function replace(UploadedFile $file, User $user, string $side): void
    {
        $previous = 'recto' === $side ? $user->getLicensePhotoRecto() : $user->getLicensePhotoVerso();
        $this->deleteFile($previous);

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('license-%s-%s.%s', $side, bin2hex(random_bytes(8)), $extension);

        if (!is_dir($this->targetDirectory) && !mkdir($this->targetDirectory, 0775, true) && !is_dir($this->targetDirectory)) {
            throw new FileException(sprintf('Unable to create directory "%s".', $this->targetDirectory));
        }

        $file->move($this->targetDirectory, $filename);

        if ('recto' === $side) {
            $user->setLicensePhotoRecto($filename);
        } else {
            $user->setLicensePhotoVerso($filename);
        }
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
