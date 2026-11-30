<?php

namespace App\Command;

use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\CityRepository;
use App\Repository\UserRepository;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Smoke E2E métier : publier → réserver → départ → arrivée → avis croisés.
 */
#[AsCommand(name: 'app:demo:lifecycle', description: 'Parcours complet publier / réserver / départ / avis')]
final class DemoLifecycleCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly CityRepository $cities,
        private readonly BookingService $bookings,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $driver = $this->users->findOneBy(['email' => 'conducteur@demo.ma']);
        $passenger = $this->users->findOneBy(['email' => 'passager@demo.ma']);
        if (!$driver instanceof User || !$passenger instanceof User) {
            $io->error('Comptes démo introuvables.');

            return Command::FAILURE;
        }

        $vehicle = $driver->getVehicles()->first();
        if (false === $vehicle) {
            $io->error('Le conducteur n\'a pas de véhicule.');

            return Command::FAILURE;
        }

        $agadir = $this->cities->findOneBy(['name' => 'Agadir']);
        $tiznit = $this->cities->findOneBy(['name' => 'Tiznit']);
        if (null === $agadir || null === $tiznit) {
            $io->error('Villes Agadir/Tiznit introuvables.');

            return Command::FAILURE;
        }

        $depart = (new \DateTimeImmutable('+2 days'))->setTime(9, 0);
        $arrive = $depart->modify('+2 hours');

        $trip = new Trip();
        $trip->setDriver($driver);
        $trip->setVehicle($vehicle);
        $trip->setSeatsTotal(3);
        $trip->setDescription('Trajet de test E2E automatique.');

        $from = new Stop();
        $from->setCity($agadir);
        $from->setScheduledAt($depart);
        $from->setPriceFromPrevious(0);
        $trip->addStop($from);

        $to = new Stop();
        $to->setCity($tiznit);
        $to->setScheduledAt($arrive);
        $to->setPriceFromPrevious(40);
        $trip->addStop($to);
        $trip->renumberStops();

        $this->em->persist($trip);
        $this->em->flush();
        $io->writeln(sprintf('1. Trajet publié #%d Agadir→Tiznit', $trip->getId()));

        $booking = $this->bookings->book($trip->getId(), $passenger, $from->getId(), $to->getId(), 1);
        $io->writeln(sprintf('2. Réservation #%d confirmée (%d MAD)', $booking->getId(), $booking->getTotalPrice()));

        $this->bookings->startTripByDriver($trip, $driver);
        $io->writeln('3. Départ confirmé par le conducteur');

        if (null !== $this->bookings->getReviewTarget($booking, $passenger)) {
            $io->error('Avis ouverts trop tôt (pendant le trajet).');

            return Command::FAILURE;
        }

        $this->bookings->finishTripByDriver($trip, $driver);
        $io->writeln('4. Arrivée confirmée — avis débloqués');

        $targetDriver = $this->bookings->getReviewTarget($booking, $passenger);
        $targetPassenger = $this->bookings->getReviewTarget($booking, $driver);
        if ($targetDriver !== $driver || $targetPassenger !== $passenger) {
            $io->error('Cibles d\'avis incorrectes.');

            return Command::FAILURE;
        }

        $reviewPassenger = $this->bookings->createReview($booking, $passenger)->setRating(5)->setComment('Super trajet E2E.');
        $this->em->persist($reviewPassenger);
        $this->em->flush();
        $io->writeln('5. Avis passager → conducteur enregistré');

        $this->em->refresh($booking);
        $reviewDriver = $this->bookings->createReview($booking, $driver)->setRating(4)->setComment('Passager agréable.');
        $this->em->persist($reviewDriver);
        $this->em->flush();
        $io->writeln('6. Avis conducteur → passager enregistré');

        $io->success(sprintf('Parcours OK — trip #%d, booking #%d', $trip->getId(), $booking->getId()));

        return Command::SUCCESS;
    }
}
