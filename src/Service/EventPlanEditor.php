<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Event;
use App\Entity\User;
use App\Model\EventPlan;
use App\Model\EventPlanRow;
use App\Repository\EventRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

/** Loading and saving the plan of a whole year, the plan's counterpart of EventContentEditor */
final readonly class EventPlanEditor
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Target('content.cache')]
        private CacheItemPoolInterface $contentCache,
        private EventRepository $eventRepository,
    ) {
    }

    public function load(int $year): EventPlan
    {
        return new EventPlan($year, $this->eventRepository->findAllByYear($year));
    }

    /**
     * Save the submitted rows. Events without a row stay as they are.
     * @param bool $publish Show the events of all submitted rows to visitors, also those hidden until now
     */
    public function save(EventPlan $plan, User $user, bool $publish): void
    {
        $this->entityManager->wrapInTransaction(function () use ($plan, $user, $publish): void {
            // Free the articles first: the column is unique, so an article can't move to another event in one flush
            foreach ($plan->rows as $row) {
                if ($row->event !== null && ($row->remove || $row->event->getBlog() !== $row->blog)) {
                    $row->event->getBlog()?->removeEvent();
                }
            }
            $this->entityManager->flush();

            $now = new DateTimeImmutable();
            foreach ($plan->rows as $row) {
                if ($row->remove) {
                    $this->remove($row);
                } elseif (!$row->isSkipped()) {
                    $this->write($row, $user, $publish || $plan->published, $publish, $now);
                }
            }
        });

        $this->contentCache->clear();
    }

    /** The invitation and the chronicle stay, they only lose the link to the plan */
    private function remove(EventPlanRow $row): void
    {
        if ($row->event === null) {
            return;
        }
        $row->event->getEventInvitation()?->removeEvent();
        $row->event->getEventChronicle()?->removeEvent();
        $this->entityManager->remove($row->event);
    }

    private function write(EventPlanRow $row, User $user, bool $publishNew, bool $publishAll, DateTimeImmutable $now): void
    {
        $event = $row->event;
        if ($event === null) {
            $event = new Event();
            $event->setCreatedBy($user);
            $event->setCreatedAt($now);
            $event->setPublish(false);
        }

        $event->setTitle($row->title);
        if ($row->startDate !== null) {
            $event->setStartDate($this->keepTime($row->event?->getStartDate(), $row->startDate));
        }
        $event->setEndDate($row->endDate === null ? null : $this->keepTime($row->event?->getEndDate(), $row->endDate));

        foreach ($event->getSportType()->toArray() as $sportType) {
            if (!$row->sportTypes->contains($sportType)) {
                $event->removeSportType($sportType);
            }
        }
        foreach ($row->sportTypes as $sportType) {
            $event->addSportType($sportType);
        }

        if ($row->blog !== $event->getBlog()) {
            $row->blog?->setEvent($event);
        }

        if (!$event->getPublish() && ($publishAll || ($row->event === null && $publishNew))) {
            $event->setPublish(true);
            $event->setPublishedAt($now);
        }

        $this->entityManager->persist($event);
    }

    /** The form edits only the day, so an unchanged day keeps its time, which older events may have */
    private function keepTime(?DateTimeImmutable $old, DateTimeImmutable $new): DateTimeImmutable
    {
        return $old !== null && $old->format('Y-m-d') === $new->format('Y-m-d') ? $old : $new;
    }
}
