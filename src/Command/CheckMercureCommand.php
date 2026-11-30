<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Mercure\RemoteHubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Verifies against the running hub that keys, claims and access control are correct.
 */
#[AsCommand(
    name: 'app:mercure:check',
    description: 'Prüft Schlüssel und Zugriffsschutz am laufenden Mercure-Hub',
)]
final class CheckMercureCommand
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!$this->hub instanceof RemoteHubInterface || null === $factory = $this->hub->getFactory()) {
            $io->error('Es ist kein externer Hub mit Subscriber-Schlüssel konfiguriert.');

            return Command::FAILURE;
        }

        $run = bin2hex(random_bytes(6));
        $granted = 'https://mercure-chat.localhost/check/'.$run.'/granted';
        $denied = 'https://mercure-chat.localhost/check/'.$run.'/denied';
        $subscriberToken = $factory->create(
            [new Grant([Grant::ACTION_SUBSCRIBE], [$granted])],
            ['exp' => new \DateTimeImmutable('+1 minute')],
        );
        $url = $this->hub->getUrl();
        $results = [];

        try {
            $anonymous = $this->httpClient->request('GET', $url, ['query' => ['match' => $granted], 'timeout' => 3]);
            $results['Abonnieren ohne Token wird abgelehnt'] = 401 === $anonymous->getStatusCode();
            $anonymous->cancel();

            // Subscribe to both topics but be authorized for only one
            $stream = $this->httpClient->request('GET', $url.'?'.http_build_query(['match' => $granted]).'&'.http_build_query(['match' => $denied]), [
                'auth_bearer' => $subscriberToken,
                'buffer' => false,
                'timeout' => 5,
                'max_duration' => 15,
            ]);
            $results['Subscriber-Token wird akzeptiert'] = 200 === $stream->getStatusCode();

            $this->hub->publish(new Update($denied, 'denied-'.$run, private: true));
            $this->hub->publish(new Update($granted, 'granted-'.$run, private: true));
            $results['Publisher-Token wird akzeptiert'] = true;

            $received = $this->readUntil($stream, 'granted-'.$run);
            $results['Berechtigtes privates Update kommt an'] = str_contains($received, 'granted-'.$run);
            $results['Fremdes privates Update bleibt verborgen'] = !str_contains($received, 'denied-'.$run);
            $stream->cancel();

            $forged = $this->httpClient->request('POST', $url, [
                'auth_bearer' => $subscriberToken,
                'body' => ['topic' => $granted, 'data' => 'forged'],
                'timeout' => 3,
            ]);
            $results['Subscriber-Token darf nicht publizieren'] = \in_array($forged->getStatusCode(), [401, 403], true);
        } catch (\Throwable $exception) {
            $io->error([
                'Prüfung abgebrochen: '.$exception->getMessage(),
                $exception->getPrevious()?->getMessage() ?? 'Läuft der Hub? docker compose ps',
            ]);

            return Command::FAILURE;
        }

        $io->table(['Prüfung', 'Ergebnis'], array_map(
            static fn (string $check, bool $passed): array => [$check, $passed ? 'OK' : 'FEHLER'],
            array_keys($results),
            $results,
        ));

        if (\in_array(false, $results, true)) {
            $io->error('Der Hub verhält sich nicht wie erwartet.');

            return Command::FAILURE;
        }

        $io->success('Mercure ist korrekt eingerichtet: '.$url);

        return Command::SUCCESS;
    }

    private function readUntil(ResponseInterface $response, string $needle): string
    {
        $buffer = '';
        foreach ($this->httpClient->stream($response, 5) as $chunk) {
            if ($chunk->isTimeout()) {
                break;
            }

            $buffer .= $chunk->getContent();
            if (str_contains($buffer, $needle) || $chunk->isLast()) {
                break;
            }
        }

        return $buffer;
    }
}
