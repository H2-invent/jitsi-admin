<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120010 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert address_group LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('address_group');

        $table->modifyColumn('name', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('indexer', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('address_group');

        $table->modifyColumn('name', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('indexer', ['Type' => $textType, 'NotNull' => false]);
    }
}
