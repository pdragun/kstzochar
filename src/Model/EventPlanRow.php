<?php

declare(strict_types=1);

namespace App\Model;

use App\Entity\Blog;
use App\Entity\Event;
use App\Entity\SportType;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** One line of the year's plan as the form edits it; EventPlanEditor writes it to the event */
final class EventPlanRow
{
    public string $title = '';

    public ?DateTimeImmutable $startDate = null;

    public ?DateTimeImmutable $endDate = null;

    /** @var Collection<int, SportType> */
    public Collection $sportTypes;

    /** The multi-day event article the plan links to */
    public ?Blog $blog = null;

    /** An event is deleted only when this is set, never because its row is missing from the request */
    public bool $remove = false;

    public function __construct(public readonly int $year, public readonly ?Event $event = null)
    {
        $this->sportTypes = new ArrayCollection();
        if ($event !== null) {
            $this->title = $event->getTitle();
            $this->startDate = $event->getStartDate();
            $this->endDate = $event->getEndDate();
            $this->sportTypes = new ArrayCollection($event->getSportType()->toArray());
            $this->blog = $event->getBlog();
        }
    }

    /** A row to skip: one marked for removal, or an added one that was left empty */
    public function isSkipped(): bool
    {
        return $this->remove || (
            $this->event === null
            && $this->title === ''
            && $this->startDate === null
            && $this->endDate === null
            && $this->blog === null
            && $this->sportTypes->isEmpty()
        );
    }

    /** Whether the other row of the same event also ends on the same day and has the same transport types */
    public function hasSameDetails(self $other): bool
    {
        return ($this->endDate ?? $this->startDate)?->format('Y-m-d') === ($other->endDate ?? $other->startDate)?->format('Y-m-d')
            && $this->sportTypes->count() === $other->sportTypes->count()
            && $this->sportTypes->forAll(static fn (int $key, SportType $sportType): bool => $other->sportTypes->contains($sportType));
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->isSkipped()) {
            return;
        }

        $validator = $context->getValidator()->inContext($context);
        $validator->atPath('title')->validate($this->title, [new Assert\NotBlank(), new Assert\Length(max: 255)]);
        $validator->atPath('startDate')->validate($this->startDate, new Assert\NotBlank());
        if ($this->startDate === null) {
            return;
        }
        if ((int) $this->startDate->format('Y') !== $this->year) {
            $context->buildViolation('plan.other_year', ['%year%' => (string) $this->year])
                ->atPath('startDate')
                ->addViolation();
        }
        if ($this->endDate !== null && $this->endDate->format('Y-m-d') < $this->startDate->format('Y-m-d')) {
            $context->buildViolation('plan.end_before_start')->atPath('endDate')->addViolation();
        }
    }
}
