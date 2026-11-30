<?php

namespace App\Command;

use App\Repository\CityRepository;
use App\Service\NominatimClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Recalcule les coordonnées des villes via Nominatim (démonstration niveau 4).
 * Par défaut : dry-run (affiche seulement). --apply pour écrire en base.
 */
#[AsCommand(name: 'app:geo:refresh-cities', description: 'Géocode les villes via Nominatim (OpenStreetMap).')]
final class RefreshCityCoordinatesCommand extends Command
{
    public function __construct(
        private readonly CityRepository $cities,
        private readonly NominatimClient $nominatim,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Écrire les nouvelles coordonnées en base');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $io->title('Nominatim — géocodage des villes');

        $updated = 0;
        foreach ($this->cities->findBy([], ['name' => 'ASC']) as $city) {
            $hit = $this->nominatim->geocode($city->getName().', Morocco');
            if (null === $hit) {
                $io->warning(sprintf('%s : introuvable', $city->getName()));
                continue;
            }

            $io->writeln(sprintf(
                '%s : %.5f, %.5f → %.5f, %.5f (%s)',
                $city->getName(),
                $city->getLatitude(),
                $city->getLongitude(),
                $hit['lat'],
                $hit['lng'],
                $hit['display_name'],
            ));

            if ($apply) {
                $city->setCoordinates($hit['lat'], $hit['lng']);
                ++$updated;
            }
        }

        if ($apply) {
            $this->em->flush();
            $io->success(sprintf('%d ville(s) mises à jour.', $updated));
        } else {
            $io->note('Dry-run. Relancez avec --apply pour enregistrer.');
        }

        return Command::SUCCESS;
    }
}
