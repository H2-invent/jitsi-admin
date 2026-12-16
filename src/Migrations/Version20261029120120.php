<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120120 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert notification LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('notification');

        $table->modifyColumn('title', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('text', ['Type' => $stringType, 'NotNull' => true, 'Length' => 1024]);
        $table->modifyColumn('url', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('notification');

        $table->modifyColumn('title', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('text', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('url', ['Type' => $textType, 'NotNull' => false]);
    }
}
