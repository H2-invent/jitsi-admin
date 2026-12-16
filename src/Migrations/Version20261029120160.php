<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120160 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert room_status LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('room_status');

        $table->modifyColumn('jitsi_room_id', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        if (!$table->hasIndex('idx_room_status_jitsi_room_id')) {
            $table->addIndex(['jitsi_room_id'], 'idx_room_status_jitsi_room_id');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('room_status');

        $table->modifyColumn('jitsi_room_id', ['Type' => $textType, 'NotNull' => true]);
        if ($table->hasIndex('idx_room_status_jitsi_room_id')) {
            $table->dropIndex('idx_room_status_jitsi_room_id');
        }
    }
}
