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
    description: 'Generates the RSA key pairs for Mercure (publisher and subscriber)',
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
        #[Option(description: 'Overwrite existing keys')]
        bool $force = false,
    ): int {
        $keyFiles = [$this->publisherKeyFile, $this->subscriberKeyFile];
        $existing = array_filter($keyFiles, $this->filesystem->exists(...));

        if ([] !== $existing && !$force) {
            if (\count($existing) < \count($keyFiles)) {
                $io->error('Only some of the keys exist. Use --force to generate them again.');

                return Command::FAILURE;
            }

            $io->note('The keys already exist. Use --force to generate them again.');

            return Command::SUCCESS;
        }

        $passphrase = $this->passphrase;
        if ('' === $passphrase) {
            $passphrase = bin2hex(random_bytes(32));
            $this->storePassphrase($passphrase);
            $io->text('New passphrase stored in .env.local (MERCURE_JWT_PASSPHRASE).');
        }

        foreach ($keyFiles as $keyFile) {
            $this->keyGenerator->generate($keyFile, $passphrase);
            $io->text(\sprintf('Generated: %s and %s', $keyFile, KeyGenerator::publicKeyFile($keyFile)));
        }

        $io->success('Keys generated. (Re)start the hub: docker compose up -d --force-recreate mercure');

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
