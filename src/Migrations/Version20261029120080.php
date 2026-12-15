<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120080 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Convert ldap_user_properties LONGTEXT columns to VARCHAR/TEXT and add indexes';
    }

    public function up(Schema $schema): void
    {
        $stringType = Type::getType(Types::STRING);
        $textType   = Type::getType(Types::TEXT);
        $table      = $schema->getTable('ldap_user_properties');

        $table->modifyColumn('ldap_host', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('rdn', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('ldap_number', ['Type' => $stringType, 'NotNull' => true, 'Length' => 64]);
        $table->modifyColumn('ldap_dn', ['Type' => $textType, 'NotNull' => true, 'Length' => 65535]);
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('ldap_user_properties');

        $table->modifyColumn('ldap_host', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('rdn', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('ldap_number', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('ldap_dn', ['Type' => $textType, 'NotNull' => true]);
    }
}
