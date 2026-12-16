<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert lobby_waitung_user LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('lobby_waitung_user');

        $table->modifyColumn('uid', ['Type' => $stringType, 'NotNull' => true, 'Length' => 36]);
        $table->modifyColumn('show_name', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        if (!$table->hasIndex('idx_lobby_waitung_user_uid')) {
            $table->addIndex(['uid'], 'idx_lobby_waitung_user_uid');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('lobby_waitung_user');

        $table->modifyColumn('uid', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('show_name', ['Type' => $textType, 'NotNull' => true]);
        if ($table->hasIndex('idx_lobby_waitung_user_uid')) {
            $table->dropIndex('idx_lobby_waitung_user_uid');
        }
    }
}
