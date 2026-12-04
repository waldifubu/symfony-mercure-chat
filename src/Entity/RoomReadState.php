<?php

namespace App\Entity;

use App\Repository\RoomReadStateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The newest message a user has read in a room. Separate from RoomMember
 * because public rooms have no memberships. Rows are written by
 * RoomReadStateRepository::markRead().
 */
#[ORM\Entity(repositoryClass: RoomReadStateRepository::class)]
#[ORM\Table(name: 'room_read_state')]
#[ORM\UniqueConstraint(name: 'uniq_room_read_state', fields: ['room', 'user'])]
class RoomReadState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ChatRoom $room,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        // 0 if the room was opened while it had no messages
        #[ORM\Column]
        private int $lastReadMessageId = 0,
    ) {
    }
}
