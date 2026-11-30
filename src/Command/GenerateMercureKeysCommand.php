<?php

namespace App\Command;

use App\Mercure\KeyGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(
    name: 'app:mercure:generate-keys',
    description: 'Erzeugt die RSA-Schlüsselpaare für Mercure (Publisher und Subscriber)',
)]
final class GenerateMercureKeysCommand
{
    public function __construct(
        private readonly KeyGenerator $keyGenerator,
        #[Autowire('%env(resolve:MERCURE_PUBLISHER_KEY_FILE)%')]
        private readonly string $publisherKeyFile,
        #[Autowire('%env(resolve:MERCURE_SUBSCRIBER_KEY_FILE)%')]
        private readonly string $subscriberKeyFile,
        #[Autowire('%env(MERCURE_JWT_PASSPHRASE)%')]
        private readonly string $passphrase,
        #[Autowire('%kernel.project_dir%/.env.local')]
        private readonly string $localEnvFile,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Vorhandene Schlüssel überschreiben')]
        bool $force = false,
    ): int {
        $keyFiles = [$this->publisherKeyFile, $this->subscriberKeyFile];
        $existing = array_filter($keyFiles, $this->filesystem->exists(...));

        if ([] !== $existing && !$force) {
            if (\count($existing) < \count($keyFiles)) {
                $io->error('Nur ein Teil der Schlüssel ist vorhanden. Mit --force neu erzeugen.');

                return Command::FAILURE;
            }

            $io->note('Die Schlüssel existieren bereits. Mit --force neu erzeugen.');

            return Command::SUCCESS;
        }

        $passphrase = $this->passphrase;
        if ('' === $passphrase) {
            $passphrase = bin2hex(random_bytes(32));
            $this->storePassphrase($passphrase);
            $io->text('Neue Passphrase in .env.local gespeichert (MERCURE_JWT_PASSPHRASE).');
        }

        foreach ($keyFiles as $keyFile) {
            $this->keyGenerator->generate($keyFile, $passphrase);
            $io->text(\sprintf('Erzeugt: %s und %s', $keyFile, KeyGenerator::publicKeyFile($keyFile)));
        }

        $io->success('Schlüssel erzeugt. Hub (neu) starten: docker compose up -d --force-recreate mercure');

        return Command::SUCCESS;
    }

    private function storePassphrase(string $passphrase): void
    {
        $content = $this->filesystem->exists($this->localEnvFile) ? $this->filesystem->readFile($this->localEnvFile) : '';
        $line = 'MERCURE_JWT_PASSPHRASE='.$passphrase;

        $content = preg_replace('/^MERCURE_JWT_PASSPHRASE=.*$/m', $line, $content, -1, $count);
        if (0 === $count) {
            $content = ('' === $content ? '' : rtrim($content)."\n").$line."\n";
        }

        $this->filesystem->dumpFile($this->localEnvFile, $content);
    }
}
