<?php

namespace App\DataFixtures;

use App\Data\MoroccanCities;
use App\Domain\RefundPolicy;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Review;
use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration : villes marocaines, conducteurs, passagers,
 * trajets à étapes (à venir, effectués, annulés), réservations et avis.
 *
 * Les dates sont calculées par rapport au jour du chargement, pour que la
 * démonstration reste valable quel que soit le jour où on la lance.
 *
 * Tous les comptes ont le mot de passe « demo1234 ».
 */
class AppFixtures extends Fixture
{
    // Mot de passe public des comptes de démonstration (jeu de données fictif, jamais utilisé en production).
    public const DEMO_PASSWORD = 'demo1234'; // NOSONAR
    public const DRIVER_EMAIL = 'conducteur@demo.ma';
    public const PASSENGER_EMAIL = 'passager@demo.ma';

    private ObjectManager $manager;
    private \DateTimeImmutable $today;

    /** @var array<string, City> */
    private array $cities = [];

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Vehicle> */
    private array $vehicles = [];

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        $this->today = (new \DateTimeImmutable('today'));

        $this->loadCities();
        $this->loadUsers();
        $this->loadUpcomingTrips();
        $this->loadPastTrips();

        $manager->flush();
    }

    private function loadCities(): void
    {
        foreach (MoroccanCities::all() as [$name, $nameEn, $nameAr, $latitude, $longitude]) {
            $city = new City($name, $nameEn, $nameAr, $latitude, $longitude);
            $this->manager->persist($city);
            $this->cities[$name] = $city;
        }
    }

    private function loadUsers(): void
    {
        $people = [
            // clé, e-mail, prénom, nom, téléphone, présentation, véhicule [marque, modèle, couleur, immatriculation, places]
            ['karim', self::DRIVER_EMAIL, 'Karim', 'Bennani', '+212 6 61 20 30 40', 'Je fais Agadir – Marrakech presque chaque semaine pour le travail. Ponctuel, conduite tranquille, musique au choix des passagers.', ['Dacia', 'Logan', 'Gris', '48213-A-33', 4]],
            ['salma', self::PASSENGER_EMAIL, 'Salma', 'El Idrissi', '+212 6 62 11 22 33', 'Étudiante à Agadir, je rentre souvent à Marrakech le week-end.', null],
            ['youssef', 'youssef.amrani@demo.ma', 'Youssef', 'Amrani', '+212 6 63 45 67 89', 'Commercial sur l\'axe Marrakech – Casablanca – Rabat. Départs à l\'heure, pause café à mi-chemin.', ['Renault', 'Clio', 'Blanc', '71940-B-26', 4]],
            ['fatima', 'fatima.tazi@demo.ma', 'Fatima Zahra', 'Tazi', '+212 6 64 98 76 54', 'Enseignante à Taroudant, je descends à Agadir plusieurs fois par mois.', ['Peugeot', '208', 'Rouge', '15873-A-33', 4]],
            ['omar', 'omar.chraibi@demo.ma', 'Omar', 'Chraibi', '+212 6 65 13 57 91', 'Ingénieur à Casablanca, famille à Fès. Grand coffre, bagages bienvenus.', ['Dacia', 'Duster', 'Noir', '90321-D-6', 4]],
            ['nadia', 'nadia.berrada@demo.ma', 'Nadia', 'Berrada', '+212 6 66 24 68 02', 'J\'aime rouler tôt le matin. Voiture non-fumeur.', ['Hyundai', 'i20', 'Bleu', '33607-A-33', 4]],
            ['hamza', 'hamza.ouazzani@demo.ma', 'Hamza', 'Ouazzani', '+212 6 67 36 92 58', 'Tanger – Casablanca deux fois par mois.', ['Volkswagen', 'Golf', 'Gris', '60482-A-40', 4]],
            ['imane', 'imane.lahlou@demo.ma', 'Imane', 'Lahlou', '+212 6 68 47 03 69', 'Photographe, souvent sur la route d\'Essaouira.', ['Toyota', 'Yaris', 'Blanc', '27915-B-26', 3]],
            ['anas', 'anas.kettani@demo.ma', 'Anas', 'Kettani', '+212 6 69 58 14 70', null, null],
            ['sara', 'sara.benjelloun@demo.ma', 'Sara', 'Benjelloun', '+212 6 70 69 25 81', 'Je voyage léger et j\'arrive toujours en avance au point de rendez-vous.', null],
            ['rachid', 'rachid.fassi@demo.ma', 'Rachid', 'Fassi', '+212 6 71 70 36 92', null, null],
            ['leila', 'leila.mansouri@demo.ma', 'Leila', 'Mansouri', '+212 6 72 81 47 03', null, null],
        ];

        $joined = $this->today->modify('-200 days');

        foreach ($people as $index => [$key, $email, $firstName, $lastName, $phone, $bio, $car]) {
            $user = (new User())
                ->setEmail($email)
                ->setFirstName($firstName)
                ->setLastName($lastName)
                ->setPhone($phone)
                ->setBio($bio)
                ->setCreatedAt($joined->modify('+'.($index * 9).' days'));
            $user->setPassword($this->passwordHasher->hashPassword($user, self::DEMO_PASSWORD));

            $this->manager->persist($user);
            $this->users[$key] = $user;

            if (null !== $car) {
                [$brand, $model, $color, $plate, $seats] = $car;
                $vehicle = (new Vehicle())
                    ->setOwner($user)
                    ->setBrand($brand)
                    ->setModel($model)
                    ->setColor($color)
                    ->setPlate($plate)
                    ->setSeats($seats);

                $this->manager->persist($vehicle);
                $this->vehicles[$key] = $vehicle;
            }
        }
    }

    private function loadUpcomingTrips(): void
    {
        // Le trajet « vitrine » : une même place sert à deux passagers sur deux portions.
        $trip = $this->trip('karim', 3, 1, [['Agadir', '08:00', 0], ['Essaouira', '10:45', 70], ['Marrakech', '13:30', 80]],
            'Rendez-vous devant la gare routière d\'Agadir. Un bagage cabine par personne.');
        $this->book($trip, 'salma', 0, 1, 1);
        $this->book($trip, 'anas', 1, 2, 1);

        $trip = $this->trip('youssef', 3, 1, [['Marrakech', '07:00', 0], ['Casablanca', '09:45', 90], ['Rabat', '11:00', 40]],
            'Départ de Guéliz. Pause de dix minutes sur l\'aire de Settat.');
        $this->book($trip, 'sara', 0, 2, 2);

        $this->trip('fatima', 4, 2, [['Agadir', '14:00', 0], ['Taroudant', '15:20', 30]]);

        $trip = $this->trip('omar', 3, 2, [['Casablanca', '16:00', 0], ['Rabat', '17:15', 40], ['Meknès', '19:00', 60], ['Fès', '20:00', 30]],
            'Grand coffre : valises acceptées.');
        $this->book($trip, 'rachid', 0, 1, 1);
        $this->book($trip, 'leila', 1, 3, 2);

        $this->trip('nadia', 3, 2, [['Casablanca', '18:00', 0], ['El Jadida', '19:20', 35], ['Safi', '21:30', 60]]);

        $trip = $this->trip('nadia', 4, 3, [['Agadir', '06:30', 0], ['Chichaoua', '09:15', 80], ['Marrakech', '10:15', 30], ['Casablanca', '13:15', 90]],
            'Départ matinal, voiture non-fumeur.');
        $this->book($trip, 'salma', 2, 3, 1);

        // Une réservation annulée par le passager, plus de 24 h avant : remboursée à 100 %.
        $trip = $this->trip('hamza', 3, 3, [['Tanger', '09:00', 0], ['Rabat', '12:00', 90], ['Casablanca', '13:15', 40]]);
        $booking = $this->book($trip, 'salma', 0, 2, 1);
        $cancelledAt = $this->today->modify('-1 day')->setTime(18, 30);
        $booking->cancel(
            BookingStatus::CancelledByPassenger,
            RefundPolicy::passengerRefundAmount($booking->getTotalPrice(), $booking->getFromStop()->getScheduledAt(), $cancelledAt),
            $cancelledAt,
        );

        // Un trajet complet : il n'apparaît plus dans les résultats de recherche.
        $trip = $this->trip('imane', 2, 4, [['Marrakech', '15:00', 0], ['Essaouira', '17:45', 70]]);
        $this->book($trip, 'anas', 0, 1, 2);

        $this->trip('youssef', 3, 4, [['Marrakech', '08:00', 0], ['Ouarzazate', '12:00', 90]],
            'Route du Tichka : prévoir un vêtement chaud.');
        $this->trip('karim', 3, 5, [['Agadir', '07:00', 0], ['Tiznit', '08:30', 35]]);
        $this->trip('karim', 3, 6, [['Marrakech', '17:00', 0], ['Essaouira', '19:45', 70], ['Agadir', '22:30', 70]]);
        $this->trip('omar', 3, 7, [['Fès', '08:00', 0], ['Meknès', '09:00', 30], ['Rabat', '10:45', 60], ['Casablanca', '12:00', 40]]);
    }

    private function loadPastTrips(): void
    {
        // Trajet effectué, avis échangés dans les deux sens.
        $trip = $this->trip('karim', 3, -10, [['Agadir', '08:00', 0], ['Essaouira', '10:45', 70], ['Marrakech', '13:30', 80]]);
        $booking = $this->book($trip, 'salma', 0, 2, 1);
        $this->review($booking, 'salma', 'karim', 5, 'Conduite prudente et départ à l\'heure. Je recommande.');
        $this->review($booking, 'karim', 'salma', 5, 'Passagère ponctuelle et très agréable.');
        $booking = $this->book($trip, 'anas', 0, 1, 1);
        $this->review($booking, 'anas', 'karim', 4, 'Très bon trajet, voiture confortable.');

        // Le compte passager de démonstration peut encore laisser son avis sur ce trajet.
        $trip = $this->trip('youssef', 3, -7, [['Marrakech', '07:00', 0], ['Casablanca', '09:45', 90]]);
        $this->book($trip, 'salma', 0, 1, 1);
        $booking = $this->book($trip, 'sara', 0, 1, 1);
        $this->review($booking, 'sara', 'youssef', 5, 'Ponctuel et sympathique, pause café appréciée.');

        $trip = $this->trip('fatima', 4, -5, [['Agadir', '14:00', 0], ['Taroudant', '15:20', 30]]);
        $booking = $this->book($trip, 'rachid', 0, 1, 1);
        $this->review($booking, 'rachid', 'fatima', 5, 'Trajet parfait, merci !');

        // Le compte conducteur de démonstration peut encore noter cette passagère.
        $trip = $this->trip('karim', 3, -3, [['Agadir', '07:00', 0], ['Tiznit', '08:30', 35]]);
        $booking = $this->book($trip, 'leila', 0, 1, 2);
        $this->review($booking, 'leila', 'karim', 4, 'Bonne ambiance. Départ avec dix minutes de retard.');

        $trip = $this->trip('omar', 3, -14, [['Casablanca', '16:00', 0], ['Rabat', '17:15', 40]]);
        $booking = $this->book($trip, 'salma', 0, 1, 1);
        $this->review($booking, 'salma', 'omar', 4, 'Voiture spacieuse, conducteur agréable.');
        $this->review($booking, 'omar', 'salma', 5, null);

        // Trajet annulé par le conducteur : la réservation est remboursée intégralement.
        $trip = $this->trip('hamza', 3, -4, [['Tanger', '09:00', 0], ['Rabat', '12:00', 90]]);
        $booking = $this->book($trip, 'sara', 0, 1, 1);
        $cancelledAt = $trip->getDepartureAt()->modify('-2 days');
        $booking->cancel(
            BookingStatus::CancelledByDriver,
            RefundPolicy::driverCancellationRefundAmount($booking->getTotalPrice()),
            $cancelledAt,
        );
        $trip->cancel($cancelledAt);
    }

    /**
     * @param list<array{0: string, 1: string, 2: int}> $stops ville, heure (HH:MM), prix depuis l'étape précédente
     */
    private function trip(string $driverKey, int $seats, int $dayOffset, array $stops, ?string $description = null): Trip
    {
        $day = $this->today->modify(sprintf('%+d days', $dayOffset));

        $trip = (new Trip())
            ->setDriver($this->users[$driverKey])
            ->setVehicle($this->vehicles[$driverKey])
            ->setSeatsTotal($seats)
            ->setDescription($description)
            ->setCreatedAt($day->modify('-6 days')->setTime(20, 15));

        foreach ($stops as [$cityName, $time, $price]) {
            [$hour, $minute] = array_map('intval', explode(':', $time));
            $trip->addStop(new Stop($this->cities[$cityName], $day->setTime($hour, $minute), $price));
        }

        $this->manager->persist($trip);

        return $trip;
    }

    /** Réserve `seats` places de l'étape n° `from` à l'étape n° `to`. */
    private function book(Trip $trip, string $passengerKey, int $from, int $to, int $seats): Booking
    {
        $stops = $trip->getOrderedStops();
        $fromStop = $stops[$from];
        $toStop = $stops[$to];

        if ($seats > $trip->getAvailableSeats($fromStop, $toStop)) {
            throw new \LogicException('Fixtures would overbook a trip.');
        }

        $booking = new Booking(
            $trip,
            $this->users[$passengerKey],
            $fromStop,
            $toStop,
            $seats,
            $trip->getPrice($fromStop, $toStop) * $seats,
            $trip->getCreatedAt()->modify('+2 days'),
        );

        $trip->getBookings()->add($booking);
        $this->manager->persist($booking);

        return $booking;
    }

    private function review(Booking $booking, string $authorKey, string $targetKey, int $rating, ?string $comment): void
    {
        $review = (new Review(
            $booking,
            $this->users[$authorKey],
            $this->users[$targetKey],
            $booking->getToStop()->getScheduledAt()->modify('+1 day'),
        ))
            ->setRating($rating)
            ->setComment($comment);

        $booking->getReviews()->add($review);
        $this->manager->persist($review);
    }
}
