<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120060 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert callout_session LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('callout_session');

        $table->modifyColumn('uid', ['Type' => $stringType, 'NotNull' => true, 'Length' => 36]);
        if (!$table->hasIndex('idx_callout_session_uid')) {
            $table->addIndex(['uid'], 'idx_callout_session_uid');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('callout_session');

        $table->modifyColumn('uid', ['Type' => $textType, 'NotNull' => true]);
        if ($table->hasIndex('idx_callout_session_uid')) {
            $table->dropIndex('idx_callout_session_uid');
        }
    }
}
