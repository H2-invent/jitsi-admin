<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120050 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert caller_session LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('caller_session');

        $table->modifyColumn('session_id', ['Type' => $stringType, 'NotNull' => true, 'Length' => 36]);
        $table->modifyColumn('caller_id', ['Type' => $stringType, 'NotNull' => false, 'Length' => 32]);
        $table->modifyColumn('show_name', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        if (!$table->hasIndex('idx_caller_session_session_id')) {
            $table->addIndex(['session_id'], 'idx_caller_session_session_id');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('caller_session');

        $table->modifyColumn('session_id', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('caller_id', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('show_name', ['Type' => $textType, 'NotNull' => false]);
        if ($table->hasIndex('idx_caller_session_session_id')) {
            $table->dropIndex('idx_caller_session_session_id');
        }
    }
}
