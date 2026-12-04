<?php

namespace App\Mercure;

use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Entity\RoomMember;
use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Exception\RuntimeException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publishes all chat events to the Mercure hub.
 *
 * Security model for private rooms: a private update carries the topic of the
 * room (the subscription depends on it) plus the personal topics of all
 * current members (the authorization depends on them). The hub only delivers
 * it to subscribers whose token grants one of these topics. Whoever is removed
 * from the room therefore receives nothing from then on, even if
 * their token is still valid.
 */
final class ChatPublisher
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly Topics $topics,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function messageCreated(Message $message): bool
    {
        $room = $message->getRoom();
        $data = ['type' => 'message.created', 'message' => $message->toArray()];

        if ($room->isPrivate()) {
            return $this->publishToRoom($room, $data);
        }

        // Everyone subscribes to the room list topic and counts unread messages with it
        return $this->publish(new Update([$this->topics->room($room), $this->topics->publicRoomList()], self::encode($data)));
    }

    public function membersChanged(ChatRoom $room): bool
    {
        return $this->publishToRoom($room, ['type' => 'members.changed', 'roomId' => $room->getId()]);
    }

    public function memberAdded(ChatRoom $room, User $user): bool
    {
        return $this->publishToUser($user, ['type' => 'rooms.changed', 'roomId' => $room->getId()]);
    }

    public function memberRemoved(ChatRoom $room, User $user): bool
    {
        return $this->publishToUser($user, ['type' => 'room.removed', 'roomId' => $room->getId()]);
    }

    public function roomCreated(ChatRoom $room): bool
    {
        $data = ['type' => 'rooms.changed', 'roomId' => $room->getId()];

        if ($room->isPrivate()) {
            return $this->publishToUser($room->getOwner(), $data);
        }

        return $this->publish(new Update($this->topics->publicRoomList(), self::encode($data)));
    }

    /**
     * Must be created before deleting, because afterwards the room has neither an ID
     * nor members. Send it with publish() only once the deletion has been saved.
     */
    public function createRoomDeletedUpdate(ChatRoom $room): Update
    {
        $data = ['type' => 'room.removed', 'roomId' => $room->getId()];

        // Public rooms are also listed for everyone who is not in the room
        return $room->isPrivate()
            ? $this->createRoomUpdate($room, $data)
            : new Update([$this->topics->publicRoomList(), $this->topics->room($room)], self::encode($data));
    }

    /**
     * An unreachable hub must not make the action itself fail:
     * the data has already been saved.
     */
    public function publish(Update $update): bool
    {
        try {
            $this->hub->publish($update);

            return true;
        } catch (RuntimeException $exception) {
            $this->logger->error('Could not publish the Mercure update.', ['exception' => $exception]);

            return false;
        }
    }

    private function publishToRoom(ChatRoom $room, array $data): bool
    {
        return $this->publish($this->createRoomUpdate($room, $data));
    }

    private function publishToUser(User $user, array $data): bool
    {
        return $this->publish(new Update($this->topics->user($user), self::encode($data), private: true));
    }

    private function createRoomUpdate(ChatRoom $room, array $data): Update
    {
        $topic = $this->topics->room($room);

        if (!$room->isPrivate()) {
            return new Update($topic, self::encode($data));
        }

        $memberTopics = $room->getMembers()
            ->map(fn (RoomMember $member): string => $this->topics->user($member->getUser()))
            ->getValues();

        return new Update([$topic, ...$memberTopics], self::encode($data), private: true);
    }

    private static function encode(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR);
    }
}
