<?php

namespace App\Tests\Functional;

use App\Entity\ChatRoom;
use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;
use App\Tests\Support\RecordingMercureHub;
use PHPUnit\Framework\Attributes\DataProvider;

final class ChatRoomTest extends ChatTestCase
{
    #[DataProvider('visibilities')]
    public function testCreatingARoomMakesTheCreatorOwnerAndAnnouncesIt(RoomVisibility $visibility): void
    {
        $alice = $this->createUser('alice');
        $this->loginAs($alice);

        $this->client->request('GET', '/chat');
        $this->client->submitForm('Create room', [
            'chat_room[name]' => 'Kaffeeküche',
            'chat_room[visibility]' => $visibility->value,
        ]);

        $room = $this->entityManager()->getRepository(ChatRoom::class)->findOneBy(['name' => 'Kaffeeküche']);
        self::assertNotNull($room);
        self::assertResponseRedirects('/chat/rooms/'.$room->getId());
        self::assertSame($visibility, $room->getVisibility());
        self::assertSame('alice', $room->getOwner()->getUsername());
        self::assertCount(1, $room->getMembers());

        // A private room is only announced to its creator
        self::assertCount(1, RecordingMercureHub::$updates);
        $update = RecordingMercureHub::$updates[0];
        self::assertSame(RoomVisibility::Private === $visibility, $update['private']);
        self::assertSame(
            [RoomVisibility::Private === $visibility ? $this->userTopic($alice) : self::TOPIC_BASE.'/rooms'],
            $update['topics'],
        );
    }

    public static function visibilities(): iterable
    {
        yield 'öffentlich' => [RoomVisibility::Public];
        yield 'privat' => [RoomVisibility::Private];
    }

    public function testPrivateRoomsAreInvisibleToNonMembers(): void
    {
        $alice = $this->createUser('alice');
        $mallory = $this->createUser('mallory');
        $secret = $this->createRoom($alice, 'Geheimprojekt', RoomVisibility::Private);
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($mallory);
        $token = $this->messageToken($lobby);
        self::assertSelectorTextContains('#sidebar', 'Lobby');
        self::assertSelectorTextNotContains('#sidebar', 'Geheimprojekt');

        $base = '/chat/rooms/'.$secret->getId();
        foreach ([$base, $base.'/messages', $base.'/members'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }

        $this->postMessage($secret, 'Ich schleiche mich ein', $token);
        self::assertResponseStatusCodeSame(404);

        // Invalid input does not reveal that the room exists either
        $this->postMessage($secret, '', $token);
        self::assertResponseStatusCodeSame(404);

        self::assertSame(0, $this->countMessages());
        self::assertSame([], RecordingMercureHub::$updates);
    }

    public function testPublicRoomMessagesArePublishedAsPublicUpdates(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($bob);
        $this->postMessage($lobby, '  Hallo Welt  ', $this->messageToken($lobby));

        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->countMessages());
        self::assertCount(1, RecordingMercureHub::$updates);

        $update = RecordingMercureHub::$updates[0];
        self::assertFalse($update['private']);
        self::assertSame([$this->roomTopic($lobby), self::TOPIC_BASE.'/rooms'], $update['topics']);
        self::assertSame('message.created', $update['data']['type']);
        self::assertSame('Hallo Welt', $update['data']['message']['content']);
        self::assertSame('bob', $update['data']['message']['author']['username']);

        // Signed with the publisher key
        self::assertTrue($this->isSignedBy($update['jwt'], 'publisher'));
        $jwt = $this->decodeJwt($update['jwt']);
        self::assertSame('at+jwt', $jwt['header']['typ']);
        self::assertSame(self::TOPIC_BASE, $jwt['claims']['iss']);
        self::assertContains('http://localhost:3300/.well-known/mercure', (array) $jwt['claims']['aud']);
    }

    public function testPrivateRoomMessagesAreAddressedToMembersOnly(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $this->createUser('mallory');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);

        $this->loginAs($bob);
        $this->postMessage($team, 'Nur für uns', $this->messageToken($team));

        self::assertResponseStatusCodeSame(201);
        $update = RecordingMercureHub::$updates[0];
        self::assertTrue($update['private']);
        self::assertSame([$this->roomTopic($team), $this->userTopic($alice), $this->userTopic($bob)], $update['topics']);
    }

    #[DataProvider('invalidContent')]
    public function testInvalidMessagesAreRejected(string $content): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $this->postMessage($lobby, $content, $this->messageToken($lobby));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->countMessages());
    }

    public static function invalidContent(): iterable
    {
        yield 'leer' => [''];
        yield 'nur Leerzeichen' => ["  \n "];
        yield 'zu lang' => [str_repeat('a', 2001)];
    }

    public function testMessagesNeedAValidCsrfToken(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $this->messageToken($lobby);
        $this->postMessage($lobby, 'untergeschoben', 'falsches-token');

        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertSame(0, $this->countMessages());
    }

    public function testAnUnreachableHubDoesNotLoseTheMessage(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $token = $this->messageToken($lobby);
        RecordingMercureHub::$unavailable = true;
        $this->postMessage($lobby, 'Trotzdem speichern', $token);

        self::assertResponseStatusCodeSame(201);
        self::assertFalse(json_decode($this->client->getResponse()->getContent(), true)['delivered']);
        self::assertSame(1, $this->countMessages());
    }

    public function testMessagesCanBeFetchedAfterAKnownId(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $token = $this->messageToken($lobby);
        $this->postMessage($lobby, 'eins', $token);
        $firstId = json_decode($this->client->getResponse()->getContent(), true)['message']['id'];
        $this->postMessage($lobby, '<b>zwei</b>', $token);

        $this->client->request('GET', '/chat/rooms/'.$lobby->getId().'/messages?after='.$firstId);
        $page = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame(['<b>zwei</b>'], array_column($page['messages'], 'content'));
        self::assertFalse($page['hasMore']);

        // User input is escaped when rendered on the server
        $this->client->request('GET', '/chat/rooms/'.$lobby->getId());
        self::assertStringContainsString('&lt;b&gt;zwei&lt;/b&gt;', $this->client->getResponse()->getContent());
    }
}
