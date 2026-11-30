<?php

namespace App\Command;

use App\Data\MoroccanCities;
use App\Entity\Trip;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Exporte les données utiles à l'entraînement du modèle de prix.
 *
 * - cities.csv : les villes et leurs coordonnées (aucune donnée personnelle) ;
 * - real_segments.csv : un tronçon par ligne (ville à ville), avec son prix,
 *   son horaire et ses places réservées. Ni conducteur, ni passager, ni
 *   adresse e-mail : seulement ce dont le modèle a besoin.
 */
#[AsCommand(name: 'app:ml:export', description: 'Exporte les villes et les tronçons réels pour entraîner le modèle de prix.')]
class ExportMlDatasetCommand extends Command
{
    private const SEGMENT_HEADER = [
        'trip_id', 'leg', 'from_city', 'to_city', 'from_lat', 'from_lng', 'to_lat', 'to_lng',
        'depart_at', 'arrive_at', 'duration_min', 'seats_total', 'price_mad', 'booked_seats',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $directory = $this->projectDir.'/ml/data';
        $this
            ->addOption('segments', null, InputOption::VALUE_REQUIRED, 'Fichier des tronçons réels', $directory.'/real_segments.csv')
            ->addOption('cities', null, InputOption::VALUE_REQUIRED, 'Fichier des villes', $directory.'/cities.csv')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $cities = $this->writeCities((string) $input->getOption('cities'));
        $segments = $this->writeSegments((string) $input->getOption('segments'));

        $io->success(sprintf('%d villes et %d tronçons exportés dans ml/data/.', $cities, $segments));

        return Command::SUCCESS;
    }

    private function writeCities(string $path): int
    {
        $handle = $this->open($path);
        $this->put($handle, ['name', 'name_en', 'lat', 'lng']);

        $count = 0;
        foreach (MoroccanCities::all() as [$name, $nameEn, , $latitude, $longitude]) {
            $this->put($handle, [$name, $nameEn, $latitude, $longitude]);
            ++$count;
        }
        fclose($handle);

        return $count;
    }

    private function writeSegments(string $path): int
    {
        $handle = $this->open($path);
        $this->put($handle, self::SEGMENT_HEADER);

        $count = 0;
        /** @var list<Trip> $trips */
        $trips = $this->entityManager->getRepository(Trip::class)->findBy([], ['id' => 'ASC']);

        foreach ($trips as $trip) {
            if ($trip->isCancelled()) {
                continue;
            }

            $stops = $trip->getOrderedStops();
            for ($i = 1, $total = \count($stops); $i < $total; ++$i) {
                $from = $stops[$i - 1];
                $to = $stops[$i];
                if ($to->getPriceFromPrevious() <= 0 || $from->getCity()->getId() === $to->getCity()->getId()) {
                    continue;
                }

                $this->put($handle, [
                    $trip->getId(),
                    $i,
                    $from->getCity()->getName(),
                    $to->getCity()->getName(),
                    $from->getCity()->getLatitude(),
                    $from->getCity()->getLongitude(),
                    $to->getCity()->getLatitude(),
                    $to->getCity()->getLongitude(),
                    $from->getScheduledAt()->format('Y-m-d\TH:i'),
                    $to->getScheduledAt()->format('Y-m-d\TH:i'),
                    intdiv($to->getScheduledAt()->getTimestamp() - $from->getScheduledAt()->getTimestamp(), 60),
                    $trip->getSeatsTotal(),
                    $to->getPriceFromPrevious(),
                    $trip->getSeatsTotal() - $trip->getAvailableSeats($from, $to),
                ]);
                ++$count;
            }
        }
        fclose($handle);

        return $count;
    }

    /**
     * @return resource
     */
    private function open(string $path)
    {
        $directory = \dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Impossible de créer le dossier "%s".', $directory));
        }

        $handle = fopen($path, 'wb');
        if (false === $handle) {
            throw new \RuntimeException(sprintf('Impossible d\'écrire dans "%s".', $path));
        }

        return $handle;
    }

    /**
     * @param resource                        $handle
     * @param list<string|int|float|null> $row
     */
    private function put($handle, array $row): void
    {
        fputcsv($handle, $row, ',', '"', '\\', "\n");
    }
}
