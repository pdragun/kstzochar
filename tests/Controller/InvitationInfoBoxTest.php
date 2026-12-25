<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\EventInvitation;
use App\Repository\EventInvitationRepository;
use App\Repository\LocationRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\String\UnicodeString;

/** The box with the date, meeting, return and routes on the invitation detail page, and the form fields behind it */
class InvitationInfoBoxTest extends WebTestCase
{
    private const string SHOW_URL = '/pozvanky/2013/info-box';
    private const string EDIT_URL = self::SHOW_URL . '/edit';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        $entityManager = $this->entityManager();
        $entityManager->clear();
        foreach (static::getContainer()->get(EventInvitationRepository::class)->findBy(['slug' => ['info-box', 'Info-box']]) as $invitation) {
            $entityManager->remove($invitation);
        }
        $entityManager->flush();
        parent::tearDown();
    }

    /**
     * Start, end, with a location, note => texts of the date, meeting and return rows (null: no such row), datetime of dt-end
     * @return iterable<string, array{string, ?string, bool, ?string, string, ?string, ?string, ?string}>
     */
    public static function rowsProvider(): iterable
    {
        $place = 'Topoľčany, autobusová stanica (Stummerova, 955 01 Topoľčany, Slovensko)';

        yield 'one day with times' => [
            '2013-12-31 08:00', '2013-12-31 14:00', true, 'autami',
            'Dátum: utorok 31. 12. 2013', "Stretnutie: 8:00, $place, autami", 'Predpokladaný návrat: 14:00', '2013-12-31T14:00:00+01:00',
        ];
        yield 'only a date' => ['2013-12-31 00:00', null, false, null, 'Dátum: utorok 31. 12. 2013', null, null, null];
        yield 'a place without a time' => ['2013-12-31 00:00', null, true, null, 'Dátum: utorok 31. 12. 2013', "Stretnutie: $place", null, null];
        yield 'a time without a place' => ['2013-12-31 09:05', null, false, null, 'Dátum: utorok 31. 12. 2013', 'Stretnutie: 9:05', null, null];
        yield 'only a note' => ['2013-12-31 00:00', null, false, 'každý sám', 'Dátum: utorok 31. 12. 2013', 'Stretnutie: každý sám', null, null];
        yield 'an end without a time on the start day' => [
            '2013-12-31 08:00', '2013-12-31 00:00', false, null, 'Dátum: utorok 31. 12. 2013', 'Stretnutie: 8:00', null, null,
        ];
        yield 'several days' => [
            '2013-07-05 06:30', '2013-07-07 18:00', false, null,
            'Dátum: piatok 5. 7. 2013 – nedeľa 7. 7. 2013', 'Stretnutie: 6:30', 'Predpokladaný návrat: 7. 7. 2013, 18:00', '2013-07-07T18:00:00+02:00',
        ];
        yield 'several days without times' => [
            '2013-07-05 00:00', '2013-07-07 00:00', false, null, 'Dátum: piatok 5. 7. 2013 – nedeľa 7. 7. 2013', null, null, '2013-07-07',
        ];
    }

    #[DataProvider('rowsProvider')]
    public function testRows(
        string $start,
        ?string $end,
        bool $withLocation,
        ?string $note,
        string $date,
        ?string $meeting,
        ?string $return,
        ?string $dtEnd,
    ): void {
        $this->createInvitation($start, $end, $withLocation, $note);

        $crawler = $this->client->request('GET', self::SHOW_URL);

        $this->assertResponseIsSuccessful();
        $box = $crawler->filter('.h-event #event-info');
        $this->assertSame($date, $box->filter('#start-date')->text());
        $this->assertSame($meeting, self::textOrNull($box->filter('#meeting')));
        $this->assertSame($return, self::textOrNull($box->filter('#return')));
        $this->assertCount(0, $box->filter('#routes'));
        $this->assertCount(1, $crawler->filter('.h-event time.dt-start'));
        $dtEnds = $crawler->filter('.h-event time.dt-end');
        $this->assertCount($dtEnd === null ? 0 : 1, $dtEnds);
        if ($dtEnd !== null) {
            $this->assertSame($dtEnd, $dtEnds->attr('datetime'));
        }
    }

    public function testNoteIsEscaped(): void
    {
        $this->createInvitation('2013-12-31 08:00', null, false, '<b>8:30</b> zo Súloviec');

        $crawler = $this->client->request('GET', self::SHOW_URL);

        $this->assertSame('Stretnutie: 8:00, <b>8:30</b> zo Súloviec', $crawler->filter('#meeting')->text());
    }

    /** The lists of invitations print a trip that ends on its start day with one date */
    public function testListsPrintSameDayOnce(): void
    {
        $this->createInvitation('2013-12-31 08:00', '2013-12-31 14:00');
        $this->assertSame('31. 12.', $this->listedDate('/pozvanky/2013'));
        $this->tearDownInvitation();

        $this->createInvitation('2013-07-05 08:00', '2013-07-07 14:00');
        $this->assertSame('5. 7. – 7. 7.', $this->listedDate('/pozvanky/2013'));
        $this->tearDownInvitation();

        $day = new DateTimeImmutable('+10 days');
        $this->createInvitation($day->format('Y-m-d 08:00'), $day->format('Y-m-d 14:00'));
        $this->assertSame($day->format('j. n. Y'), $this->listedDate('/pozvanky/aktualne'));
    }

    /** The fields that the box shows come before the text, where the author would otherwise write them */
    public function testFieldsComeBeforeTheText(): void
    {
        $this->loginAdmin();
        $this->createInvitation('2013-12-31 00:00');

        $crawler = $this->client->request('GET', self::EDIT_URL);

        $labels = $crawler->filter('form[name="event_invitation"] > #event_invitation > *')->each(
            static fn (Crawler $row): string => $row->text(),
        );
        $position = static function (string $label) use ($labels): int {
            foreach ($labels as $index => $text) {
                if (str_starts_with($text, $label)) {
                    return $index;
                }
            }
            self::fail("No row $label");
        };
        $text = $position('Text pozvánky:');
        foreach (['Začiatok', 'Koniec', 'Miesto stretnutia:', 'Poznámka k odchodu:', 'Trasa/y:'] as $label) {
            $this->assertLessThan($text, $position($label), $label);
        }
    }

    /** The collection script reads the button labels from the data attributes and shows English ones without them */
    public function testRoutesAreAGroupWithSlovakButtons(): void
    {
        $this->loginAdmin();
        $this->createInvitation('2013-12-31 00:00');
        $this->save(['routes' => [['title' => 'Podhradie – Úhrad', 'length' => '10', 'elevation' => '550']]]);

        $crawler = $this->client->request('GET', self::EDIT_URL);
        $this->assertResponseIsSuccessful();

        $routes = $crawler->filter('fieldset.form-group-box > #event_invitation_routes');
        $this->assertCount(1, $routes);
        $this->assertSame('Pridať trasu', $routes->attr('data-entry-add-label'));
        $this->assertSame('Odstrániť', $routes->attr('data-entry-remove-label'));
        $this->assertCount(1, $routes->filter('fieldset.form-group-item'));
        $this->assertStringContainsString('form-group-item', (string) $routes->attr('data-prototype')); // a route that the button adds
        $this->assertCount(1, $crawler->filter('fieldset.form-group-box.new-location'));
    }

    public function testMissingTimeAndRouteAreReported(): void
    {
        $this->loginAdmin();
        $this->createInvitation('2013-12-31 00:00');

        $crawler = $this->save([]);
        $this->assertStringContainsString('čas stretnutia ani trasa', $crawler->filter('.alert-warning')->text());

        $crawler = $this->save(['routes' => [['title' => 'Podhradie – Úhrad', 'length' => '10', 'elevation' => '550']]]);
        $this->assertStringContainsString('čas stretnutia.', $crawler->filter('.alert-warning')->text());
        $this->assertSame('Trasa: Podhradie – Úhrad (dĺžka 10 km, prevýšenie 550 m)', $crawler->filter('#routes')->text());

        $crawler = $this->save(['startDate' => '2013-12-31T08:00', 'departureNote' => 'autami']);
        $this->assertCount(0, $crawler->filter('.alert-warning'));
        $this->assertSame('Stretnutie: 8:00, autami', $crawler->filter('#meeting')->text());

        $crawler = $this->save(['routes' => []]);
        $this->assertStringContainsString('chýba trasa', $crawler->filter('.alert-warning')->text());
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function endProvider(): iterable
    {
        yield 'an earlier day' => ['2013-12-31T08:00', '2013-12-30T14:00', false];
        yield 'an earlier time' => ['2013-12-31T08:00', '2013-12-31T07:00', false];
        yield 'the start day without a time' => ['2013-12-31T08:00', '2013-12-31T00:00', true];
        yield 'a later time' => ['2013-12-31T08:00', '2013-12-31T14:00', true];
    }

    #[DataProvider('endProvider')]
    public function testEndMustNotBeBeforeStart(string $start, string $end, bool $valid): void
    {
        $this->loginAdmin();
        $this->createInvitation('2013-12-31 00:00');

        $this->post(['startDate' => $start, 'endDate' => $end]);

        if ($valid) {
            $this->assertResponseRedirects();

            return;
        }
        $this->assertResponseStatusCodeSame(200); // the form again, not a redirect
        $this->assertSelectorExists('#event_invitation_endDate.is-invalid');
        $this->assertSelectorTextContains('form', 'Koniec nemôže byť pred začiatkom.');
    }

    private function createInvitation(string $start, ?string $end = null, bool $withLocation = false, ?string $note = null): void
    {
        $container = static::getContainer();
        $location = $withLocation
            ? $container->get(LocationRepository::class)->findOneBy(['name' => 'Topoľčany, autobusová stanica'])
            : null;
        $invitation = new EventInvitation()
            ->setTitle('Info box')
            ->setSlug(new UnicodeString('info-box'))
            ->setSummary('Info box')
            ->setContent('<p>Text pozvánky.</p>')
            ->setStartDate(new DateTimeImmutable($start))
            ->setEndDate($end === null ? null : new DateTimeImmutable($end))
            ->setLocation($location)
            ->setDepartureNote($note)
            ->setCreatedAt(new DateTimeImmutable())
            ->setCreatedBy($container->get(UserRepository::class)->findOneByEmail('john.doe@example.com'));
        $this->entityManager()->persist($invitation);
        $this->entityManager()->flush();
    }

    private function tearDownInvitation(): void
    {
        $invitation = static::getContainer()->get(EventInvitationRepository::class)->findOneBy(['slug' => 'info-box']);
        $this->entityManager()->remove($invitation);
        $this->entityManager()->flush();
    }

    private function listedDate(string $url): string
    {
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return $crawler->filterXPath('//tr[td/a[text()="Info box"]]/td[1]')->text();
    }

    private function loginAdmin(): void
    {
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('john.doe@example.com'));
    }

    /** @param array<string, mixed> $values */
    private function post(array $values): void
    {
        $crawler = $this->client->request('GET', self::EDIT_URL);
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('Uložiť pozvánku')->form()->getPhpValues();
        $form['event_invitation'] = [...$form['event_invitation'], ...$values];
        $this->client->request('POST', self::EDIT_URL, $form);
    }

    /** @param array<string, mixed> $values */
    private function save(array $values): Crawler
    {
        $this->post($values);
        $this->assertResponseRedirects();

        return $this->client->followRedirect();
    }

    private static function textOrNull(Crawler $crawler): ?string
    {
        return count($crawler) === 0 ? null : $crawler->text();
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
