<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Conferences a moderator opened for his deputies (FOX-29).
 *
 * A conference whose creator is the moderator is private for his deputies: it is listed read-only
 * and cannot be edited by them. This table holds the exception, one row per (room, deputy) pair the
 * moderator released. The rights are derived at runtime by UtilsHelper::isRoomOpenForDeputy(), so
 * nothing is denormalised onto the room: a deputy appointed later gets the same rights on the
 * released conference as a deputy appointed before, and a removed deputy loses them.
 *
 * The join stores the Deputy relation, not the user: revoking the deputy relation therefore also
 * revokes the conferences. Both foreign keys cascade, so deleting a room or a deputy relation
 * removes the rows.
 *
 * Built with the schema API so Doctrine emits the platform specific DDL (MySQL, MariaDB,
 * PostgreSQL) instead of hand written SQL.
 */
final class Version20261211161854 extends AbstractMigration
{
    private const string TABLE_NAME = 'room_allowed_deputies';
    private const string COLUMN_NAME_ROOMS_ID = 'rooms_id';
    private const string COLUMN_NAME_DEPUTY_ID = 'deputy_id';
    private const string FOREIGN_TABLE_ROOMS = 'rooms';
    private const string FOREIGN_TABLE_DEPUTY = 'deputy';
    private const string FOREIGN_COLUMN_NAME_ID = 'id';
    private const string INDEX_ROOMS = 'IDX_B06DB4B58E2368AB';
    private const string INDEX_DEPUTY = 'IDX_B06DB4B54B6F93BB';
    private const string FOREIGN_CONSTRAINT_ROOMS = 'FK_B06DB4B58E2368AB';
    private const string FOREIGN_CONSTRAINT_DEPUTY = 'FK_B06DB4B54B6F93BB';

    public function getDescription(): string
    {
        return 'Add room_allowed_deputies for conferences a moderator opened for his deputies';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable(self::TABLE_NAME);
        $table->addColumn(self::COLUMN_NAME_ROOMS_ID, Types::INTEGER)->setNotnull(true);
        $table->addColumn(self::COLUMN_NAME_DEPUTY_ID, Types::INTEGER)->setNotnull(true);
        $table->addIndex([self::COLUMN_NAME_ROOMS_ID], self::INDEX_ROOMS);
        $table->addIndex([self::COLUMN_NAME_DEPUTY_ID], self::INDEX_DEPUTY);
        $table->setPrimaryKey([self::COLUMN_NAME_ROOMS_ID, self::COLUMN_NAME_DEPUTY_ID]);
        $table->addForeignKeyConstraint(
            self::FOREIGN_TABLE_ROOMS,
            [self::COLUMN_NAME_ROOMS_ID],
            [self::FOREIGN_COLUMN_NAME_ID],
            ['onDelete' => 'CASCADE'],
            self::FOREIGN_CONSTRAINT_ROOMS
        );
        $table->addForeignKeyConstraint(
            self::FOREIGN_TABLE_DEPUTY,
            [self::COLUMN_NAME_DEPUTY_ID],
            [self::FOREIGN_COLUMN_NAME_ID],
            ['onDelete' => 'CASCADE'],
            self::FOREIGN_CONSTRAINT_DEPUTY
        );
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(self::TABLE_NAME);
        $table->removeForeignKey(self::FOREIGN_CONSTRAINT_ROOMS);
        $table->removeForeignKey(self::FOREIGN_CONSTRAINT_DEPUTY);
        $schema->dropTable(self::TABLE_NAME);
    }
}
