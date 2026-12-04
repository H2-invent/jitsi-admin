<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204105457 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create room_document table for documents attached to a conference';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('room_document');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('room_id', 'integer');
        $table->addColumn('file_name', 'string', ['length' => 255]);
        $table->addColumn('original_name', 'string', ['length' => 255]);
        $table->addColumn('mime_type', 'string', ['length' => 255]);
        $table->addColumn('size', 'integer');
        $table->addColumn('created_at', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['room_id'], 'IDX_788F4AB254177093');
        $table->addForeignKeyConstraint('rooms', ['room_id'], ['id'], [], 'FK_788F4AB254177093');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('room_document');
    }
}
