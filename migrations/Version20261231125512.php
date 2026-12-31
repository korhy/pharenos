<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231125512 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collector profile: validation (date, administrator) and reason of a refusal (CDC §7.IV.C).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collector_profile ADD validated_at DATETIME DEFAULT NULL, ADD rejection_reason LONGTEXT DEFAULT NULL, ADD validated_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE collector_profile ADD CONSTRAINT FK_93B733F8C69DE5E5 FOREIGN KEY (validated_by_id) REFERENCES user (id)');
        $this->addSql('CREATE INDEX IDX_93B733F8C69DE5E5 ON collector_profile (validated_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collector_profile DROP FOREIGN KEY FK_93B733F8C69DE5E5');
        $this->addSql('DROP INDEX IDX_93B733F8C69DE5E5 ON collector_profile');
        $this->addSql('ALTER TABLE collector_profile DROP validated_at, DROP rejection_reason, DROP validated_by_id');
    }
}
