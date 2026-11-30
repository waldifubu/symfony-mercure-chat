<?php

namespace App\Repository;

use App\Entity\ChatRoom;
use App\Entity\Message;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * The latest messages of a room in chronological order.
     *
     * @return list<Message>
     */
    public function findLatest(ChatRoom $room, int $limit = 50): array
    {
        $messages = $this->createRoomQuery($room)
            ->orderBy('message.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_reverse($messages);
    }

    /**
     * Messages after a known ID (to catch up after a reconnect).
     *
     * @return list<Message>
     */
    public function findAfter(ChatRoom $room, int $afterId, int $limit = 100): array
    {
        return $this->createRoomQuery($room)
            ->andWhere('message.id > :after')
            ->setParameter('after', $afterId)
            ->orderBy('message.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    private function createRoomQuery(ChatRoom $room): QueryBuilder
    {
        return $this->createQueryBuilder('message')
            ->addSelect('author')
            ->innerJoin('message.author', 'author')
            ->andWhere('message.room = :room')
            ->setParameter('room', $room);
    }
}
