<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Enregistre et remplace la photo de profil dans public/uploads/profiles.
 */
final class ProfilePhotoUploader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/profiles')]
        private readonly string $targetDirectory,
    ) {
    }

    public function upload(UploadedFile $file, User $user): void
    {
        $this->remove($user);

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('profile-%s.%s', bin2hex(random_bytes(8)), $extension);

        if (!is_dir($this->targetDirectory) && !mkdir($this->targetDirectory, 0775, true) && !is_dir($this->targetDirectory)) {
            throw new FileException(sprintf('Unable to create directory "%s".', $this->targetDirectory));
        }

        $file->move($this->targetDirectory, $filename);
        $user->setPhoto($filename);
    }

    public function remove(User $user): void
    {
        $photo = $user->getPhoto();
        if (null === $photo || '' === $photo) {
            return;
        }

        $path = $this->targetDirectory.\DIRECTORY_SEPARATOR.$photo;
        if (is_file($path)) {
            @unlink($path);
        }

        $user->setPhoto(null);
    }
}
