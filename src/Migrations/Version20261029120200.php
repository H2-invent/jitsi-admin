<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert star LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('star');

        $table->modifyColumn('comment', ['Type' => $stringType, 'NotNull' => false, 'Length' => 1024]);
        $table->modifyColumn('browser', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        $table->modifyColumn('os', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('star');

        $table->modifyColumn('comment', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('browser', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('os', ['Type' => $textType, 'NotNull' => false]);
    }
}
