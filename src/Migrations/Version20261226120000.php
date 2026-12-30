<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extend fos_user.keycloak_id to 255 characters: the OIDC claim "sub" is not limited to a UUID';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('fos_user')->modifyColumn(
            'keycloak_id',
            ['Type' => Type::getType(Types::STRING), 'NotNull' => false, 'Length' => 255]
        );
    }

    public function down(Schema $schema): void
    {
        // Shortening the column again could cut existing ids.
    }
}
