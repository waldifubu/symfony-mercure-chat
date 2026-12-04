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
    description: 'Checks keys and access control on the running Mercure hub',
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
            $io->error('No external hub with a subscriber key is configured.');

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
            $results['Subscribing without a token is rejected'] = 401 === $anonymous->getStatusCode();
            $anonymous->cancel();

            // Subscribe to both topics but be authorized for only one
            $stream = $this->httpClient->request('GET', $url.'?'.http_build_query(['match' => $granted]).'&'.http_build_query(['match' => $denied]), [
                'auth_bearer' => $subscriberToken,
                'buffer' => false,
                'timeout' => 5,
                'max_duration' => 15,
            ]);
            $results['Subscriber token is accepted'] = 200 === $stream->getStatusCode();

            $this->hub->publish(new Update($denied, 'denied-'.$run, private: true));
            $this->hub->publish(new Update($granted, 'granted-'.$run, private: true));
            $results['Publisher token is accepted'] = true;

            $received = $this->readUntil($stream, 'granted-'.$run);
            $results['Authorized private update arrives'] = str_contains($received, 'granted-'.$run);
            $results['Private update of others stays hidden'] = !str_contains($received, 'denied-'.$run);
            $stream->cancel();

            $forged = $this->httpClient->request('POST', $url, [
                'auth_bearer' => $subscriberToken,
                'body' => ['topic' => $granted, 'data' => 'forged'],
                'timeout' => 3,
            ]);
            $results['Subscriber token cannot publish'] = \in_array($forged->getStatusCode(), [401, 403], true);
        } catch (\Throwable $exception) {
            $io->error([
                'Check aborted: '.$exception->getMessage(),
                $exception->getPrevious()?->getMessage() ?? 'Is the hub running? docker compose ps',
            ]);

            return Command::FAILURE;
        }

        $io->table(['Check', 'Result'], array_map(
            static fn (string $check, bool $passed): array => [$check, $passed ? 'OK' : 'FAILED'],
            array_keys($results),
            $results,
        ));

        if (\in_array(false, $results, true)) {
            $io->error('The hub does not behave as expected.');

            return Command::FAILURE;
        }

        $io->success('Mercure is set up correctly: '.$url);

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
