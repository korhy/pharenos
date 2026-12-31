<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231002044 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Collector profile: Stripe payout account and its state (CDC §7.III.A).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collector_profile ADD payment_account_id VARCHAR(255) DEFAULT NULL, ADD payouts_enabled TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_93B733F8AE9DDE6F ON collector_profile (payment_account_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_93B733F8AE9DDE6F ON collector_profile');
        $this->addSql('ALTER TABLE collector_profile DROP payment_account_id, DROP payouts_enabled');
    }
}
