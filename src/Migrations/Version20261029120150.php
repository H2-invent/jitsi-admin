<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120150 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert rooms LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('rooms');

        $table->modifyColumn('name', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('uid', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('uid_real', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('agenda', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        $table->modifyColumn('uid_participant', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('uid_moderator', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('slug', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('host_url', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('secondary_name', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        if (!$table->hasIndex('idx_rooms_uid')) {
            $table->addIndex(['uid'], 'idx_rooms_uid');
        }
        if (!$table->hasIndex('idx_rooms_uid_participant')) {
            $table->addIndex(['uid_participant'], 'idx_rooms_uid_participant');
        }
        if (!$table->hasIndex('idx_rooms_uid_moderator')) {
            $table->addIndex(['uid_moderator'], 'idx_rooms_uid_moderator');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('rooms');

        $table->modifyColumn('name', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('uid', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('uid_real', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('agenda', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('uid_participant', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('uid_moderator', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('slug', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('host_url', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('secondary_name', ['Type' => $textType, 'NotNull' => false]);
        if ($table->hasIndex('idx_rooms_uid')) {
            $table->dropIndex('idx_rooms_uid');
        }
        if ($table->hasIndex('idx_rooms_uid_participant')) {
            $table->dropIndex('idx_rooms_uid_participant');
        }
        if ($table->hasIndex('idx_rooms_uid_moderator')) {
            $table->dropIndex('idx_rooms_uid_moderator');
        }
    }
}
