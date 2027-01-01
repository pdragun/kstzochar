<?php

declare(strict_types=1);

namespace App\Model;

use App\Entity\Event;
use App\Entity\SportType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** The plan of one year as the form edits it */
final class EventPlan
{
    /** @var array<string, EventPlanRow> Keyed by "e" and the event's id, or by the key the browser gave an added row */
    #[Assert\Valid]
    public array $rows = [];

    /** Whether visitors see the plan; an event added to a public plan is public straight away */
    public readonly bool $published;

    /** Whether the plan has an event that visitors don't see */
    public readonly bool $hasHidden;

    /** The state of the plan the form was opened with, sent back by the form */
    public ?string $version;

    private readonly string $currentVersion;

    /** @param list<Event> $events */
    public function __construct(public readonly int $year, array $events)
    {
        foreach ($events as $event) {
            $this->rows['e' . $event->getId()] = new EventPlanRow($year, $event);
        }
        $this->published = array_any($events, static fn (Event $event): bool => $event->getPublish());
        $this->hasHidden = array_any($events, static fn (Event $event): bool => !$event->getPublish());
        $this->currentVersion = self::versionOf($events);
        $this->version = $this->currentVersion;
    }

    /**
     * Add rows read from pasted text, and drop the added rows that were left empty
     * @param list<EventPlanRow> $rows
     * @return int How many were added; an event the plan already has on that day isn't
     */
    public function addRows(array $rows): int
    {
        $this->rows = array_filter($this->rows, static fn (EventPlanRow $row): bool => $row->event !== null || !$row->isSkipped());
        $added = 0;
        foreach ($rows as $row) {
            if (array_any($this->rows, static fn (EventPlanRow $other): bool => $other->title === $row->title
                && $other->startDate?->format('Y-m-d') === $row->startDate?->format('Y-m-d'))) {
                continue;
            }
            $key = count($this->rows);
            while (isset($this->rows['t' . $key])) {
                $key++;
            }
            $this->rows['t' . $key] = $row;
            $added++;
        }

        return $added;
    }

    /**
     * The form holds the whole year, so saving an outdated page would undo what was saved since: bring back deleted
     * events, add new ones twice (Back, then save again) or restore old dates
     */
    #[Assert\Callback]
    public function validateVersion(ExecutionContextInterface $context): void
    {
        if ($this->version !== $this->currentVersion) {
            $context->buildViolation('plan.changed')->atPath('version')->addViolation();
        }
    }

    /** An article belongs to one event at most (one-to-one) */
    #[Assert\Callback]
    public function validateBlogs(ExecutionContextInterface $context): void
    {
        $used = [];
        foreach ($this->rows as $key => $row) {
            if ($row->blog === null || $row->isSkipped()) {
                continue;
            }
            $blogId = $row->blog->getId();
            if (isset($used[$blogId])) {
                $context->buildViolation('plan.blog_used')->atPath(sprintf('rows[%s].blog', $key))->addViolation();
            }
            $used[$blogId] = true;
        }
    }

    /** @param list<Event> $events */
    private static function versionOf(array $events): string
    {
        $state = [];
        foreach ($events as $event) {
            $sportTypeIds = $event->getSportType()->map(static fn (SportType $sportType): ?int => $sportType->getId())->toArray();
            sort($sportTypeIds);
            $state[$event->getId()] = [
                $event->getTitle(),
                $event->getStartDate()->format('c'),
                $event->getEndDate()?->format('c'),
                $event->getPublish(),
                $event->getBlog()?->getId(),
                $sportTypeIds,
            ];
        }
        ksort($state);

        return hash('xxh128', serialize($state));
    }
}
