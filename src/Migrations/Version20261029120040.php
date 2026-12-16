<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120040 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert caller_room LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('caller_room');

        $table->modifyColumn('caller_id', ['Type' => $stringType, 'NotNull' => true, 'Length' => 32]);
        if (!$table->hasIndex('idx_caller_room_caller_id')) {
            $table->addIndex(['caller_id'], 'idx_caller_room_caller_id');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('caller_room');

        $table->modifyColumn('caller_id', ['Type' => $textType, 'NotNull' => true]);
        if ($table->hasIndex('idx_caller_room_caller_id')) {
            $table->dropIndex('idx_caller_room_caller_id');
        }
    }
}
