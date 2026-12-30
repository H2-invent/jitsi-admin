<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version202612221200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert server LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('server');

        $table->modifyColumn('app_secret', ['Type' => $stringType, 'NotNull' => false, 'Length' => 4096]);
    }

    public function down(Schema $schema): void
    {
    }
}
