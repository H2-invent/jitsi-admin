<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120020 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert api_keys LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('api_keys');

        $table->modifyColumn('client_id', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('client_secret', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('api_keys');

        $table->modifyColumn('client_id', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('client_secret', ['Type' => $textType, 'NotNull' => true]);
    }
}
