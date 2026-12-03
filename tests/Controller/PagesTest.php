<?php

namespace App\Tests\Controller;

use App\DataFixtures\AppFixtures;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours des pages avec les données de démonstration (fixtures).
 *
 * Ce que ces tests garantissent :
 *  - la page d'accueil est une vitrine publique, sans aucune fonctionnalité ;
 *  - toutes les fonctionnalités demandent d'être connecté ;
 *  - connexion et inscription fonctionnent ;
 *  - chaque page s'affiche sans erreur en français, en anglais et en arabe,
 *    sans clé de traduction oubliée.
 *
 * Prérequis : base de test migrée et fixtures chargées (voir README).
 */
final class PagesTest extends WebTestCase
{
    /** Le navigateur de test tourne sur « localhost » : c'est l'origine attendue par la protection CSRF. */
    private const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];

    /** Une clé de traduction non traduite ressemble à « booking.error.departed ». */
    private const UNTRANSLATED = '/(?<![\w.\/@-])(?:app|common|nav|mode|footer|date|home|search|trip|booking|review|driver|vehicle|account|profile|auth|form|flash|user|stop)\.[a-z_0-9]+(?:\.[a-z_0-9]+)*/';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function locales(): iterable
    {
        yield 'français' => ['fr', 'ltr'];
        yield 'anglais' => ['en', 'ltr'];
        yield 'arabe' => ['ar', 'rtl'];
    }

    // ----- Visiteur ---------------------------------------------------------

    #[DataProvider('locales')]
    public function testTheLandingPageOnlyPresentsTheService(string $locale, string $direction): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => $locale]);

        self::assertResponseIsSuccessful();
        self::assertSame($locale, $crawler->filter('html')->attr('lang'));
        self::assertSame($direction, $crawler->filter('html')->attr('dir'));

        // Aucune fonctionnalité : ni formulaire de recherche, ni liste de trajets.
        self::assertCount(0, $crawler->filter('main form'), 'The landing page must not contain any form.');
        self::assertCount(0, $crawler->filter('.offer, .search-card'));

        // Mini-carte des trajets à venir (ou message vide) ; la réservation passe par la connexion.
        self::assertSame(
            1,
            $crawler->filter('[data-controller="morocco-map"]')->count() + $crawler->filter('.hero-map-empty')->count(),
            'The landing page shows either the mini map or its empty state.'
        );
        self::assertCount(3, $crawler->filter('#features .about-values li'));
        self::assertCount(1, $crawler->filter('#features .about-figure img'));
        self::assertCount(2, $crawler->filter('#stats .stat-card'));
        self::assertCount(1, $crawler->filter('#contact a[href^="mailto:"]'));
        self::assertCount(0, $crawler->filter('#how'), 'The "how it works" section was removed.');
        self::assertGreaterThanOrEqual(1, $crawler->filter('main a[href="/register"]')->count());
        self::assertGreaterThanOrEqual(1, $crawler->filter('main a[href="/login"]')->count());

        $this->assertFullyTranslated($client);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protectedUrls(): iterable
    {
        yield 'recherche' => ['/trips'];
        yield 'fiche trajet' => ['/trips/1'];
        yield 'profil' => ['/users/1'];
        yield 'réservations' => ['/bookings'];
        yield 'compte' => ['/account'];
        yield 'espace conducteur' => ['/driver'];
        yield 'publication' => ['/driver/trips/new'];
        yield 'véhicules' => ['/driver/vehicles'];
        yield 'changement de mode' => ['/mode/driver'];
    }

    #[DataProvider('protectedUrls')]
    public function testEveryFeatureRequiresToBeLoggedIn(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseRedirects('/login');
    }

    #[DataProvider('locales')]
    public function testLoginAndRegistrationPagesAreTranslated(string $locale, string $direction): void
    {
        $client = static::createClient();

        foreach (['/login', '/register'] as $url) {
            $crawler = $client->request('GET', $url, server: ['HTTP_ACCEPT_LANGUAGE' => $locale]);

            self::assertResponseIsSuccessful();
            self::assertSame($direction, $crawler->filter('html')->attr('dir'));
            $this->assertFullyTranslated($client);
        }
    }

    public function testTheLanguageCanBeSwitchedAndIsRemembered(): void
    {
        $client = static::createClient();

        $client->request('GET', '/locale/ar');
        self::assertResponseRedirects();

        $crawler = $client->request('GET', '/');
        self::assertSame('ar', $crawler->filter('html')->attr('lang'));
        self::assertSame('rtl', $crawler->filter('html')->attr('dir'));

        $client->request('GET', '/locale/en');
        $crawler = $client->request('GET', '/login');
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
    }

    // ----- Connexion et inscription -----------------------------------------

    public function testLoggingInOpensThePassengerSpace(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');

        $form = $crawler->filter('main form')->form([
            '_username' => AppFixtures::PASSENGER_EMAIL,
            '_password' => AppFixtures::DEMO_PASSWORD,
        ]);
        $client->submit($form, [], self::ORIGIN);

        self::assertResponseRedirects();
        $client->followRedirect(); // la page d'accueil renvoie une personne connectée vers son espace
        self::assertResponseRedirects('/trips');
        $crawler = $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('.search-card')->count());
        self::assertGreaterThan(0, $crawler->filter('.offer')->count());
    }

    public function testAWrongPasswordIsRefused(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');

        $form = $crawler->filter('main form')->form([
            '_username' => AppFixtures::PASSENGER_EMAIL,
            '_password' => 'wrong-password',
        ]);
        $client->submit($form, [], self::ORIGIN);

        self::assertResponseRedirects('/login');
        $crawler = $client->followRedirect();
        self::assertCount(1, $crawler->filter('.alert-error, .alert-danger'));

        $client->request('GET', '/trips');
        self::assertResponseRedirects('/login');
    }

    public function testRegisteringCreatesAnAccountAndLogsIn(): void
    {
        $client = static::createClient();
        $email = sprintf('inscription-%s@example.test', bin2hex(random_bytes(5)));

        try {
            $crawler = $client->request('GET', '/register');
            $form = $crawler->filter('main form')->form([
                'registration_form[firstName]' => 'Amine',
                'registration_form[lastName]' => 'Test',
                'registration_form[email]' => $email,
                'registration_form[phone]' => '+212 6 12 34 56 78',
                'registration_form[plainPassword][first]' => 'motdepasse-test',
                'registration_form[plainPassword][second]' => 'motdepasse-test',
            ]);
            $client->submit($form, [], self::ORIGIN);

            self::assertResponseRedirects();
            $user = $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
            self::assertNotNull($user, 'The account was not created.');
            self::assertNotSame('motdepasse-test', $user->getPassword(), 'The password must be hashed.');

            // Connecté tout de suite : l'espace passager est accessible.
            $client->request('GET', '/trips');
            self::assertResponseIsSuccessful();
        } finally {
            $em = $this->em();
            $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
            if (null !== $user) {
                $em->remove($user);
                $em->flush();
            }
        }
    }

    public function testRegistrationRejectsMismatchedPasswordsAndKnownEmails(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');

        $form = $crawler->filter('main form')->form([
            'registration_form[firstName]' => 'Amine',
            'registration_form[lastName]' => 'Test',
            'registration_form[email]' => AppFixtures::PASSENGER_EMAIL,
            'registration_form[plainPassword][first]' => 'motdepasse-test',
            'registration_form[plainPassword][second]' => 'autre-chose',
        ]);
        $crawler = $client->submit($form, [], self::ORIGIN);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(2, $crawler->filter('.field-errors')->count());
        $this->assertFullyTranslated($client);
    }

    // ----- Espace connecté --------------------------------------------------

    public function testALoggedInUserNeverSeesTheLandingPage(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(AppFixtures::DRIVER_EMAIL));

        $client->request('GET', '/');
        self::assertResponseRedirects('/trips');

        $client->request('GET', '/mode/driver');
        self::assertResponseRedirects('/driver');

        $client->request('GET', '/');
        self::assertResponseRedirects('/driver');

        $client->request('GET', '/mode/passenger');
        self::assertResponseRedirects('/trips');
    }

    #[DataProvider('locales')]
    public function testPassengerPagesAreDisplayedInEveryLanguage(string $locale, string $direction): void
    {
        $client = static::createClient();
        $passenger = $this->user(AppFixtures::PASSENGER_EMAIL);
        $driver = $this->user(AppFixtures::DRIVER_EMAIL);
        $client->loginUser($passenger);
        $client->request('GET', '/locale/'.$locale);

        $trip = $this->upcomingTripOf($driver);
        $stops = $trip->getOrderedStops();
        $reviewable = $this->reviewableBookingOf($passenger);

        $urls = [
            '/trips',
            sprintf('/trips?from=%d&to=%d', $stops[0]->getCity()->getId(), $stops[1]->getCity()->getId()),
            sprintf('/trips?from=%d&to=%d&seats=8', $stops[0]->getCity()->getId(), $stops[1]->getCity()->getId()),
            '/trips/'.$trip->getId(),
            sprintf('/trips/%d?from=%d&to=%d', $trip->getId(), $stops[0]->getCity()->getId(), $stops[1]->getCity()->getId()),
            '/bookings',
            '/bookings/'.$reviewable->getId().'/review',
            '/account',
            '/users/'.$driver->getId(),
            '/users/'.$passenger->getId(),
        ];

        foreach ($urls as $url) {
            $crawler = $client->request('GET', $url);

            self::assertResponseIsSuccessful(sprintf('%s failed in %s.', $url, $locale));
            self::assertSame($direction, $crawler->filter('html')->attr('dir'));
            $this->assertFullyTranslated($client, $url);
        }

        // La carte des trajets (horaires inclus) est dans la recherche et la fiche.
        $search = $client->request('GET', '/trips');
        self::assertCount(1, $search->filter('[data-controller="morocco-map"]'));
        self::assertStringContainsString('"time"', (string) $search->filter('[data-controller="morocco-map"]')->attr('data-morocco-map-routes-value'));

        $show = $client->request('GET', '/trips/'.$trip->getId());
        self::assertCount(1, $show->filter('[data-controller="morocco-map"]'));
    }

    #[DataProvider('locales')]
    public function testDriverPagesAreDisplayedInEveryLanguage(string $locale, string $direction): void
    {
        $client = static::createClient();
        $driver = $this->user(AppFixtures::DRIVER_EMAIL);
        $client->loginUser($driver);
        $client->request('GET', '/locale/'.$locale);
        $client->request('GET', '/mode/driver');

        $urls = [
            '/driver',
            '/driver/trips/new',
            '/driver/trips/'.$this->upcomingTripOf($driver)->getId(),
            '/driver/vehicles',
        ];

        foreach ($urls as $url) {
            $crawler = $client->request('GET', $url);

            self::assertResponseIsSuccessful(sprintf('%s failed in %s.', $url, $locale));
            self::assertSame($direction, $crawler->filter('html')->attr('dir'));
            $this->assertFullyTranslated($client, $url);
        }
    }

    public function testADriverCannotOpenTheManagementPageOfSomeoneElsesTrip(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(AppFixtures::PASSENGER_EMAIL));

        $client->request('GET', '/driver/trips/'.$this->upcomingTripOf($this->user(AppFixtures::DRIVER_EMAIL))->getId());

        self::assertContains($client->getResponse()->getStatusCode(), [403, 404]);
    }

    public function testThePriceSuggestionRequiresALogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/driver/price-suggestion?from=1&to=2');

        self::assertResponseRedirects('/login');
    }

    public function testThePriceSuggestionAnswersWithARangeAndTheEstimateWhenNoModelIsRunning(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(AppFixtures::DRIVER_EMAIL));

        $stops = $this->upcomingTripOf($this->user(AppFixtures::DRIVER_EMAIL))->getOrderedStops();
        $url = sprintf(
            '/driver/price-suggestion?from=%d&to=%d&seats=3&time=%s',
            $stops[0]->getCity()->getId(),
            $stops[1]->getCity()->getId(),
            '2026-12-05T08:00'
        );
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('estimate', $data['source'], 'No ML service runs during the tests.');
        self::assertGreaterThan(0, $data['price']);
        self::assertGreaterThanOrEqual($data['price'], $data['high']);
        self::assertLessThanOrEqual($data['price'], $data['low']);
        self::assertGreaterThan(0, $data['distanceKm']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSuggestionQueries(): iterable
    {
        yield 'sans paramètres' => [''];
        yield 'ville inconnue' => ['?from=999999&to=999998'];
        yield 'valeurs non numériques' => ['?from=abc&to=<script>'];
    }

    #[DataProvider('invalidSuggestionQueries')]
    public function testThePriceSuggestionRejectsInvalidRoutes(string $query): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(AppFixtures::DRIVER_EMAIL));

        $client->request('GET', '/driver/price-suggestion'.$query);

        self::assertResponseStatusCodeSame(400);
    }

    public function testAnUnknownTripGivesANotFoundPage(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(AppFixtures::PASSENGER_EMAIL));

        $client->request('GET', '/trips/999999');

        self::assertResponseStatusCodeSame(404);
    }

    // ----- Outils -----------------------------------------------------------

    private function assertFullyTranslated(KernelBrowser $client, string $url = ''): void
    {
        $text = $client->getCrawler()->filter('body')->text();

        self::assertSame(0, preg_match(self::UNTRANSLATED, $text, $matches), sprintf('Untranslated key "%s" on %s.', $matches[0] ?? '', $url));
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function user(string $email): User
    {
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user, 'Fixtures are not loaded in the test database.');

        return $user;
    }

    private function upcomingTripOf(User $driver): Trip
    {
        $now = new \DateTimeImmutable();

        foreach ($this->em()->getRepository(Trip::class)->findBy(['driver' => $driver]) as $trip) {
            if (!$trip->isCancelled() && !$trip->hasDeparted($now) && \count($trip->getOrderedStops()) > 2) {
                return $trip;
            }
        }

        self::fail('No upcoming trip with an intermediate stop in the fixtures.');
    }

    /** Une réservation terminée que le passager n'a pas encore notée. */
    private function reviewableBookingOf(User $passenger): Booking
    {
        $now = new \DateTimeImmutable();

        foreach ($this->em()->getRepository(Booking::class)->findBy(['passenger' => $passenger]) as $booking) {
            if ($booking->isCompleted($now) && null === $booking->getReviewBy($passenger)) {
                return $booking;
            }
        }

        self::fail('No reviewable booking in the fixtures.');
    }
}
