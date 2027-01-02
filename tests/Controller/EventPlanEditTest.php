<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Blog;
use App\Entity\BlogSection;
use App\Entity\Event;
use App\Entity\EventInvitation;
use App\Entity\User;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\String\UnicodeString;

/** The editor for a whole year's plan; the tests work in 2031 and 2032 and remove what they create */
class EventPlanEditTest extends WebTestCase
{
    private const string URL = '/plan/2031/upravit';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->admin());
    }

    protected function tearDown(): void
    {
        $entityManager = $this->entityManager();
        $entityManager->clear();
        foreach ($entityManager->createQuery('SELECT e FROM ' . Event::class . ' e WHERE e.startDate >= :from')
            ->setParameter('from', '2031-01-01')->getResult() as $event) {
            $entityManager->remove($event);
        }
        $entityManager->flush();
        foreach ([Blog::class, EventInvitation::class] as $class) {
            $entityManager->createQuery('DELETE FROM ' . $class . ' c WHERE c.slug LIKE :slug')
                ->setParameter('slug', 'plan-test-%')->execute();
        }
        static::getContainer()->get('content.cache')->clear();

        parent::tearDown();
    }

    public function testDraftThenPublish(): void
    {
        $this->submit(['n1' => $this->row('2031-05-10', 'Májový výlet', ['endDate' => '2031-05-12'])]);
        $this->assertResponseRedirects(self::URL);
        $this->client->request('GET', '/plan/2031');
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/plan');
        $this->assertSelectorExists('a[href="' . self::URL . '"]');
        $this->assertSelectorExists('a[href="/plan/2032/upravit"]');

        $draft = $this->entityManager()->getRepository(Event::class)->findOneBy(['title' => 'Májový výlet']);
        $this->assertNotNull($draft);
        $this->submit([
            'e' . $draft->getId() => $this->row('2031-05-10', 'Májový výlet', ['endDate' => '2031-05-12']),
            'n1' => $this->row('2031-01-06', 'Trojkráľový výstup'),
        ], 'publish');
        $this->assertResponseRedirects('/plan/2031');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#event-plan', '10. 5. – 12. 5.');
        $this->assertSelectorTextContains('#event-plan', 'Trojkráľový výstup');
        // the cached menu has the new year too
        $this->assertSelectorExists('nav a[href="/plan/2031"]');

        // an event added to a public plan is public
        $this->submit(['n1' => $this->row('2031-07-01', 'Letný výlet')]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#event-plan', 'Letný výlet');
    }

    public function testEditKeepsTimeAndSportTypes(): void
    {
        $event = $this->createEvent('2031-03-01 08:30', 'Starý názov');

        $this->submit(['e' . $event->getId() => $this->row('2031-03-01', 'Nový názov', ['sportTypes' => $this->sportTypeIds(2)])]);

        $event = $this->reload($event);
        $this->assertSame('Nový názov', $event->getTitle());
        $this->assertSame('2031-03-01 08:30', $event->getStartDate()->format('Y-m-d H:i'));
        $this->assertCount(2, $event->getSportType());

        $this->submit(['e' . $event->getId() => $this->row('2031-03-02', 'Nový názov')]);
        $event = $this->reload($event);
        $this->assertSame('2031-03-02 00:00', $event->getStartDate()->format('Y-m-d H:i'));
        $this->assertCount(0, $event->getSportType());
    }

    /** An event is deleted only when its row says so; its invitation stays */
    public function testRemove(): void
    {
        $kept = $this->createEvent('2031-03-01', 'Ostane');
        $removed = $this->createEvent('2031-03-02', 'Zmaže sa');
        $invitation = new EventInvitation();
        $invitation->setTitle('Pozvánka')->setSlug(new UnicodeString('plan-test-pozvanka'))->setSummary('x')->setContent('x');
        $invitation->setStartDate(new DateTimeImmutable('2031-03-02'));
        $invitation->setCreatedAt(new DateTimeImmutable());
        $invitation->setPublish(true);
        $invitation->setCreatedBy($this->admin());
        $this->entityManager()->persist($invitation);
        $removed->setEventInvitation($invitation);
        $this->entityManager()->flush();

        $this->submit(['e' . $removed->getId() => $this->row('2031-03-02', 'Zmaže sa', ['remove' => '1'])]);

        $this->entityManager()->clear();
        $this->assertNotNull($this->entityManager()->find(Event::class, $kept->getId()));
        $this->assertNull($this->entityManager()->getRepository(Event::class)->findOneBy(['title' => 'Zmaže sa']));
        $this->assertNotNull($this->entityManager()->getRepository(EventInvitation::class)->findOneBy(['slug' => 'plan-test-pozvanka']));
    }

    public function testLinkToBlog(): void
    {
        $first = $this->createBlog('Plan test prvý');
        $second = $this->createBlog('Plan test druhý');
        $a = $this->createEvent('2031-03-01', 'Akcia A');
        $b = $this->createEvent('2031-03-02', 'Akcia B');
        $keyA = 'e' . $a->getId();
        $keyB = 'e' . $b->getId();
        $rows = fn (?Blog $blogA, ?Blog $blogB, string $removeA = ''): array => [
            $keyA => $this->row('2031-03-01', 'Akcia A', ['blog' => (string) $blogA?->getId()] + ($removeA !== '' ? ['remove' => '1'] : [])),
            $keyB => $this->row('2031-03-02', 'Akcia B', ['blog' => (string) $blogB?->getId()]),
        ];

        $this->submit($rows($first, $second));
        $this->assertSame($first->getId(), $this->reload($a)->getBlog()?->getId());
        $this->client->followRedirect();
        $this->assertSelectorExists('#event-plan a[href$="/plan-test-prvy"]');

        // swapping the articles must not break the unique column
        $this->submit($rows($second, $first));
        $this->assertSame($second->getId(), $this->reload($a)->getBlog()?->getId());
        $this->assertSame($first->getId(), $this->reload($b)->getBlog()?->getId());

        // the article of a removed event can go to another one in the same save, and isn't deleted
        $this->submit($rows(null, $second, 'remove'));
        $this->assertSame($second->getId(), $this->reload($b)->getBlog()?->getId());

        $this->submit([$keyB => $this->row('2031-03-02', 'Akcia B')]);
        $this->assertNull($this->reload($b)->getBlog());
        $this->assertNotNull($this->entityManager()->find(Blog::class, $second->getId()));
    }

    /** Only the multi-day section is offered, without the articles that an event of another year has */
    public function testOfferedBlogs(): void
    {
        $this->createEvent('2031-03-01', 'Akcia');
        $crawler = $this->client->request('GET', self::URL);
        $options = $crawler->filter('#event-plan-edit select')->text();

        $this->assertStringContainsString('Nízke Tatry (2011)', $options);
        $this->assertStringNotContainsString('Zimný prechod Malej Fatry', $options);
        $this->assertStringNotContainsString('Čergovské sušienky', $options);

        $crawler = $this->client->request('GET', '/plan/2012/upravit');
        $this->assertSame('Zimný prechod Malej Fatry (2011)', $crawler->filter('#event-plan-edit select option[selected]')->text());
    }

    public function testErrorsAreShownAndNothingIsSaved(): void
    {
        $blog = (string) $this->createBlog('Plan test článok')->getId();
        $this->submit([
            'n1' => $this->row('2032-01-01', 'Iný rok', ['blog' => $blog]),
            'n2' => $this->row('2031-02-02', 'Zlý koniec', ['endDate' => '2031-02-01', 'blog' => $blog]),
            'n3' => $this->row('2031-02-02', ''),
            'n4' => $this->row('', 'Bez dátumu'),
            'n5' => $this->row('', ''),
            'n6' => $this->row('', 'Označený na zmazanie', ['remove' => '1']),
        ]);

        $this->assertResponseStatusCodeSame(422);
        $table = $this->client->getCrawler()->filter('#event-plan-edit');
        $this->assertStringContainsString('Podujatie musí začínať v roku 2031.', $table->text());
        $this->assertStringContainsString('Koniec nemôže byť pred začiatkom.', $table->text());
        $this->assertStringContainsString('Tento článok je už pri inom podujatí v pláne.', $table->text());
        $this->assertCount(5, $table->filter('.invalid-feedback'));
        $this->assertSame('Iný rok', $table->filter('input[type=text]')->first()->attr('value'));
        $this->assertSame([], $this->entityManager()->getRepository(Event::class)->findAllByYear(2031));
    }

    public function testOutdatedPageDoesNotAddRowsTwice(): void
    {
        $page = $this->open();
        $rows = ['n1' => $this->row('2031-03-01', 'Raz')];
        $this->send($page, $rows);
        $this->assertResponseRedirects();

        $this->send($page, $rows);
        $this->assertRefusedAsOutdated();
        $this->assertCount(1, $this->entityManager()->getRepository(Event::class)->findAllByYear(2031));
    }

    public function testOutdatedPageDoesNotBringBackDeletedEvent(): void
    {
        $key = 'e' . $this->createEvent('2031-03-01', 'Zmazaná')->getId();
        $page = $this->open();
        $this->submit([$key => $this->row('2031-03-01', 'Zmazaná', ['remove' => '1'])]);

        $this->send($page, [$key => $this->row('2031-03-01', 'Zmazaná')]);
        $this->assertRefusedAsOutdated();
        $this->assertSame([], $this->entityManager()->getRepository(Event::class)->findAllByYear(2031));
    }

    public function testOutdatedPageDoesNotRevertChanges(): void
    {
        $event = $this->createEvent('2031-05-01', 'Presunutá');
        $key = 'e' . $event->getId();
        $page = $this->open();
        $this->submit([$key => $this->row('2031-05-08', 'Presunutá')]);

        $this->send($page, [$key => $this->row('2031-05-01', 'Presunutá'), 'n1' => $this->row('2031-12-01', 'Nová')]);
        $this->assertRefusedAsOutdated();
        $this->assertSame('2031-05-08', $this->reload($event)->getStartDate()->format('Y-m-d'));
    }

    /** The article got its event after the page was opened, which the unique column would refuse with an error 500 */
    public function testOutdatedPageDoesNotTakeUsedBlog(): void
    {
        $blog = (string) $this->createBlog('Plan test článok')->getId();
        $event = $this->createEvent('2031-03-01', 'Akcia A');
        $page = $this->open();
        $this->submit(['n1' => $this->row('2031-03-02', 'Akcia B', ['blog' => $blog])]);

        $this->send($page, ['e' . $event->getId() => $this->row('2031-03-01', 'Akcia A', ['blog' => $blog])]);
        $this->assertRefusedAsOutdated();
        $this->assertNull($this->reload($event)->getBlog());
    }

    /** The text fills the table and nothing is saved until the rows are */
    public function testFillFromText(): void
    {
        $event = $this->createEvent('2031-02-27', 'Donovaly');
        $key = 'e' . $event->getId();
        $text = ",Plán na rok 2031,\n,,\n27.2. ,Donovaly,\"P,L\"\n3.-7.2.,Oravice,\"P,L\"\nA - auto,,";
        $this->send(['text' => $text] + $this->open(), [
            $key => $this->row('2031-02-27', 'Donovaly'),
            'n1' => $this->row('', ''),
            'n2' => $this->row('2031-09-09', 'Rozpísané'),
        ], 'fill');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-info', 'doplnených do tabuľky: 1.');
        $this->assertSelectorTextContains('.alert-warning', 'nie sú riadky tabuľky');
        $form = $this->client->getCrawler()->filter('form[name=event_plan]')->form();
        // Donovaly has no transport types in the table, so its line stays for the admin to compare
        $this->assertSame(",Plán na rok 2031,\n27.2. ,Donovaly,\"P,L\"\nA - auto,,", str_replace("\r", '', (string) $form->get('event_plan[text]')->getValue()));
        $this->assertSame(
            ['Donovaly', 'Rozpísané', 'Oravice'],
            $this->client->getCrawler()->filter('#event-plan-edit input[type=text]')->extract(['value']),
        );
        $this->assertCount(1, $this->entityManager()->getRepository(Event::class)->findAllByYear(2031));

        $this->client->submit($this->client->getCrawler()->selectButton('event_plan[save]')->form());
        // the plan is public, but the text left in the box brings the admin back to it, once
        $this->assertResponseRedirects(self::URL);
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'ostal text, ktorý v pláne nie je');
        $this->assertStringContainsString('A - auto,,', $crawler->filter('#event_plan_text')->text());
        $this->assertSame('', $this->client->request('GET', self::URL)->filter('#event_plan_text')->text());
        $this->entityManager()->clear();
        $events = $this->entityManager()->getRepository(Event::class)->findAllByYear(2031);
        $this->assertSame(['Oravice', 'Donovaly', 'Rozpísané'], array_map(static fn (Event $event): string => $event->getTitle(), $events));
        $this->assertSame('2031-02-07', $events[0]->getEndDate()?->format('Y-m-d'));
        $this->assertCount(2, $events[0]->getSportType());
    }

    public function testFillRefusesOutdatedPage(): void
    {
        $page = $this->open();
        $this->submit(['n1' => $this->row('2031-03-01', 'Akcia')]);

        $this->send(['text' => '3.2.,Oravice,P'] + $page, [], 'fill');
        $this->assertRefusedAsOutdated();
        $this->assertSame('3.2.,Oravice,P', $this->client->getCrawler()->filter('#event_plan_text')->text());
    }

    /** The last copied row ends with a tab when it has no transport types */
    public function testFillKeepsLastEmptyCell(): void
    {
        $this->send(['text' => "3.2.\tOravice\t"] + $this->open(), [], 'fill');
        $this->assertSelectorTextContains('.alert-info', 'doplnených do tabuľky: 1.');
        $this->assertSelectorNotExists('.alert-warning');
    }

    /** An article given to another year's event meanwhile: the new table would silently lose the choice */
    public function testFillKeepsInvalidChoiceVisible(): void
    {
        $blog = $this->createBlog('Plan test článok');
        $page = $this->open();
        $other = $this->createEvent('2032-01-01', 'Iný rok');
        $other->setBlog($this->entityManager()->find(Blog::class, $blog->getId()));
        $this->entityManager()->flush();

        $this->send(['text' => '3.2.,Oravice,P'] + $page, ['n1' => $this->row('2031-03-01', 'Akcia', ['blog' => (string) $blog->getId()])], 'fill');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('#event-plan-edit .invalid-feedback');
        $this->assertSame('3.2.,Oravice,P', $this->client->getCrawler()->filter('#event_plan_text')->text());
    }

    /** PHP drops the fields over max_input_vars; the token is the last one, so such a request is refused */
    public function testTokenComesAfterTheRows(): void
    {
        $this->createEvent('2031-03-01', 'Akcia');
        $html = (string) $this->client->request('GET', self::URL)->filter('form[name=event_plan]')->html();
        $this->assertGreaterThan(strrpos($html, '[rows]'), strpos($html, 'event_plan[_token]'));

        $this->client->request('POST', self::URL, ['event_plan' => ['rows' => ['n1' => $this->row('2031-03-03', 'Bez tokenu')]]]);
        $this->assertResponseStatusCodeSame(422);
    }

    /**
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private function row(string $startDate, string $title, array $more = []): array
    {
        return ['startDate' => $startDate, 'title' => $title, 'endDate' => '', 'blog' => '', ...$more];
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function submit(array $rows, string $button = 'save'): void
    {
        $this->send($this->open(), $rows, $button);
    }

    /** @return array<string, ?string> The hidden fields of a freshly opened form */
    private function open(): array
    {
        $crawler = $this->client->request('GET', self::URL);
        $this->assertResponseIsSuccessful();

        return [
            'version' => $crawler->filter('#event_plan_version')->attr('value'),
            '_token' => $crawler->filter('#event_plan__token')->attr('value'),
        ];
    }

    /**
     * @param array<string, ?string> $page
     * @param array<string, array<string, mixed>> $rows
     */
    private function send(array $page, array $rows, string $button = 'save'): void
    {
        $this->client->request('POST', self::URL, ['event_plan' => ['rows' => $rows, $button => '', ...$page]]);
    }

    private function assertRefusedAsOutdated(): void
    {
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form[name=event_plan]', 'Plán sa medzitým zmenil');
        $this->assertSelectorTextNotContains('form[name=event_plan]', 'označené riadky.');
    }

    private function createEvent(string $startDate, string $title): Event
    {
        $event = new Event();
        $event->setTitle($title)->setStartDate(new DateTimeImmutable($startDate));
        $event->setCreatedAt(new DateTimeImmutable())->setCreatedBy($this->admin())->setPublish(true);
        $this->entityManager()->persist($event);
        $this->entityManager()->flush();

        return $event;
    }

    private function createBlog(string $title): Blog
    {
        $blog = new Blog();
        $blog->setTitle($title)->setSummary('x')->setContent('x');
        $blog->setSlug(new UnicodeString($title)->ascii()->lower()->replace(' ', '-'));
        $blog->setCreatedAt(new DateTimeImmutable('2031-01-01'));
        $blog->setPublish(true);
        $blog->setCreatedBy($this->admin());
        $section = $this->entityManager()->getRepository(BlogSection::class)->findOneBy(['slug' => 'viacdnove-akcie']);
        $this->assertNotNull($section);
        $blog->setSection($section);
        $this->entityManager()->persist($blog);
        $this->entityManager()->flush();

        return $blog;
    }

    private function reload(Event $event): Event
    {
        $this->entityManager()->clear();
        $found = $this->entityManager()->find(Event::class, $event->getId());
        $this->assertNotNull($found);

        return $found;
    }

    /** @return list<string> */
    private function sportTypeIds(int $count): array
    {
        $ids = $this->client->request('GET', '/plan/2010/upravit')
            ->filter('#event-plan-edit tr:first-child input[name*="[sportTypes]"]')->extract(['value']);

        return array_slice($ids, 0, $count);
    }

    private function admin(): User
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneByEmail('john.doe@example.com');
        $this->assertNotNull($user);

        return $user;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
