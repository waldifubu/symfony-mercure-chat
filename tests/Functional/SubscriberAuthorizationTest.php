<?php

namespace App\Tests\Functional;

use App\Enum\RoomVisibility;
use App\Tests\Support\ChatTestCase;
use Symfony\Component\HttpFoundation\Cookie;

final class SubscriberAuthorizationTest extends ChatTestCase
{
    public function testTheCookieOnlyAllowsReadingTheOwnTopic(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $team = $this->createRoom($alice, 'Team', RoomVisibility::Private, $bob);

        $this->loginAs($bob);
        $this->client->request('GET', '/chat/rooms/'.$team->getId());
        $cookie = $this->mercureCookie();

        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_STRICT, $cookie->getSameSite());
        self::assertSame('/.well-known/mercure', $cookie->getPath());

        $jwt = $this->decodeJwt($cookie->getValue());
        self::assertSame('at+jwt', $jwt['header']['typ']);
        self::assertSame('RS256', $jwt['header']['alg']);
        self::assertSame('user-'.$bob->getId(), $jwt['claims']['sub']);
        self::assertSame(self::TOPIC_BASE, $jwt['claims']['iss']);
        self::assertContains('http://localhost:3300/.well-known/mercure', (array) $jwt['claims']['aud']);
        self::assertLessThanOrEqual(time() + 3601, $jwt['claims']['exp']);
        self::assertGreaterThan(time(), $jwt['claims']['exp']);

        // Exactly one permission: subscribe to the own topic, publish nothing
        self::assertSame([[
            'type' => 'https://mercure.rocks/authorization-detail',
            'actions' => ['subscribe'],
            'topics' => [['match' => $this->userTopic($bob)]],
        ]], $jwt['claims']['authorization_details']);
    }

    public function testSubscriberTokensUseTheirOwnKey(): void
    {
        $this->loginAs($this->createUser('alice'));
        $this->client->request('GET', '/chat/mercure-auth');

        self::assertResponseIsSuccessful();
        self::assertSame(['expiresIn' => 3600], json_decode($this->client->getResponse()->getContent(), true));

        $token = $this->mercureCookie()->getValue();
        self::assertTrue($this->isSignedBy($token, 'subscriber'));
        self::assertFalse($this->isSignedBy($token, 'publisher'));
        // The token is never exposed to JavaScript
        self::assertStringNotContainsString($token, $this->client->getResponse()->getContent());
    }

    private function mercureCookie(): Cookie
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ('mercure_access_token' === $cookie->getName()) {
                return $cookie;
            }
        }

        self::fail('Es wurde kein Mercure-Cookie gesetzt.');
    }
}
