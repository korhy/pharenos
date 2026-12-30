<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230202921 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collector profile: application of an account to become a collector (CDC §7.III.A).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE collector_profile (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) DEFAULT \'pending\' NOT NULL, siret VARCHAR(14) NOT NULL, vehicle_type VARCHAR(20) NOT NULL, radius_km SMALLINT NOT NULL, base_postal_code VARCHAR(10) NOT NULL, base_city VARCHAR(120) NOT NULL, base_latitude NUMERIC(10, 7) NOT NULL, base_longitude NUMERIC(10, 7) NOT NULL, applied_at DATETIME NOT NULL, charter_accepted_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_93B733F8A76ED395 (user_id), INDEX idx_collector_profile_status (status), INDEX idx_collector_profile_base_coordinates (base_latitude, base_longitude), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE collector_profile ADD CONSTRAINT FK_93B733F8A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collector_profile DROP FOREIGN KEY FK_93B733F8A76ED395');
        $this->addSql('DROP TABLE collector_profile');
    }
}
