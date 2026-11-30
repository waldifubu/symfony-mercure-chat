<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126221040 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Benutzer, Chaträume, Mitgliedschaften und Nachrichten';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (
                id INT AUTO_INCREMENT NOT NULL,
                username VARCHAR(30) NOT NULL,
                roles JSON NOT NULL,
                password VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE INDEX uniq_user_username (username),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE chat_room (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(60) NOT NULL,
                visibility VARCHAR(10) NOT NULL,
                created_at DATETIME NOT NULL,
                owner_id INT NOT NULL,
                INDEX idx_chat_room_visibility (visibility),
                INDEX IDX_D403CCDA7E3C61F9 (owner_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE message (
                id INT AUTO_INCREMENT NOT NULL,
                created_at DATETIME NOT NULL,
                content LONGTEXT NOT NULL,
                room_id INT NOT NULL,
                author_id INT NOT NULL,
                INDEX idx_message_room_id (room_id, id),
                INDEX IDX_B6BD307F54177093 (room_id),
                INDEX IDX_B6BD307FF675F31B (author_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE room_member (
                id INT AUTO_INCREMENT NOT NULL,
                joined_at DATETIME NOT NULL,
                room_id INT NOT NULL,
                user_id INT NOT NULL,
                UNIQUE INDEX uniq_room_member (room_id, user_id),
                INDEX IDX_31AA3CB954177093 (room_id),
                INDEX IDX_31AA3CB9A76ED395 (user_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                chat_room
            ADD
                CONSTRAINT FK_D403CCDA7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                message
            ADD
                CONSTRAINT FK_B6BD307F54177093 FOREIGN KEY (room_id) REFERENCES chat_room (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                message
            ADD
                CONSTRAINT FK_B6BD307FF675F31B FOREIGN KEY (author_id) REFERENCES app_user (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                room_member
            ADD
                CONSTRAINT FK_31AA3CB954177093 FOREIGN KEY (room_id) REFERENCES chat_room (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                room_member
            ADD
                CONSTRAINT FK_31AA3CB9A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_room DROP FOREIGN KEY FK_D403CCDA7E3C61F9');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307F54177093');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307FF675F31B');
        $this->addSql('ALTER TABLE room_member DROP FOREIGN KEY FK_31AA3CB954177093');
        $this->addSql('ALTER TABLE room_member DROP FOREIGN KEY FK_31AA3CB9A76ED395');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE chat_room');
        $this->addSql('DROP TABLE message');
        $this->addSql('DROP TABLE room_member');
    }
}
