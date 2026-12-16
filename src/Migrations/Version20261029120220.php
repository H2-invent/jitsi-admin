<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120220 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert tag LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('tag');

        $table->modifyColumn('title', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('color', ['Type' => $stringType, 'NotNull' => false, 'Length' => 32]);
        $table->modifyColumn('background_color', ['Type' => $stringType, 'NotNull' => false, 'Length' => 32]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('tag');

        $table->modifyColumn('title', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('color', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('background_color', ['Type' => $textType, 'NotNull' => false]);
    }
}
