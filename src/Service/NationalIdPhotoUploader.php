<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Photos recto / verso de la carte nationale → public/uploads/ids. */
final class NationalIdPhotoUploader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/ids')]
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
        $this->deleteFile($user->getNationalIdRecto());
        $this->deleteFile($user->getNationalIdVerso());
        $user->setNationalIdRecto(null);
        $user->setNationalIdVerso(null);
    }

    private function replace(UploadedFile $file, User $user, string $side): void
    {
        $previous = 'recto' === $side ? $user->getNationalIdRecto() : $user->getNationalIdVerso();
        $this->deleteFile($previous);

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('cnie-%s-%s.%s', $side, bin2hex(random_bytes(8)), $extension);

        if (!is_dir($this->targetDirectory) && !mkdir($this->targetDirectory, 0775, true) && !is_dir($this->targetDirectory)) {
            throw new FileException(sprintf('Unable to create directory "%s".', $this->targetDirectory));
        }

        $file->move($this->targetDirectory, $filename);

        if ('recto' === $side) {
            $user->setNationalIdRecto($filename);
        } else {
            $user->setNationalIdVerso($filename);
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
