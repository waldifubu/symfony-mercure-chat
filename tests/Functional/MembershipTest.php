<?php

namespace App\Tests\Functional;

use App\Entity\ChatRoom;
use App\Entity\User;
use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;
use App\Tests\Support\RecordingMercureHub;

final class MembershipTest extends ChatTestCase
{
    public function testOwnerCanInviteAUser(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private);

        $this->loginAs($alice);
        $this->client->request('GET', '/chat/rooms/'.$team->getId());
        $this->client->submitForm('Einladen', ['username' => 'bob']);

        self::assertResponseRedirects('/chat/rooms/'.$team->getId());
        self::assertSame(['alice', 'bob'], $this->memberNames($team));
        // Bob is notified personally
        self::assertSame([$this->userTopic($bob)], RecordingMercureHub::$updates[0]['topics']);
        self::assertTrue(RecordingMercureHub::$updates[0]['private']);

        $this->loginAs($bob);
        $this->client->request('GET', '/chat/rooms/'.$team->getId());
        self::assertResponseIsSuccessful();
    }

    public function testInvitingAnUnknownUserShowsAnError(): void
    {
        $alice = $this->createUser('alice');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private);

        $this->loginAs($alice);
        $this->client->request('GET', '/chat/rooms/'.$team->getId());
        $this->client->submitForm('Einladen', ['username' => 'niemand']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-error', 'Diesen Benutzer gibt es nicht.');
        self::assertSame(['alice'], $this->memberNames($team));
    }

    public function testRemovedMembersLoseAccessAndUpdatesImmediately(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);

        $this->loginAs($alice);
        $crawler = $this->client->request('GET', '/chat/rooms/'.$team->getId());
        $messageToken = $crawler->filter('#message-form')->attr('data-csrf');
        $this->client->submitForm('Entfernen');

        self::assertSame(['alice'], $this->memberNames($team));
        self::assertSame([$this->userTopic($bob)], RecordingMercureHub::$updates[0]['topics']);
        self::assertSame('room.removed', RecordingMercureHub::$updates[0]['data']['type']);

        RecordingMercureHub::reset();
        $this->postMessage($team, 'Bob ist weg', $messageToken);
        self::assertSame([$this->roomTopic($team), $this->userTopic($alice)], RecordingMercureHub::$updates[0]['topics']);

        $this->loginAs($bob);
        $this->client->request('GET', '/chat/rooms/'.$team->getId().'/messages');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAMemberCanLeaveButNotManageOthers(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $carol = $this->createUser('carol');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob, $carol);

        $this->loginAs($bob);
        $crawler = $this->client->request('GET', '/chat/rooms/'.$team->getId());
        self::assertSelectorNotExists('.invite');
        $token = $crawler->filter('#members input[name=_token]')->attr('value');
        $base = '/chat/rooms/'.$team->getId().'/members';

        $this->client->request('POST', $base, ['_token' => $token, 'username' => 'carol']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $base.'/'.$carol->getId().'/remove', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $base.'/'.$alice->getId().'/remove', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $base.'/'.$bob->getId().'/remove', ['_token' => $token]);
        self::assertResponseRedirects('/chat');
        self::assertSame(['alice', 'carol'], $this->memberNames($team));
    }

    public function testTheOwnerCannotLeave(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);

        $this->loginAs($alice);
        $crawler = $this->client->request('GET', '/chat/rooms/'.$team->getId());
        $token = $crawler->filter('#members input[name=_token]')->attr('value');
        $this->client->request('POST', '/chat/rooms/'.$team->getId().'/members/'.$alice->getId().'/remove', ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['alice', 'bob'], $this->memberNames($team));
    }

    public function testMembershipChangesNeedAValidCsrfToken(): void
    {
        $alice = $this->createUser('alice');
        $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private);

        $this->loginAs($alice);
        $this->client->request('POST', '/chat/rooms/'.$team->getId().'/members', ['_token' => 'falsch', 'username' => 'bob']);

        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertSame(['alice'], $this->memberNames($team));
    }

    public function testPublicRoomsHaveNoMemberManagement(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $this->client->request('GET', '/chat/rooms/'.$lobby->getId().'/members');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<string>
     */
    private function memberNames(ChatRoom $room): array
    {
        $this->entityManager()->clear();
        $names = $this->entityManager()->find(ChatRoom::class, $room->getId())
            ->getMembers()
            ->map(static fn ($member): string => $member->getUser()->getUsername())
            ->getValues();
        sort($names);

        return $names;
    }
}
