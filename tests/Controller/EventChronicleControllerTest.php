<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\EventChronicle;
use App\Repository\EventRouteRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\String\UnicodeString;

class EventChronicleControllerTest extends WebTestCase
{
    /** Test main chronicle page where should be list of years  */
    public function testShowAllYears(): void
    {
        $client = static::createClient();
        $client->request('GET', '/kronika');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Kronika');
    }

    /**
     * Test list of wrong links
     */
    #[DataProvider('provide404Urls')]
    public function test404(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertEquals(404, $client->getResponse()->getStatusCode());
    }

    /** @return iterable<array{string}> */
    public static function provide404Urls(): iterable
    {
        yield ['/kronik'];
        yield ['/kronikaa'];
        yield ['/kronika/2000'];
        yield ['/kronika/3000'];
        yield ['/kronika/2010/jaskyne-uhradusdf'];
        yield ['/kronika/2012/jaskyne-uhradu'];
        yield ['/kronika/2010/jaskyne-uhradu/asdf'];
        yield ['/kronika/2011/asdf'];
        yield ['/kronika/2000/asdf'];
        yield ['/kronika/1asdf'];
        yield ['/kronika/asdf/asdf'];
    }

    /** Test list of existing chronicles per year */
    public function testShowListChroniclePostInYear(): void
    {
        $client = static::createClient();
        $client->request('GET', '/kronika/2010');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Klubová kronika z roku 2010');
    }

    /** Test existing chronicle */
    public function testShowChronicle(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Jaskyne Úhradu');
        $this->assertEquals('Trasa:', $crawler->filter('#routes > p > b')->text());
        $this->assertEquals('Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie (dĺžka 15 km, prevýšenie 11 m).', $crawler->filterXPath('//*[@id="routes"]/p/text()')->text());
    }

    /**
     * Test links which required login
     */
    #[DataProvider('provide302Urls')]
    public function testRequiredLogin(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertEquals(302, $client->getResponse()->getStatusCode());

        $client->followRedirect();

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Prosím, prihlás sa:');
    }

    /** @return iterable<array{string}> */
    public static function provide302Urls(): iterable
    {
        yield ['/kronika/2000/pridat-novu/add'];
        yield ['/kronika/2020/pridat-novu/2020-10-25/add'];
        yield ['/kronika/2020/invitation-slug/edit'];
        yield ['/kronika/2020/invitation-slug/delete'];
    }

    /**
     * Test if admin get correct 404
     */
    #[DataProvider('provideAdmin404Urls')]
    public function testAdmin404(string $url): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        
        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $client->loginUser($testUser);
        $client->request('GET', $url);

