<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\EventRoute;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class EventRouteTest extends KernelTestCase
{
    /** Production has route titles longer than 255 characters */
    public function testLongTitleIsStoredWhole(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $title = str_repeat('Podhradie – Úhrad – ', 20);
        $route = new EventRoute()->setTitle($title)->setLength(15);
        $entityManager->persist($route);
        $entityManager->flush();
        $id = $route->getId();
        $entityManager->clear();

        $saved = $entityManager->find(EventRoute::class, $id);
        $this->assertInstanceOf(EventRoute::class, $saved);
        $savedTitle = $saved->getTitle();
        $entityManager->remove($saved);
        $entityManager->flush();

        $this->assertSame($title, $savedTitle);
    }
}
