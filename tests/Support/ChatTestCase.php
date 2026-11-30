<?php

namespace App\Tests\Support;

use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Entity\User;
use App\Enum\RoomVisibility;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class ChatTestCase extends WebTestCase
{
    protected const PASSWORD = 'test-passwort-123';
    protected const TOPIC_BASE = 'https://mercure-chat.localhost';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['HTTP_HOST' => 'localhost']);
        RecordingMercureHub::reset();
        // Login and message counters must not carry over into the next test
        static::getContainer()->get('cache.rate_limiter')->clear();

        $connection = $this->entityManager()->getConnection();
        self::assertStringEndsWith('_test', (string) $connection->getDatabase(), 'Tests dürfen nur die Testdatenbank leeren.');
        foreach (['message', 'room_member', 'chat_room', 'app_user'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function createUser(string $username): User
    {
        $user = new User($username);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    protected function createRoom(User $owner, string $name, RoomVisibility $visibility, User ...$members): ChatRoom
    {
        $room = new ChatRoom($owner, $name, $visibility);
        foreach ($members as $member) {
            $room->addMember($member);
        }
        $this->entityManager()->persist($room);
        $this->entityManager()->flush();

        return $room;
    }

    protected function loginAs(User $user): void
    {
        // Reload: after a request the original instance is detached
        $this->client->loginUser($this->entityManager()->find(User::class, $user->getId()));
    }

    /** The CSRF token for sending is the same per session, regardless of the room. */
    protected function messageToken(ChatRoom $visibleRoom): string
    {
        $crawler = $this->client->request('GET', '/chat/rooms/'.$visibleRoom->getId());
        self::assertResponseIsSuccessful();

        return $crawler->filter('#message-form')->attr('data-csrf');
    }

    protected function postMessage(ChatRoom $room, string $content, string $token): void
    {
        $this->client->jsonRequest('POST', '/chat/rooms/'.$room->getId().'/messages', ['content' => $content], [
            'HTTP_X_CSRF_TOKEN' => $token,
        ]);
    }

    protected function countMessages(): int
    {
        return $this->entityManager()->getRepository(Message::class)->count();
    }

    protected function userTopic(User $user): string
    {
        return self::TOPIC_BASE.'/users/'.$user->getId();
    }

    protected function roomTopic(ChatRoom $room): string
    {
        return self::TOPIC_BASE.'/rooms/'.$room->getId();
    }

    /**
     * @return array{header: array<string, mixed>, claims: array<string, mixed>}
     */
    protected function decodeJwt(string $jwt): array
    {
        [$header, $claims] = array_map(
            static fn (string $part): array => json_decode(base64_decode(strtr($part, '-_', '+/')), true, flags: \JSON_THROW_ON_ERROR),
            \array_slice(explode('.', $jwt), 0, 2),
        );

        return ['header' => $header, 'claims' => $claims];
    }

    protected function isSignedBy(string $jwt, string $keyName): bool
    {
        [$header, $claims, $signature] = explode('.', $jwt);
        $publicKey = file_get_contents(static::getContainer()->getParameter('kernel.project_dir').'/var/test-jwt/'.$keyName.'.pub');

        return 1 === openssl_verify($header.'.'.$claims, base64_decode(strtr($signature, '-_', '+/')), $publicKey, \OPENSSL_ALGO_SHA256);
    }
}
