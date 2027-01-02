<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102103307 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Payment: date of the refund request and of its failure (CDC §7, cancellation).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment ADD refund_requested_at DATETIME DEFAULT NULL, ADD refund_failed_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment DROP refund_requested_at, DROP refund_failed_at');
    }
}
