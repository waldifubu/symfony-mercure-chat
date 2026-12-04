<?php

namespace App\Tests\Functional;

use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Entity\RoomMember;
use App\Entity\User;
use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;
use App\Tests\Support\RecordingMercureHub;

final class RoomDeletionTest extends ChatTestCase
{
    public function testOwnerDeletesAPrivateRoomWithItsContent(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $this->createMessage($team, $bob, 'verschwindet');
        $this->createMessage($lobby, $bob, 'bleibt');
        // The entity has no ID anymore after deletion
        $teamId = $team->getId();
        $teamTopic = $this->roomTopic($team);

        $this->loginAs($alice);
        $this->client->request('GET', '/chat/rooms/'.$teamId);
        $this->client->submitForm('Delete permanently');

        self::assertResponseRedirects('/chat');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', '“Team” has been deleted.');
        self::assertSelectorTextNotContains('#sidebar', 'Team');

        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(ChatRoom::class, $teamId));
        self::assertSame(1, $this->countMessages());
        self::assertSame(1, $this->entityManager()->getRepository(RoomMember::class)->count());

        // Only the former members learn about it
        self::assertCount(1, RecordingMercureHub::$updates);
        $update = RecordingMercureHub::$updates[0];
        self::assertTrue($update['private']);
        self::assertSame([$teamTopic, $this->userTopic($alice), $this->userTopic($bob)], $update['topics']);
        self::assertSame(['type' => 'room.removed', 'roomId' => $teamId], $update['data']);

        $this->loginAs($bob);
        $this->client->request('GET', '/chat/rooms/'.$teamId.'/messages');
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingAPublicRoomIsAnnouncedToEveryone(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $lobbyId = $lobby->getId();
        $lobbyTopic = $this->roomTopic($lobby);

        $this->loginAs($alice);
        $this->client->request('GET', '/chat/rooms/'.$lobbyId);
        $this->client->submitForm('Delete permanently');

        self::assertResponseRedirects('/chat');
        $update = RecordingMercureHub::$updates[0];
        self::assertFalse($update['private']);
        self::assertSame([self::TOPIC_BASE.'/rooms', $lobbyTopic], $update['topics']);
        self::assertSame(['type' => 'room.removed', 'roomId' => $lobbyId], $update['data']);
    }

    public function testOnlyTheOwnerMayDelete(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($bob);
        foreach ([$team, $lobby] as $room) {
            $this->client->request('GET', '/chat/rooms/'.$room->getId());
            self::assertSelectorNotExists('.room-delete');

            $this->client->request('POST', '/chat/rooms/'.$room->getId().'/delete');
            self::assertFalse($this->client->getResponse()->isSuccessful());
        }

        self::assertSame(2, $this->countRooms());
        self::assertSame([], RecordingMercureHub::$updates);
    }

    public function testNonMembersCannotTellThatAPrivateRoomExists(): void
    {
        $alice = $this->createUser('alice');
        $mallory = $this->createUser('mallory');
        $secret = $this->createRoom($alice, 'Geheim', RoomVisibility::Private);

        $this->loginAs($mallory);
        $this->client->request('POST', '/chat/rooms/'.$secret->getId().'/delete');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->countRooms());
    }

    public function testDeletionNeedsAValidCsrfTokenAndAPostRequest(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $url = '/chat/rooms/'.$lobby->getId().'/delete';

        $this->loginAs($alice);
        $this->client->request('POST', $url, ['_token' => 'falsch']);
        self::assertFalse($this->client->getResponse()->isSuccessful());

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(405);

        self::assertSame(1, $this->countRooms());
        self::assertSame([], RecordingMercureHub::$updates);
    }

    private function createMessage(ChatRoom $room, User $author, string $content): void
    {
        $this->entityManager()->persist(new Message($room, $author, $content));
        $this->entityManager()->flush();
    }

    private function countRooms(): int
    {
        return $this->entityManager()->getRepository(ChatRoom::class)->count();
    }
}
