<?php

namespace App\Command;

use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Entity\User;
use App\Enum\RoomVisibility;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:demo:seed',
    description: 'Legt Demo-Benutzer und Beispielräume an (nur dev/test)',
)]
final class SeedDemoCommand
{
    /** For local demo accounts only */
    private const DEMO_PASSWORD = 'demo-passwort-123';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            $io->error('Demo-Daten dürfen nur in dev oder test angelegt werden.');

            return Command::FAILURE;
        }

        $names = ['alice', 'bob', 'carol'];
        if (null !== $this->users->findOneBy(['username' => $names])) {
            $io->note('Demo-Benutzer existieren bereits, nichts zu tun.');

            return Command::SUCCESS;
        }

        [$alice, $bob, $carol] = array_map(function (string $name): User {
            $user = new User($name);
            $user->setPassword($this->passwordHasher->hashPassword($user, self::DEMO_PASSWORD));
            $this->entityManager->persist($user);

            return $user;
        }, $names);

        $lobby = new ChatRoom($alice, 'Lobby', RoomVisibility::Public);
        $team = new ChatRoom($alice, 'Team intern', RoomVisibility::Private);
        $team->addMember($bob);

        $this->entityManager->persist($lobby);
        $this->entityManager->persist($team);
        $this->entityManager->persist(new Message($lobby, $carol, 'Hallo zusammen!'));
        $this->entityManager->persist(new Message($team, $alice, 'Diesen Raum sehen nur Alice und Bob.'));
        $this->entityManager->flush();

        $io->success(\sprintf('Angelegt: %s (Passwort: %s)', implode(', ', $names), self::DEMO_PASSWORD));

        return Command::SUCCESS;
    }
}
