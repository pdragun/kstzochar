<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EventInvitation;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/** @extends ServiceEntityRepository<EventInvitation> */
class EventInvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EventInvitation::class);
    }

    /** @throws NonUniqueResultException */
    public function findByYearSlug(int $year, string $slug): ?EventInvitation
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.slug = :slug')
            ->andWhere('SUBSTRING(p.startDate, 1, 4) = :year')
            ->andWhere('p.publish = :publish')
            ->setParameter('slug', $slug)
            ->setParameter('year', $year)
            ->setParameter('publish', 1)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(); 
    }

    /** @return list<EventInvitation> Up to 20 published upcoming invitations */
    public function findLatest(): array
    {
        $currentDate = new DateTimeImmutable();
        $startDateUntilMidnight = $currentDate->setTime(23, 59, 59);

        $qb = $this->createQueryBuilder('p')
            ->where('p.startDate >= :startDateUntilMidnight')
            ->andWhere('p.publish = 1')
            ->setParameter('startDateUntilMidnight', $startDateUntilMidnight)
            ->orderBy('p.startDate', SortDirection::Ascending)
            ->setMaxResults(20)
            ->getQuery();
        return $qb->getResult();
    }

    /** @return list<EventInvitation> Published invitations that start on or after $since, for the calendar feed */
    public function findForCalendar(DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.location', 'l')
            ->addSelect('l')
            ->leftJoin('p.sportType', 's')
            ->addSelect('s')
            ->leftJoin('p.routes', 'r')
            ->addSelect('r')
            ->where('p.startDate >= :since')
            ->andWhere('p.publish = 1')
            ->setParameter('since', $since)
            ->orderBy('p.startDate', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /** @return list<array<string, mixed>> Published invitations from the year, hydrated as arrays */
    public function findByYear(int $year): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('SUBSTRING(p.startDate, 1, 4) = :year')
            ->andWhere('p.publish = :publish')
            ->setParameter('year', $year)
            ->setParameter('publish', 1)
            ->orderBy('p.startDate', SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();
    }

    /** @return array<int, list<array<string, mixed>>> Invitations grouped by month (1-12), or an empty array */
    public function getPreparedByYear(int $year): array
    {
        $clearResults = [];
        for ($i = 1; $i <= 12; $i++) {
            $clearResults[$i] = [];
        }

        $res = $this->findByYear($year);
        if ($res === []) { //No records
            return [];
        }

        foreach ($res as $event) {
            $month = $event['startDate']->format('n');
            $clearResults[$month][] = $event;
        }

        return $clearResults;
    }

    /** Whether another invitation from the year (by start date) already uses the slug, published or not */
    public function slugExists(int $year, string $slug, ?int $excludeId): bool
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.slug = :slug')
            ->andWhere('SUBSTRING(p.startDate, 1, 4) = :year')
            ->setParameter('slug', $slug)
            ->setParameter('year', $year);
        if ($excludeId !== null) {
            $qb->andWhere('p.id != :excludeId')->setParameter('excludeId', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