        $this->assertEquals(404, $client->getResponse()->getStatusCode());
    }

    /** @return list<array{string}> */
    public static function provideAdmin404Urls(): array
    {
        return [
            ['/kronika/2011/jaskyne-uhradu/edit'],
            ['/kronika/2010/jaskyne-uhradu1/edit'],
            // the date must be a real calendar date
            ['/kronika/2010/pridat-novu/abc/add'],
            ['/kronika/2010/pridat-novu/next-monday/add'],
            ['/kronika/2010/pridat-novu/2010-3-1/add'],
            ['/kronika/2010/pridat-novu/2010-02-31/add'],
            ['/kronika/2010/pridat-novu/2010-13-01/add'],
            ['/kronika/2010/pridat-novu/2010-04-31/add'],
            ['/kronika/2010/pridat-novu/2010-00-10/add'],
            ['/kronika/0/pridat-novu/0000-01-01/add'],
            // and in the year of the URL
            ['/kronika/2000/pridat-novu/2010-03-01/add'],
        ];
    }

    /**
     * Test edit Event Chronicle
     * Open existing, check values, change values, save, edit - set previous values, save, check values
     */
    public function testEdit(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);

        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $client->loginUser($testUser); // login admin

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Upraviť túto kroniku');


        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $values = $form->getPhpValues();
        $formName = $form->getName();

        // test existing values from form
        $content = '<p>Tradičn&yacute; v&yacute;stup na &Uacute;hrad sme si okorenili n&aacute;v&scaron;tevou troch jask&yacute;ň. Konečne ich m&aacute;me trochu zmapovan&eacute;. Osemn&aacute;sti sme pri&scaron;li do Podhradia. Op&aacute;len&aacute; jaskyňu sme nav&scaron;t&iacute;vili za &scaron;tyri dni po tret&iacute; kr&aacute;t. Viac necestou ako cestou sme pri&scaron;li na vrchol Vini&scaron;ťa. Tu sa vytvorila rojnica z najlep&scaron;&iacute;ch stop&aacute;rov. Za p&aacute;r min&uacute;t n&aacute;m piskotom ozn&aacute;mili n&aacute;jdenie jaskyne. Vchod je uzatvoren&yacute;, ale z dostupn&yacute;ch fotografi&iacute; je jasn&eacute;, že skr&yacute;va vo vn&uacute;tri pekn&uacute; kvapľov&uacute; v&yacute;zdobu. Čas trochu pokročil. Na &Uacute;hrade m&aacute; byť pripraven&eacute; varen&eacute; v&iacute;no. Aj preto vyhr&aacute;va n&aacute;pad, &iacute;sť najsk&ocirc;r k tepl&eacute;mu perliv&eacute;mu moku, ako k tretej jaskyni. Stopy v snehu hovorili, že niekto pred nami i&scaron;iel. Podľa hĺbky st&ocirc;p sa n&aacute;m nezdalo, že niesol ťažk&yacute; n&aacute;klad a aj pachov&eacute; stopy neboli jasn&eacute;. Napriek tomu sme nepochybovali, že tes&aacute;rčania už tancuj&uacute; tanec nad kotl&iacute;kom naplnen&yacute;m v&iacute;nom. Na&scaron;e sklamanie na vrchole bolo obrovsk&eacute;. Oheň žiadny. Psychol&oacute;govia museli rie&scaron;iť hlbok&eacute; stavy depresie. Doporučili n&aacute;m, aby sme si sami založili oheň. Podarilo sa. Plaziv&yacute; dym pritiahol na vrchol Bojňancov. Počastovali sme sa stvrdnut&yacute;m, ale st&aacute;le veľmi dobr&yacute;m, vianočn&yacute;m pečivom. Povin&scaron;ovali si v&scaron;etko dobr&eacute;. A tu ho m&aacute;&scaron;. Kde sa vzal, tu sa vzal, konečne sa objavil Maro&scaron; so svoj&iacute;m čarovn&yacute;m kotl&iacute;kom. Dočkali sme sa teda aj varen&eacute;ho v&iacute;na. Počas n&aacute;&scaron;ho pobytu hore sa spustila riadna metelica. Azda aj t&aacute; sp&ocirc;sobila, že veľa ľud&iacute; sa pon&aacute;hľalo na skor&scaron;&iacute;  autobus. T&iacute; vern&iacute; po vypr&aacute;zdnen&iacute; dvoch kotl&iacute;kov sa pobrali e&scaron;te k tretej jaskyni. Vo v&scaron;etk&yacute;ch sa pracuje. Nie intenz&iacute;vne, ale vidieť nov&eacute; k&ocirc;pky zeme. Pri n&aacute;vrate do Podhradia sme sa zastavili pri hrade. Vstup doň je uzatvoren&yacute;, čo je hor&scaron;ie, ako keď je zak&aacute;zan&yacute;. Opravuje sa. Autobus&aacute;r n&aacute;s r&aacute;d priv&iacute;tal. My mu totiž zabezpečujeme pr&aacute;cu. Spoj je veden&yacute; ako vyťažen&yacute;.</p>
