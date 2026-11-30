<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // Tous les horaires de la plateforme sont exprimés à l'heure du Maroc.
        date_default_timezone_set('Africa/Casablanca');

        parent::boot();
    }

    /**
     * Cache hors OneDrive : le sync cloud ralentit énormément les lectures/écritures
     * de milliers de petits fichiers Symfony (container, Twig, profiler…).
     */
    public function getCacheDir(): string
    {
        return $this->getLocalVarDir().\DIRECTORY_SEPARATOR.'cache'.\DIRECTORY_SEPARATOR.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getLocalVarDir().\DIRECTORY_SEPARATOR.'log';
    }

    private function getLocalVarDir(): string
    {
        $dir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'covoiturage-emc';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return $this->getProjectDir().\DIRECTORY_SEPARATOR.'var';
        }

        return $dir;
    }
}
