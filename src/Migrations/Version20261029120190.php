<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261029120190 extends AbstractMigration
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

        $table->modifyColumn('url', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('app_id', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('app_secret', ['Type' => $stringType, 'NotNull' => false, 'Length' => 1024]);
        $table->modifyColumn('logo_url', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('smtp_host', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('smtp_password', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('smtp_username', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('smtp_encryption', ['Type' => $stringType, 'NotNull' => false, 'Length' => 16]);
        $table->modifyColumn('smtp_email', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('smtp_sender_name', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('slug', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('privacy_policy', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('license_key', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('api_key', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('server_name', ['Type' => $stringType, 'NotNull' => true, 'Length' => 255]);
        $table->modifyColumn('jigasi_api_url', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('jigasi_prosody_domain', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('star_url', ['Type' => $stringType, 'NotNull' => false, 'Length' => 255]);
        $table->modifyColumn('allow_ip', ['Type' => $stringType, 'NotNull' => false, 'Length' => 1024]);
        $table->modifyColumn('jigasi_number_url', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        $table->modifyColumn('livekit_background_images', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        $table->modifyColumn('server_email_header', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        $table->modifyColumn('server_email_body', ['Type' => $textType, 'NotNull' => false, 'Length' => 65535]);
        if (!$table->hasIndex('idx_server_slug')) {
            $table->addIndex(['slug'], 'idx_server_slug');
        }
        if (!$table->hasIndex('idx_server_api_key')) {
            $table->addIndex(['api_key'], 'idx_server_api_key');
        }
        if (!$table->hasIndex('idx_server_license_key')) {
            $table->addIndex(['license_key'], 'idx_server_license_key');
        }
    }

    public function down(Schema $schema): void
    {
        $textType = Type::getType(Types::TEXT);
        $table    = $schema->getTable('server');

        $table->modifyColumn('url', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('app_id', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('app_secret', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('logo_url', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_host', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_password', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_username', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_encryption', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_email', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('smtp_sender_name', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('slug', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('privacy_policy', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('license_key', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('api_key', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('server_name', ['Type' => $textType, 'NotNull' => true]);
        $table->modifyColumn('jigasi_api_url', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('jigasi_prosody_domain', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('star_url', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('allow_ip', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('jigasi_number_url', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('livekit_background_images', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('server_email_header', ['Type' => $textType, 'NotNull' => false]);
        $table->modifyColumn('server_email_body', ['Type' => $textType, 'NotNull' => false]);
        if ($table->hasIndex('idx_server_slug')) {
            $table->dropIndex('idx_server_slug');
        }
        if ($table->hasIndex('idx_server_api_key')) {
            $table->dropIndex('idx_server_api_key');
        }
        if ($table->hasIndex('idx_server_license_key')) {
            $table->dropIndex('idx_server_license_key');
        }
    }
}
