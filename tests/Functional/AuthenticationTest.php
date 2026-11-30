<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\ChatTestCase;

final class AuthenticationTest extends ChatTestCase
{
    public function testAnonymousVisitorsAreSentToTheLogin(): void
    {
        foreach (['/chat', '/chat/rooms/1', '/chat/rooms/1/messages', '/chat/mercure-auth'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('http://localhost/login', message: $url);
        }
    }

    public function testRegistrationCreatesAHashedAccountAndLogsIn(): void
    {
        $this->client->request('GET', '/register');
        $this->client->submitForm('Konto anlegen', [
            'registration[username]' => 'neu.hier',
            'registration[plainPassword][first]' => self::PASSWORD,
            'registration[plainPassword][second]' => self::PASSWORD,
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.topbar', 'neu.hier');

        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => 'neu.hier']);
        self::assertNotNull($user);
        self::assertNotSame(self::PASSWORD, $user->getPassword());
        self::assertTrue(password_verify(self::PASSWORD, $user->getPassword()));
    }

    public function testRegistrationRejectsATakenUsernameAndAShortPassword(): void
    {
        $this->createUser('alice');

        $this->client->request('GET', '/register');
        $this->client->submitForm('Konto anlegen', [
            'registration[username]' => 'alice',
            'registration[plainPassword][first]' => 'kurz',
            'registration[plainPassword][second]' => 'kurz',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Dieser Benutzername ist bereits vergeben.');
        self::assertSelectorTextContains('main', 'mindestens 10 Zeichen');
        self::assertSame(1, $this->entityManager()->getRepository(User::class)->count());
    }

    public function testLoginAndLogout(): void
    {
        $this->createUser('alice');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Anmelden', ['_username' => 'alice', '_password' => self::PASSWORD]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.topbar', 'alice');
        self::assertNotNull($this->client->getCookieJar()->get('mercure_access_token', '/.well-known/mercure', 'localhost'));

        $this->client->submitForm('Abmelden');
        self::assertResponseRedirects();
        // Logging out removes the Mercure cookie as well
        self::assertNull($this->client->getCookieJar()->get('mercure_access_token', '/.well-known/mercure', 'localhost'));

        $this->client->request('GET', '/chat');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $username = 'user-'.bin2hex(random_bytes(4));
        $this->createUser($username);

        $this->client->request('GET', '/login');
        $this->client->submitForm('Anmelden', ['_username' => $username, '_password' => 'falsches-passwort']);
        $this->client->followRedirect();

        self::assertSelectorExists('.flash-error');
        $this->client->request('GET', '/chat');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoopbackAddressIsRedirectedToLocalhost(): void
    {
        $this->client->request('GET', 'http://127.0.0.1:8000/login', server: ['HTTP_HOST' => '127.0.0.1:8000']);

        self::assertResponseRedirects('http://localhost:8000/login');
    }
}
