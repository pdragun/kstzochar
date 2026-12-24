<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Service\EventTime;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The footer of every page */
class FooterTest extends WebTestCase
{
    public function testCopyrightEndsWithCurrentYear(): void
    {
        $crawler = static::createClient()->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $year = new DateTimeImmutable('now', new DateTimeZone(EventTime::TIMEZONE))->format('Y');
        $this->assertSame("© 2003 – {$year} KST Žochár Topoľčany", $crawler->filter('footer p')->first()->text());
    }
}
