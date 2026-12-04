<?php

namespace App\Tests\Functional;

use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Entity\User;
use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;

final class UnreadCounterTest extends ChatTestCase
{
    public function testMessagesOfOthersAreCountedUntilTheRoomIsOpened(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $team = $this->createRoom($bob, 'Team', RoomVisibility::Private, $alice);
        $this->createMessage($lobby, $bob);
        $this->createMessage($lobby, $bob);
        $this->createMessage($lobby, $alice);
        $this->createMessage($team, $bob);

        $this->loginAs($alice);
        self::assertSame(2, $this->unreadCount($lobby));
        self::assertSame(1, $this->unreadCount($team));

        $this->client->request('GET', '/chat/rooms/'.$lobby->getId());
        self::assertSelectorNotExists($this->badge($lobby));
        self::assertSame(0, $this->unreadCount($lobby));
        self::assertSame(1, $this->unreadCount($team));
    }

    public function testMessagesReceivedInAnOpenRoomCanBeMarkedAsRead(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $token = $this->messageToken($lobby);
        $first = $this->createMessage($lobby, $bob);
        $second = $this->createMessage($lobby, $bob);
        self::assertSame(2, $this->unreadCount($lobby));

        $this->markRead($lobby, $second, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->unreadCount($lobby));

        // A late request of another tab must not make messages unread again
        $this->markRead($lobby, $first, $token);
        self::assertSame(0, $this->unreadCount($lobby));
    }

    public function testMessagesFromBeforeTheRegistrationAreNotCounted(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $old = $this->createMessage($lobby, $alice);
        $this->entityManager()->getConnection()->executeStatement(
            "UPDATE message SET created_at = '2000-01-01 00:00:00' WHERE id = ?",
            [$old->getId()],
        );

        $this->loginAs($this->createUser('bob'));
        self::assertSame(0, $this->unreadCount($lobby));
    }

    public function testOutsidersCannotMarkAPrivateRoomAsRead(): void
    {
        $alice = $this->createUser('alice');
        $mallory = $this->createUser('mallory');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private);
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $message = $this->createMessage($team, $alice);

        $this->loginAs($mallory);
        $this->markRead($team, $message, $this->messageToken($lobby));

        self::assertResponseStatusCodeSame(404);
    }

    private function createMessage(ChatRoom $room, User $author): Message
    {
        $entityManager = $this->entityManager();
        $message = new Message(
            $entityManager->find(ChatRoom::class, $room->getId()),
            $entityManager->find(User::class, $author->getId()),
            'Hello',
        );
        $entityManager->persist($message);
        $entityManager->flush();

        return $message;
    }

    private function markRead(ChatRoom $room, Message $message, string $token): void
    {
        $this->client->jsonRequest('POST', '/chat/rooms/'.$room->getId().'/read', ['messageId' => $message->getId()], [
            'HTTP_X_CSRF_TOKEN' => $token,
        ]);
    }

    private function unreadCount(ChatRoom $room): int
    {
        $badge = $this->client->request('GET', '/chat/sidebar')->filter($this->badge($room));

        return $badge->count() ? (int) $badge->text() : 0;
    }

    private function badge(ChatRoom $room): string
    {
        return 'a[href="/chat/rooms/'.$room->getId().'"] .unread-count';
    }
}
