<?php

namespace App\Entity;

use App\Enum\RoomVisibility;
use App\Repository\ChatRoomRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ChatRoomRepository::class)]
#[ORM\Table(name: 'chat_room')]
#[ORM\Index(name: 'idx_chat_room_visibility', fields: ['visibility'])]
class ChatRoom
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Bitte einen Namen eingeben.')]
    #[Assert\Length(min: 2, max: 60)]
    private string $name = '';

    #[ORM\Column(length: 10, enumType: RoomVisibility::class)]
    private RoomVisibility $visibility = RoomVisibility::Public;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $owner;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * Memberships are only relevant for private rooms.
     *
     * @var Collection<int, RoomMember>
     */
    #[ORM\OneToMany(targetEntity: RoomMember::class, mappedBy: 'room', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['joinedAt' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $members;

    public function __construct(User $owner, string $name = '', RoomVisibility $visibility = RoomVisibility::Public)
    {
        $this->owner = $owner;
        $this->name = $name;
        $this->visibility = $visibility;
        $this->createdAt = new \DateTimeImmutable();
        $this->members = new ArrayCollection();
        $this->addMember($owner);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getVisibility(): RoomVisibility
    {
        return $this->visibility;
    }

    public function setVisibility(RoomVisibility $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function isPrivate(): bool
    {
        return RoomVisibility::Private === $this->visibility;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, RoomMember>
     */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function isMember(User $user): bool
    {
        return null !== $this->findMember($user);
    }

    /**
     * @return bool false if the user is already a member
     */
    public function addMember(User $user): bool
    {
        if ($this->isMember($user)) {
            return false;
        }

        $this->members->add(new RoomMember($this, $user));

        return true;
    }

    /**
     * @return bool false if the user is not a member
     */
    public function removeMember(User $user): bool
    {
        if ($user === $this->owner) {
            throw new \LogicException('Der Eigentümer kann nicht aus seinem Raum entfernt werden.');
        }

        $member = $this->findMember($user);

        return null !== $member && $this->members->removeElement($member);
    }

    private function findMember(User $user): ?RoomMember
    {
        return $this->members->findFirst(
            static fn (int $key, RoomMember $member): bool => $member->getUser() === $user
        );
    }
}
