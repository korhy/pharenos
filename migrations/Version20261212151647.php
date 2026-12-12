<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212151647 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin referentials: device_category, collection_point (+ accepted categories) and admin_action_log';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_action_log (id INT AUTO_INCREMENT NOT NULL, action VARCHAR(20) NOT NULL, subject_type VARCHAR(100) NOT NULL, subject_id INT NOT NULL, changes JSON DEFAULT NULL, occurred_at DATETIME NOT NULL, admin_id INT NOT NULL, INDEX idx_admin_action_log_subject (subject_type, subject_id), INDEX idx_admin_action_log_occurred_at (occurred_at), INDEX IDX_7AFB5000642B8210 (admin_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collection_point (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(150) NOT NULL, type VARCHAR(20) NOT NULL, street VARCHAR(255) NOT NULL, postal_code VARCHAR(10) NOT NULL, city VARCHAR(120) NOT NULL, latitude NUMERIC(10, 7) NOT NULL, longitude NUMERIC(10, 7) NOT NULL, opening_hours VARCHAR(255) DEFAULT NULL, source VARCHAR(100) DEFAULT NULL, is_active TINYINT DEFAULT 1 NOT NULL, INDEX idx_collection_point_coordinates (latitude, longitude), INDEX idx_collection_point_is_active (is_active), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE collection_point_device_category (collection_point_id INT NOT NULL, device_category_id INT NOT NULL, INDEX IDX_495CD3B731A80092 (collection_point_id), INDEX IDX_495CD3B760C6C924 (device_category_id), PRIMARY KEY (collection_point_id, device_category_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE device_category (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, price_cents INT NOT NULL, is_bulky TINYINT DEFAULT 0 NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX UNIQ_887840E15E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE admin_action_log ADD CONSTRAINT FK_7AFB5000642B8210 FOREIGN KEY (admin_id) REFERENCES user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE collection_point_device_category ADD CONSTRAINT FK_495CD3B731A80092 FOREIGN KEY (collection_point_id) REFERENCES collection_point (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE collection_point_device_category ADD CONSTRAINT FK_495CD3B760C6C924 FOREIGN KEY (device_category_id) REFERENCES device_category (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE admin_action_log DROP FOREIGN KEY FK_7AFB5000642B8210');
        $this->addSql('ALTER TABLE collection_point_device_category DROP FOREIGN KEY FK_495CD3B731A80092');
        $this->addSql('ALTER TABLE collection_point_device_category DROP FOREIGN KEY FK_495CD3B760C6C924');
        $this->addSql('DROP TABLE admin_action_log');
        $this->addSql('DROP TABLE collection_point');
        $this->addSql('DROP TABLE collection_point_device_category');
        $this->addSql('DROP TABLE device_category');
    }
}
