<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204220411 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Read position of each user per room, for unread message counters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE room_read_state (
                id INT AUTO_INCREMENT NOT NULL,
                last_read_message_id INT NOT NULL,
                room_id INT NOT NULL,
                user_id INT NOT NULL,
                UNIQUE INDEX uniq_room_read_state (room_id, user_id),
                INDEX IDX_C8E1DE3354177093 (room_id),
                INDEX IDX_C8E1DE33A76ED395 (user_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                room_read_state
            ADD
                CONSTRAINT FK_C8E1DE3354177093 FOREIGN KEY (room_id) REFERENCES chat_room (id) ON DELETE CASCADE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                room_read_state
            ADD
                CONSTRAINT FK_C8E1DE33A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE
        SQL);
        // Existing messages count as read, so that old history does not show up as unread
        $this->addSql(<<<'SQL'
            INSERT INTO room_read_state (room_id, user_id, last_read_message_id)
            SELECT chat_room.id, app_user.id, COALESCE(MAX(message.id), 0)
            FROM chat_room
            CROSS JOIN app_user
            LEFT JOIN message ON message.room_id = chat_room.id
            GROUP BY chat_room.id, app_user.id
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room_read_state DROP FOREIGN KEY FK_C8E1DE3354177093');
        $this->addSql('ALTER TABLE room_read_state DROP FOREIGN KEY FK_C8E1DE33A76ED395');
        $this->addSql('DROP TABLE room_read_state');
    }
}