<p>Zap&iacute;sal Peter.</p>';
        $this->assertEquals('Jaskyne Úhradu', $values[$formName]['title']);
        $this->assertEquals('Novoročný výstup na Úhrad sme spojili s návštevou jaskýň.', $values[$formName]['summary']);
        $this->assertEquals($content, $values[$formName]['content']);
        $this->assertEquals('2010-01-02T00:00', $values[$formName]['startDate']);
        $this->assertEquals('bezky', $values[$formName]['sportType'][1]);
        $this->assertEquals('zjazdove-lyzovanie', $values[$formName]['sportType'][4]);
        $this->assertEquals('Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie', $values[$formName]['routes'][0]['title']);
        $this->assertEquals(15, $values[$formName]['routes'][0]['length']);
        $this->assertEquals(11, $values[$formName]['routes'][0]['elevation']);


        // edit values
        $values[$formName]['title'] = 'Jaskyne Úhradu1';
        $values[$formName]['summary'] = 'Novoročný výstup na Úhrad sme spojili s návštevou jaskýň1.';
        $values[$formName]['content'] = '<p>Test</p>';
        $values[$formName]['startDate'] = '2010-01-02T00:00:00';
        unset($values[$formName]['sportType'][1]);
        $values[$formName]['sportType'][3] = 'bus';
        $values[$formName]['sportType'][4] = 'zjazdove-lyzovanie';
        $values[$formName]['routes'][0]['title'] = 'Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie1'; //Edit Route #1
        $values[$formName]['routes'][0]['length'] = 20; // edit Route #1
        $values[$formName]['routes'][0]['elevation'] = 21; // edit Route #1
        $values[$formName]['routes'][1]['title'] = 'Podhradie – Opálená skala – Džimova spása – Podhradie'; // Add new Route #2
        $values[$formName]['routes'][1]['length'] = 10; // add new Route #2

        $crawler = $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles()); // save


        $this->assertEquals('/kronika/2010/Jaskyne-Uhradu1', $client->getResponse()->headers->get('location'));
        $this->assertEquals(302, $client->getResponse()->getStatusCode());
        $crawler = $client->followRedirect();

        // checked if new values has been saved
        $this->assertSelectorTextContains('html h1', 'Jaskyne Úhradu1');
        $this->assertEquals('Trasy:', $crawler->filter('#routes > p')->text());
        $this->assertEquals('Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie1 (dĺžka 20 km, prevýšenie 21 m)', $crawler->filterXPath('//*[@id="routes"]/ul/li[1]')->text());
        $this->assertEquals('Podhradie – Opálená skala – Džimova spása – Podhradie (dĺžka 10 km)', $crawler->filterXPath('//*[@id="routes"]/ul/li[2]')->text());

        $link = $crawler->selectLink('Upraviť túto')->link();
        $crawler = $client->click($link); // clik on button Edit

        $this->assertResponseIsSuccessful(); // new page loaded
        $this->assertSelectorTextContains('html h1', 'Upraviť túto kroniku');


        $form = $crawler->selectButton('Uložiť kroniku')->form(); // select form
        $values = $form->getPhpValues();
        $formName = $form->getName();

        // test if content has been changed
        $this->assertEquals('<p>Test</p>', $values[$formName]['content']);

        // set previous values
        $values[$formName]['title'] = 'Jaskyne Úhradu';
        $values[$formName]['summary'] = 'Novoročný výstup na Úhrad sme spojili s návštevou jaskýň.';
        $values[$formName]['content'] = $content;
        $values[$formName]['startDate'] = '2010-01-02T00:00:00';
        $values[$formName]['sportType'][1] = 'bezky';
        unset($values[$formName]['sportType'][3]); // remove one sportType
        $values[$formName]['sportType'][4] = 'zjazdove-lyzovanie';
        $values[$formName]['routes'][0]['title'] = 'Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie';
        $values[$formName]['routes'][0]['length'] = 15;
        $values[$formName]['routes'][0]['elevation'] = 11;
        unset($values[$formName]['routes'][1]); // delete second route (both title and length)

        $crawler = $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertEquals('/kronika/2010/Jaskyne-Uhradu', $client->getResponse()->headers->get('location'));
        $this->assertEquals(302, $client->getResponse()->getStatusCode());

        $crawler = $client->followRedirect();
        $this->assertSelectorTextContains('html h1', 'Jaskyne Úhradu'); // chronicle has the same values as before test
    }

    /** Empty required fields show form errors instead of failing in the entity setters */
    public function testEditWithEmptyRequiredFields(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);

        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $client->loginUser($testUser); // login admin

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $values = $form->getPhpValues();
        $formName = $form->getName();

        $values[$formName]['title'] = '';
        $values[$formName]['routes'][0]['length'] = ''; // route with a title, but without a length
        $values[$formName]['routes'][1] = ['title' => '', 'length' => '5', 'elevation' => '']; // new route without a title

        $crawler = $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertEquals(200, $client->getResponse()->getStatusCode()); // form shown again, nothing saved
        $this->assertSelectorTextContains('html h1', 'Upraviť túto kroniku');
        foreach (['event_chronicle_title', 'event_chronicle_routes_0_length', 'event_chronicle_routes_1_title'] as $field) {
            $this->assertSelectorTextSame('#' . $field . '_error1', 'Táto hodnota by mala byť vyplnená.');
        }

        $client->request('GET', '/kronika/2010/jaskyne-uhradu');
        $this->assertSelectorTextContains('html h1', 'Jaskyne Úhradu'); // chronicle is unchanged
    }

    /** Two chronicles can't have the same photo album: the form says so instead of failing in the database */
    public function testEditWithPhotoAlbumOfAnotherChronicle(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $album = 'https://photos.example.com/album-of-another-chronicle';
        $other = new EventChronicle()
            ->setTitle('Iná kronika')
            ->setSlug(new UnicodeString('ina-kronika'))
            ->setSummary('Iná kronika')
            ->setContent('<p>Iná kronika</p>')
            ->setStartDate(new DateTimeImmutable('2010-02-02'))
            ->setCreatedAt(new DateTimeImmutable('2010-02-03'))
            ->setCreatedBy($testUser)
            ->setPublish(false)
            ->setPhotoAlbumG($album);
        $entityManager->persist($other);
        $entityManager->flush();
        $otherId = $other->getId();

        $client->loginUser($testUser); // login admin

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $form['event_chronicle[photoAlbumG]'] = $album;
        $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode()); // form shown again, nothing saved
        $this->assertSelectorTextSame('#event_chronicle_photoAlbumG_error1', 'Tento album už má iná kronika.');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear(); // forget the rejected values of the form
        $entityManager->remove($entityManager->find(EventChronicle::class, $otherId));
        $entityManager->flush();
    }

    /** A route without a title and a length is not added, the user left the row empty */
    public function testRoutesAreAGroupWithSlovakButtons(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('john.doe@example.com'));

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');
        $this->assertResponseIsSuccessful();

        $routes = $crawler->filter('fieldset.form-group-box > #event_chronicle_routes');
        $this->assertCount(1, $routes);
        $this->assertSame('Pridať trasu', $routes->attr('data-entry-add-label'));
        $this->assertSame('Odstrániť', $routes->attr('data-entry-remove-label'));
        $this->assertGreaterThan(0, $routes->filter('fieldset.form-group-item')->count());
        $this->assertStringContainsString('form-group-item', (string) $routes->attr('data-prototype')); // a route that the button adds
    }

    public function testEditSkipsEmptyRoute(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);

        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $client->loginUser($testUser); // login admin

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');
        foreach (['title', 'length', 'elevation'] as $field) { // the browser lets the user submit an empty route row
            $this->assertNull($crawler->filter('#event_chronicle_routes_0_' . $field)->attr('required'), $field);
        }
        $this->assertStringNotContainsString('required=', $crawler->filter('#event_chronicle_routes')->attr('data-prototype'));
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $values = $form->getPhpValues();
        $formName = $form->getName();

        $values[$formName]['routes'][1] = ['title' => '', 'length' => '', 'elevation' => '12']; // new empty route
        $values[$formName]['routes'][2] = ['title' => ' ', 'length' => '']; // new route with a blank title

        $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertResponseRedirects('/kronika/2010/Jaskyne-Uhradu');
        $crawler = $client->followRedirect();
        $this->assertCount(0, $crawler->filter('#routes ul')); // a list is shown only for more routes
        $this->assertSelectorTextContains(
            '#routes',
            'Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie (dĺžka 15 km, prevýšenie 11 m).',
        );
    }

    public function testCreateDelete(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        
        $testUser = $userRepository->findOneByEmail('john.doe@example.com');
        $client->loginUser($testUser); // login admin

        $crawler = $client->request('GET', '/kronika/2010');
        
        
        $this->assertResponseIsSuccessful();

        $link = $crawler->selectLink('Pridať novú kroniku')->link();
        $crawler = $client->click($link);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('html h1', 'Pridanie novej kroniky');
        
        $buttonCrawlerNode = $crawler->selectButton('Vytvor kroniku');

        $formStartDate = $buttonCrawlerNode->form();
        $formNameStartDate = $formStartDate->getName();

        // set start date in form
        $formStartDate[$formNameStartDate . '[startDate]'] = '2010-01-23 00:00:00';

        $client->submit($formStartDate);


        $this->assertEquals(302, $client->getResponse()->getStatusCode());
        $crawler = $client->followRedirect();
        
        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Vytvoriť novú kroniku');


        // select the form that contains this button
        $form = $crawler->selectButton('Uložiť kroniku')->form();

        $formName = $form->getName();
      
       // $form[$formName . '[sportType][0]']->tick();
       // $form[$formName . '[sportType][3]']->tick();

        $values = $form->getPhpValues();
        $values[$formName]['summary'] = 'Autobusový výlet za snehom. Bežky, zjazdové lyžovanie';
        $values[$formName]['content'] = '<p>Išli sme na bežky, zjazdové lyžovanie.</p><p><b>Odchod:</b> 7,00 od Tesca<br/><b>Príchod:</b> 19,00.</p>';
        $values[$formName]['endDate'] = '2010-01-24T00:00:00';
        $values[$formName]['sportType'][0] = 'peso';
        $values[$formName]['sportType'][1] = 'bus';
        $values[$formName]['routes'][0]['title'] = 'Donovaly - Chopok - Ďumbier a späť';
        $values[$formName]['routes'][0]['length'] = 10;
        $values[$formName]['routes'][1]['title'] = 'Donovaly - Krížna a späť';
        $values[$formName]['routes'][1]['length'] = 20;

        // submits the form with the existing and new values
        $crawler = $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertEquals('/kronika/2010/Vyjazd-za-snehom', $client->getResponse()->headers->get('location'));
        $this->assertEquals(302, $client->getResponse()->getStatusCode());

        $crawler = $client->followRedirect();

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Výjazd za snehom');

        // Check if start date is the same as was set at the beginning
        $this->assertEquals('23. 1. 2010', $crawler->filterXPath('//*[@id="start-date"]')->text());
        $this->assertEquals('24. 1. 2010', $crawler->filterXPath('//*[@id="end-date"]')->text());
        $this->assertEquals('Trasy:', $crawler->filter('#routes > p')->text());
        $this->assertEquals('Donovaly - Chopok - Ďumbier a späť (dĺžka 10 km)', $crawler->filterXPath('//*[@id="routes"]/ul/li[1]')->text());
        $this->assertEquals('Donovaly - Krížna a späť (dĺžka 20 km)', $crawler->filterXPath('//*[@id="routes"]/ul/li[2]')->text());

        $client->submit($crawler->selectButton('Chcem zmazať')->form());
        
        $this->assertEquals(302, $client->getResponse()->getStatusCode());
        $client->followRedirect();

        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('html h1', 'Klubová kronika z roku 2010');
    }

    /**
     * A chronicle for a planned event starts with the routes of the event's invitation.
     * An unchanged route stays shared, an edited one is saved as a new route and the invitation keeps the original.
     */
    public function testCreateFromEventCopiesInvitationRoutes(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $client->loginUser($userRepository->findOneByEmail('john.doe@example.com'));
        $routeRepository = static::getContainer()->get(EventRouteRepository::class);
        $editedTitle = 'Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie';

        $crawler = $client->request('GET', '/kronika/2010/pridat-novu/2010-01-09/add');
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $values = $form->getPhpValues();
        $formName = $form->getName();

        $this->assertEquals('Zimný výstup na Javorový vrch', $values[$formName]['title']);
        $routeTitles = array_column($values[$formName]['routes'], 'title');
        sort($routeTitles);
        $this->assertEquals(['Okolie Tesár, športové hry', $editedTitle], $routeTitles);

        $values[$formName]['summary'] = 'Autobusom pod Javorový vrch';
        $values[$formName]['content'] = '<p>Na vrchole bolo veterno.</p>';
        foreach ($values[$formName]['routes'] as $key => $route) {
            if ($route['title'] === $editedTitle) {
                $values[$formName]['routes'][$key]['length'] = 16; // walked a bit more than planned
            }
        }
        $editedCount = count($routeRepository->findBy(['title' => $editedTitle]));
        $unchangedCount = count($routeRepository->findBy(['title' => 'Okolie Tesár, športové hry']));
        $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertResponseRedirects('/kronika/2010/Zimny-vystup-na-Javorovy-vrch');
        $client->followRedirect();
        $this->assertSelectorTextContains('#routes', $editedTitle . ' (dĺžka 16 km, prevýšenie 11 m)');
        $this->assertSelectorTextContains('#routes', 'Okolie Tesár, športové hry (dĺžka 5 km, prevýšenie 10 m)');

        $client->request('GET', '/pozvanky/2010/Zimny-vystup-na-Javorovy-vrch');
        $this->assertSelectorTextContains('#routes', $editedTitle . ' (dĺžka 15 km');

        $this->assertCount($editedCount + 1, $routeRepository->findBy(['title' => $editedTitle])); // the edited route is a new one
        $this->assertCount($unchangedCount, $routeRepository->findBy(['title' => 'Okolie Tesár, športové hry'])); // the unchanged one is shared
    }

    /** Editing a route that the chronicle shares with invitations does not change it in the invitations */
    public function testEditSharedRouteKeepsInvitationRoute(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $client->loginUser($userRepository->findOneByEmail('john.doe@example.com'));

        $crawler = $client->request('GET', '/kronika/2010/jaskyne-uhradu/edit');
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $values = $form->getPhpValues();
        $formName = $form->getName();
        $values[$formName]['routes'][0]['title'] = 'Podhradie – jaskyne – Úhrad – Podhradie';
        $client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertResponseRedirects('/kronika/2010/Jaskyne-Uhradu');
        $client->followRedirect();
        $this->assertSelectorTextContains('#routes', 'Podhradie – jaskyne – Úhrad – Podhradie (dĺžka 15 km, prevýšenie 11 m).');

        $client->request('GET', '/pozvanky/2011/Gulasove-opojenie-v-Tesaroch');
        $this->assertSelectorTextContains(
            '#routes',
            'Podhradie – Opálená skala – Džimova spása – Úhrad – Podhradie (dĺžka 15 km',
        );
    }

    /** Deleting the only chronicle of a year leads to the chronicle index, the year list would be a 404 */
    public function testDeleteLastChronicleOfYear(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $client->loginUser($userRepository->findOneByEmail('john.doe@example.com'));

        $crawler = $client->request('GET', '/kronika/2030/pridat-novu/2030-05-01/add');
        $form = $crawler->selectButton('Uložiť kroniku')->form();
        $formName = $form->getName();
        $form[$formName . '[title]'] = 'Jediná kronika roka';
        $form[$formName . '[summary]'] = 'Jediná kronika roka 2030';
        $form[$formName . '[content]'] = '<p>Jediná kronika roka 2030</p>';
        $client->submit($form);
        $this->assertResponseRedirects('/kronika/2030/Jedina-kronika-roka');

        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Chcem zmazať')->form());

        $this->assertResponseRedirects('/kronika');
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
    }
}
