<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Blog;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/** @extends ServiceEntityRepository<Blog> */
class BlogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Blog::class);
    }

    /**
     * Get Blog from section with the lowest createdAt date
     * @throws NonUniqueResultException
     */
    public function findLatestByBlogSectionId(int $sectionId): ?Blog
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.publish = 1')
            ->andWhere('b.section = :sectionId')
            ->setParameter('sectionId', $sectionId)
            ->orderBy('b.id', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Get Blog from section with the latest by start date
     * @throws NonUniqueResultException
     */
    public function findLatestByBlogSectionIdStartDate(int $sectionId): ?Blog
    {

        $currentDate = new DateTimeImmutable();
        $startDateUntilMidnight = $currentDate->setTime(23, 59, 59);

        return $this->createQueryBuilder('b')
            ->where('b.startDate >= :startDateUntilMidnight')
            ->andWhere('b.publish = 1')
            ->andWhere('b.section = :sectionId')
            ->setParameter('sectionId', $sectionId)
            ->setParameter('startDateUntilMidnight', $startDateUntilMidnight)
            ->orderBy('b.startDate', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<array<string, mixed>> */
    public function findAllByBlogSectionId(int $sectionId): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.publish = 1')
            ->andWhere('b.section = :sectionId')
            ->setParameter('sectionId', $sectionId)
            ->orderBy('b.createdAt', SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();
    }

    /** @return list<array<string, mixed>> */
    public function findAllByBlogSectionIdOrderByStartDate(int $sectionId): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.publish = 1')
            ->andWhere('b.section = :sectionId')
            ->setParameter('sectionId', $sectionId)
            ->orderBy('b.startDate', SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Articles the plan of the year can link to: published multi-day events that no planned event has yet, and those
     * already linked from the year. The events are joined, as Doctrine would load each one with its own query.
     * @return list<Blog> Newest first
     */
    public function findForPlan(int $year): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('e')
            ->join('b.section', 's')
            ->leftJoin('b.event', 'e')
            ->where('(s.slug = :slug AND b.publish = 1 AND e.id IS NULL) OR SUBSTRING(e.startDate, 1, 4) = :year')
            ->setParameter('slug', 'viacdnove-akcie')
            ->setParameter('year', $year)
            ->addOrderBy('b.createdAt', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /** @return array<int, list<array<string, mixed>>> Blogs grouped by year of creation */
    public function getPreparedByYear(int $sectionId): array
    {
        $clearResults = [];

        $res = $this->findAllByBlogSectionId($sectionId);
        foreach ($res as $blog) {
            $year = $blog['createdAt']->format('Y');
            $clearResults[$year][] = $blog;
        }

        return $clearResults;
    }

    /** @return array<int, list<array<string, mixed>>> Blogs grouped by year of the start date (or of creation when there is no start date), newest first */
    public function getPreparedByYearStartDate(int $sectionId): array
    {
        $clearResults = [];
        $res = $this->findAllByBlogSectionIdOrderByStartDate($sectionId);
        foreach ($res as $blog) {
            $year = ($blog['startDate'] ?? $blog['createdAt'])->format('Y');
            $clearResults[$year][] = $blog;
        }
        krsort($clearResults);

        return $clearResults;
    }

    /** @throws NonUniqueResultException */
    public function findBySectionYearSlug(int $sectionId, int $year, string $slug): ?Blog
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.section = :sectionId')
            ->andWhere('b.slug = :slug')
            ->andWhere('SUBSTRING(b.createdAt, 1, 4) = :year')
            ->andWhere('b.publish = :publish')
            ->setParameter('sectionId', $sectionId)
            ->setParameter('slug', $slug)
            ->setParameter('year', $year)
            ->setParameter('publish', 1)
            ->orderBy('b.createdAt', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Whether another blog from the section and year (by creation date) already uses the slug, published or not */
    public function slugExists(int $sectionId, int $year, string $slug, ?int $excludeId): bool
    {
        $qb = $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->andWhere('b.slug = :slug')
            ->andWhere('b.section = :sectionId')
            ->andWhere('SUBSTRING(b.createdAt, 1, 4) = :year')
            ->setParameter('slug', $slug)
            ->setParameter('sectionId', $sectionId)
            ->setParameter('year', $year);
        if ($excludeId !== null) {
            $qb->andWhere('b.id != :excludeId')->setParameter('excludeId', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
