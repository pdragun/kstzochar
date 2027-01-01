<?php

declare(strict_types=1);

namespace App\Model;

use App\Entity\Event;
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

    /** @param list<Event> $events */
    public function __construct(public readonly int $year, array $events)
    {
        foreach ($events as $event) {
            $this->rows['e' . $event->getId()] = new EventPlanRow($year, $event);
        }
        $this->published = array_any($events, static fn (Event $event): bool => $event->getPublish());
        $this->hasHidden = array_any($events, static fn (Event $event): bool => !$event->getPublish());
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
}
