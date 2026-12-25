<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EventInvitationRepository;
use App\Service\EventTime;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\String\AbstractUnicodeString;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: EventInvitationRepository::class)]
#[ORM\Table(name: 'event_invitation')]
class EventInvitation implements EventContent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\Type('string')]
    #[Assert\NotBlank]
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\Type('string')]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\Type('string')]
    #[Assert\NotBlank(message: 'post.blank_summary')]
    private string $summary;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\Type('string')]
    #[Assert\NotBlank(message: 'post.blank_summary')]
    #[Assert\Length(min: 10, minMessage: 'post.too_short_content')]
    private string $content;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Assert\Type('DateTimeImmutable')]
    private ?DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\Type('DateTimeImmutable')]
    private DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Assert\Type('DateTimeImmutable')]
    private ?DateTimeImmutable $endDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\Type('DateTimeImmutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'eventInvitationsCreatedBy')]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\OneToOne(mappedBy: 'eventInvitation', targetEntity: Event::class, cascade: ['persist'])]
    private ?Event $event = null;

    /** @var Collection<int, SportType> */
    #[ORM\ManyToMany(targetEntity: SportType::class, inversedBy: 'eventInvitations')]
    private Collection $sportType;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Assert\Type('bool')]
    private bool $publish = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Assert\Type('DateTimeImmutable')]
    private ?DateTimeImmutable $modifiedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'eventInvitationsAuthorBy')]
    private ?User $authorBy = null;

    /** @var Collection<int, EventRoute> */
    #[ORM\ManyToMany(targetEntity: EventRoute::class, inversedBy: 'eventInvitations', cascade: ['persist'])]
    #[Assert\Valid]
    private Collection $routes;

    #[ORM\ManyToOne(targetEntity: Location::class, inversedBy: 'eventInvitations', cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Location $location = null;

    /** Transport and further departure points, such as "autami, 8:30 zo Súloviec" */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Assert\Type('string')]
    #[Assert\Length(max: 255)]
    private ?string $departureNote = null;

    public function __construct()
    {
         $this->sportType = new ArrayCollection();
         $this->routes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(AbstractUnicodeString $slug): self
    {
        $this->slug = strval($slug);

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(DateTimeImmutable $publishedAt): self
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }


    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): self
    {
        $this->summary = $summary;

        return $this;
    }

    public function getStartDate(): ?DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(DateTimeImmutable $startDate): self
    {
        $this->startDate = $startDate;

        return $this;
    }
    
    public function getEndDate(): ?DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?DateTimeImmutable $endDate): self
    {
        $this->endDate = $endDate;

        return $this;
    }
    
    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function setEvent(?Event $event): self
    {
        $this->event = $event;

        // set (or unset) the owning side of the relation if necessary
        $newEventInvitation = null === $event ? null : $this;
        if ($event->getEventInvitation() !== $newEventInvitation) {
            $event->setEventInvitation($newEventInvitation);
        }

        return $this;
    }

    public function removeEvent(): self
    {
        if($this->event) {
            $this->event->removeEventInvitation();
            $this->event = null;
        }

        return $this;
    }

    /** @return Collection<int, SportType> */
    public function getSportType(): Collection
    {
        return $this->sportType;
    }

    public function addSportType(SportType $sportType): self
    {
        if (!$this->sportType->contains($sportType)) {
            $this->sportType[] = $sportType;
        }

        return $this;
    }

    public function removeSportType(SportType $sportType): self
    {
        if ($this->sportType->contains($sportType)) {
            $this->sportType->removeElement($sportType);
        }

        return $this;
    }

    public function getPublish(): ?bool
    {
        return $this->publish;
    }

    public function setPublish(bool $publish): self
    {
        $this->publish = $publish;

        return $this;
    }

    public function getModifiedAt(): ?DateTimeImmutable
    {
        return $this->modifiedAt;
    }

    public function setModifiedAt(?DateTimeImmutable $modifiedAt): self
    {
        $this->modifiedAt = $modifiedAt;

        return $this;
    }

    public function getAuthorBy(): ?User
    {
        return $this->authorBy;
    }

    public function setAuthorBy(?User $authorBy): self
    {
        $this->authorBy = $authorBy;

        return $this;
    }

    /** @return Collection<int, EventRoute> */
    public function getRoutes(): Collection
    {
        return $this->routes;
    }

    public function addRoute(EventRoute $route): self
    {
        if (!$this->routes->contains($route)) {
            $this->routes[] = $route;
        }

        return $this;
    }

    public function removeRoute(EventRoute $route): self
    {
        if ($this->routes->contains($route)) {
            $this->routes->removeElement($route);
        }

        return $this;
    }

    public function getLocation(): ?Location
    {
        return $this->location;
    }

    public function setLocation(?Location $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getDepartureNote(): ?string
    {
        return $this->departureNote;
    }

    public function setDepartureNote(?string $departureNote): self
    {
        $this->departureNote = $departureNote;

        return $this;
    }

    /** An end at 00:00 on the start day is fine, it only means that no time was set */
    #[Assert\Callback]
    public function validateEndDate(ExecutionContextInterface $context): void
    {
        if ($this->endDate === null || $this->endDate >= $this->startDate) {
            return;
        }
        if (!EventTime::hasTime($this->endDate) && $this->endDate->format('Y-m-d') === $this->startDate->format('Y-m-d')) {
            return;
        }

        $context->buildViolation('invitation.end_before_start')->atPath('endDate')->addViolation();
    }
}
