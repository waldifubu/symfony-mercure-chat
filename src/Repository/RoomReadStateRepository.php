<?php

namespace App\Repository;

use App\Entity\ChatRoom;
use App\Entity\RoomReadState;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RoomReadState>
 */
class RoomReadStateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RoomReadState::class);
    }

    /**
     * Marks all messages of the room up to the given ID as read. A single
     * statement, because several tabs of one user may call this at once.
     * The position never moves backwards.
     */
    public function markRead(User $user, ChatRoom $room, int $upToMessageId): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(<<<'SQL'
            INSERT INTO room_read_state (room_id, user_id, last_read_message_id)
            SELECT :room, :user, COALESCE(MAX(id), 0) FROM message WHERE room_id = :room AND id <= :upTo
            ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))
            SQL, ['room' => $room->getId(), 'user' => $user->getId(), 'upTo' => $upToMessageId]);
    }

    /**
     * Messages of other users the user has not read yet. In a room the user
     * never opened, only messages written since the registration count.
     *
     * @param list<ChatRoom> $rooms
     *
     * @return array<int, int> number of messages by room ID, without rooms that have none
     */
    public function countUnread(User $user, array $rooms): array
    {
        if (!$rooms) {
            return [];
        }

        return array_map(intval(...), $this->getEntityManager()->getConnection()->fetchAllKeyValue(<<<'SQL'
            SELECT message.room_id, COUNT(*)
            FROM message
            INNER JOIN app_user reader ON reader.id = :user
            LEFT JOIN room_read_state state ON state.room_id = message.room_id AND state.user_id = reader.id
            WHERE message.room_id IN (:rooms)
              AND message.author_id <> reader.id
              AND (message.id > state.last_read_message_id OR (state.id IS NULL AND message.created_at >= reader.created_at))
            GROUP BY message.room_id
            SQL,
            ['user' => $user->getId(), 'rooms' => array_map(static fn (ChatRoom $room): int => $room->getId(), $rooms)],
            ['rooms' => ArrayParameterType::INTEGER],
        ));
    }
}
