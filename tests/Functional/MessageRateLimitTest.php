<?php

namespace App\Tests\Functional;

use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;
use App\Tests\Support\RecordingMercureHub;

final class MessageRateLimitTest extends ChatTestCase
{
    /** Same as under "when@test" in config/packages/rate_limiter.yaml */
    private const LIMIT = 10;

    public function testTooManyMessagesAreRejectedWithoutBeingStoredOrPublished(): void
    {
        $alice = $this->createUser('alice');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);

        $this->loginAs($alice);
        $token = $this->messageToken($lobby);
        for ($i = 1; $i <= self::LIMIT; ++$i) {
            $this->postMessage($lobby, 'Nachricht '.$i, $token);
            self::assertResponseStatusCodeSame(201, 'Nachricht '.$i);
        }

        $this->postMessage($lobby, 'eine zu viel', $token);

        self::assertResponseStatusCodeSame(429);
        $retryAfter = (int) $this->client->getResponse()->headers->get('Retry-After');
        self::assertGreaterThan(0, $retryAfter);
        // The limiter rounds up to full seconds, hence up to 1 s more than the window
        self::assertLessThanOrEqual(11, $retryAfter);
        self::assertSame(self::LIMIT, $this->countMessages());
        self::assertCount(self::LIMIT, RecordingMercureHub::$updates);

        // Reading is still possible
        $this->client->request('GET', '/chat/rooms/'.$lobby->getId().'/messages');
        self::assertResponseIsSuccessful();
    }

    public function testTheLimitAppliesPerUserAcrossAllRooms(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $lobby = $this->createRoom($alice, 'Lobby', RoomVisibility::Public);
        $other = $this->createRoom($alice, 'Andere', RoomVisibility::Public);

        $this->loginAs($alice);
        $token = $this->messageToken($lobby);
        for ($i = 1; $i <= self::LIMIT; ++$i) {
            $this->postMessage($lobby, 'Nachricht '.$i, $token);
        }

        $this->postMessage($other, 'auch hier gesperrt', $token);
        self::assertResponseStatusCodeSame(429);

        // Same IP, different user
        $this->loginAs($bob);
        $this->postMessage($lobby, 'Bob darf noch', $this->messageToken($lobby));
        self::assertResponseStatusCodeSame(201);
    }
}
