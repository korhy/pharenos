<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230231500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collector profile: one account per SIRET (CDC §7.III.A).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX UNIQ_93B733F826E94372 ON collector_profile (siret)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_93B733F826E94372 ON collector_profile');
    }
}
