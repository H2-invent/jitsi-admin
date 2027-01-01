<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120070 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert fos_user LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('fos_user');

        $table->modifyColumn('email', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('keycloak_id', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('username', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('first_name', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('last_name', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('register_id', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('uid', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('own_room_uid', ['Type' => $stringType, 'NotNull' => false, 'Length' => 36]);
        $table->modifyColumn('indexer', ['Type' => $stringType, 'NotNull' => false, 'Length' => 2048]);
        $table->modifyColumn('second_email', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        if (!$table->hasIndex('idx_fos_user_email')) {
            $table->addIndex(['email'], 'idx_fos_user_email');
        }
        if (!$table->hasIndex('idx_fos_user_username')) {
            $table->addIndex(['username'], 'idx_fos_user_username');
        }
        if (!$table->hasIndex('idx_fos_user_uid')) {
            $table->addIndex(['uid'], 'idx_fos_user_uid');
        }
        if (!$table->hasIndex('idx_fos_user_keycloak_id')) {
            $table->addIndex(['keycloak_id'], 'idx_fos_user_keycloak_id');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('fos_user');

        $table->modifyColumn('email', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('keycloak_id', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('username', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('first_name', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('last_name', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('register_id', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('uid', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('own_room_uid', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('indexer', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('second_email', ['Type' => $textType, 'NotNull' => false]);
        if ($table->hasIndex('idx_fos_user_email')) {
            $table->dropIndex('idx_fos_user_email');
        }
        if ($table->hasIndex('idx_fos_user_username')) {
            $table->dropIndex('idx_fos_user_username');
        }
        if ($table->hasIndex('idx_fos_user_uid')) {
            $table->dropIndex('idx_fos_user_uid');
        }
        if ($table->hasIndex('idx_fos_user_keycloak_id')) {
            $table->dropIndex('idx_fos_user_keycloak_id');
        }
    }
}
