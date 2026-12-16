<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120090 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert license LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('license');

        $table->modifyColumn('license_key', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('url', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('license', ['Type' => $textType, 'NotNull' => true, 'Length' => 65535]);
        if (!$table->hasIndex('idx_license_license_key')) {
            $table->addIndex(['license_key'], 'idx_license_license_key');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('license');

        $table->modifyColumn('license_key', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('url', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('license', ['Type' => $textType, 'NotNull' => true]);
        if ($table->hasIndex('idx_license_license_key')) {
            $table->dropIndex('idx_license_license_key');
        }
    }
}
