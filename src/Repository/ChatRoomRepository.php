<?php

namespace App\Repository;

use App\Entity\ChatRoom;
use App\Entity\User;
use App\Enum\RoomVisibility;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChatRoom>
 */
class ChatRoomRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatRoom::class);
    }

    /**
     * @return list<ChatRoom>
     */
    public function findPublic(): array
    {
        return $this->findBy(
            ['visibility' => RoomVisibility::Public],
            ['name' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending],
        );
    }

    /**
     * @return list<ChatRoom>
     */
    public function findPrivateFor(User $user): array
    {
        return $this->createQueryBuilder('room')
            ->innerJoin('room.members', 'membership')
            ->andWhere('membership.user = :user')
            ->andWhere('room.visibility = :visibility')
            ->setParameter('user', $user)
            ->setParameter('visibility', RoomVisibility::Private)
            ->orderBy('room.name', \SortDirection::Ascending)
            ->addOrderBy('room.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
