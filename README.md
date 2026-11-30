# Mercure Chat

Real-time chat with **Symfony 8.2**, **PHP 8.5**, **Doctrine ORM**,
**MariaDB 11.8** and a **Mercure hub** (1.1, protocol 1.0) in Docker.

- Registration, login, logout (with throttling of failed login attempts)
- Public rooms for all logged-in users
- Private rooms with inviting, removing and leaving
- Deleting rooms (owner only)
- Access control based on RSA-signed JWTs

The user interface is in German.

## Requirements

- PHP 8.5+ with the extensions `apcu`, `curl`, `fileinfo`, `intl`,
  `mbstring`, `openssl`, `pdo_mysql`, `sodium` and `zip` (enable them in
  `php.ini`). `apcu` is the application cache (`config/packages/cache.yaml`);
  the console and the tests additionally need `apc.enable_cli=1`.
- Composer
- Docker with Compose
- Symfony CLI

The Symfony CLI picks the PHP version based on the `.php-version` file. That is
why the commands below use `symfony composer` and `symfony console`; a bare
`php` or `composer` takes the first PHP found in the `PATH`.

Update the Symfony packages with
`symfony composer update "symfony/*" --with-all-dependencies`. 8.2 is not an
LTS release.

## Setup

The order matters: the hub only starts once the keys exist.

```powershell
symfony composer install
```

```powershell
symfony console app:mercure:generate-keys
```

```powershell
docker compose up -d --wait
```

```powershell
symfony console doctrine:migrations:migrate --no-interaction
```

```powershell
symfony console app:demo:seed
```

```powershell
symfony server:start -d
```

Then open **<http://localhost:8000>**.

Demo accounts (local only): `alice`, `bob`, `carol`, password `demo-passwort-123`.
`Team intern` is private (Alice and Bob), `Lobby` is public. Use a second browser
or a private window to try it out.

| Service | Address                                      |
|---------|----------------------------------------------|
| App     | <http://localhost:8000>                      |
| Mercure | `http://localhost:3300/.well-known/mercure`  |
| MariaDB | `127.0.0.1:3307`, database/user `app`        |

Ports and addresses are defined in `.env` (used by Symfony **and** Docker
Compose). Put your own values for Compose into `.env` or into real environment
variables, because Compose does not read `.env.local`.

## Leaving and deleting rooms

- **Leave** (private rooms): in the room, under “Mitglieder” (members), click
  **Verlassen** (leave) next to your own name. Public rooms have no memberships.
- **Delete** (public and private): the owner clicks **Raum löschen** (delete room)
  at the top right of the room and confirms with **Endgültig löschen** (delete
  permanently). Messages and memberships are deleted as well, and this cannot be
  undone. Anyone currently in the room is taken to the room overview; the room
  disappears from the list for everyone affected.
- The owner cannot leave their room, only delete it.

## Limits

| Action              | Limit                                           | Configuration                       |
|---------------------|-------------------------------------------------|-------------------------------------|
| Sending messages    | 5 per 10 seconds per user                       | `config/packages/rate_limiter.yaml` |
| Failed login attempts | 5 per minute per user name and IP, 25 per IP  | `config/packages/security.yaml`     |

When the sending limit is reached, the app responds with `429` and `Retry-After`;
the text stays in the input field. The counters are stored in APCu and are empty
after the web server restarts. `symfony/lock` (`LOCK_DSN` in `.env`) makes sure
that concurrent requests are counted correctly, too.

## Checking and testing

Checks keys and access control against the running hub:

```powershell
symfony console app:mercure:check
```

Runs the tests (creates the `app_test` database; MariaDB must be running, the hub
is simulated):

```powershell
symfony composer test
```

## JWT and keys

`app:mercure:generate-keys` creates the following files in `secrets/` (excluded
from Git):

| File                               | Used by | Purpose                              |
|------------------------------------|---------|--------------------------------------|
| `publisher.pem`                    | App     | signs tokens for publishing          |
| `publisher.pub`                    | Hub     | verifies publisher tokens            |
| `subscriber.pem`                   | App     | signs the users' tokens              |
| `subscriber.pub`                   | Hub     | verifies subscriber tokens           |

The private keys are encrypted with a random passphrase, which the command stores
as `MERCURE_JWT_PASSPHRASE` in `.env.local`. The hub only receives the public
keys.

Rotating the keys (open connections become invalid):

```powershell
symfony console app:mercure:generate-keys --force
```

```powershell
docker compose up -d --force-recreate mercure
```

## How private chats are protected

1. When a chat page is requested, the app sets a cookie containing the subscriber
   JWT (`HttpOnly`, `SameSite=Strict`, 1 hour). It **only** allows subscribing to
   the personal topic `…/users/{id}`.
2. The browser subscribes to the room (`…/rooms/{id}`) and to its own topic.
3. A private message is published as `private`, with the room topic and the
   personal topics of all **current** members.
4. The hub only delivers it if the token grants one of these topics.

As a result, a removed member receives nothing from then on, even with a token
that is still valid. The cookie stays small, no matter how many rooms someone is
in. Public rooms require a valid token as well, because the hub does not allow
anonymous subscribers.

In addition, the app checks every access (`ChatRoomVoter`); private rooms of
others answer with 404.

| Topic (base `https://mercure-chat.localhost`)  | Content                                      |
|------------------------------------------------|----------------------------------------------|
| `/rooms/{id}`                                  | messages, member changes, deletion           |
| `/users/{id}`                                  | authorization, invitations, removals         |
| `/rooms`                                       | changes to the list of public rooms          |

## Structure

```
src/Entity/        User, ChatRoom, RoomMember, Message
src/Controller/    login, registration, rooms, messages, members
src/Mercure/       topics, publisher, cookie authorization, key generation
src/Security/      ChatRoomVoter
src/Command/       generate-keys, check, demo:seed
assets/chat.js     EventSource, sending, catching up after lost connections
compose.yaml       MariaDB and Mercure
```

## Troubleshooting

- **Hub does not start, “bind source path does not exist”**: generate the keys
  first.
- **“port is already allocated”**: change `MERCURE_PORT` or `MARIADB_PORT` in
  `.env` and run `docker compose up -d` again.
- **No live connection**: open the app at `http://localhost:8000` (not via HTTPS
  or an IP address) and run `app:mercure:check`.
- **Cookie error mentioning “127.0.0.1”**: the label
  `com.symfony.server.service-ignore` in `compose.yaml` must stay set.

## Before going to production

This configuration is meant for local development. At a minimum you need:

- TLS for app and hub, `MERCURE_COOKIE_NAME=__Secure-mercure_access_token`
- your own database credentials and `APP_SECRET`
- separate keys per environment, with the passphrase kept in a secret store
- no demo accounts
- a limit on registrations (not included yet)
- with several servers, a shared store for counters and locks (e.g. Redis)
  instead of APCu and `flock`

Also not included yet: renaming rooms, transferring ownership, editing messages,
and paging through messages older than the latest 50.
