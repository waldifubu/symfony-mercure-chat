<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Replaces the Mercure hub in tests and records all publish requests.
 * The app still takes the real path, including JWT signing.
 */
final class RecordingMercureHub
{
    /** @var list<array{topics: list<string>, data: array<string, mixed>, private: bool, jwt: string}> */
    public static array $updates = [];

    public static bool $unavailable = false;

    public static function reset(): void
    {
        self::$updates = [];
        self::$unavailable = false;
    }

    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        if (self::$unavailable) {
            return new MockResponse('', ['http_code' => 503]);
        }

        $fields = [];
        foreach (explode('&', $options['body']) as $pair) {
            [$name, $value] = array_map(urldecode(...), explode('=', $pair, 2));
            $fields[$name][] = $value;
        }

        self::$updates[] = [
            'topics' => $fields['topic'],
            'data' => json_decode($fields['data'][0], true, flags: \JSON_THROW_ON_ERROR),
            'private' => isset($fields['private']),
            'jwt' => substr($options['normalized_headers']['authorization'][0], \strlen('Authorization: Bearer ')),
        ];

        return new MockResponse('urn:uuid:test');
    }
}
