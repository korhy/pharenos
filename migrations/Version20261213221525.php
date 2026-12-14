<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213221525 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pickup requests: pickup_request, pickup_item, availability_slot, status_history, payment, stripe_event';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE availability_slot (id INT AUTO_INCREMENT NOT NULL, start_at DATETIME NOT NULL, end_at DATETIME NOT NULL, is_selected TINYINT DEFAULT 0 NOT NULL, pickup_request_id INT NOT NULL, INDEX IDX_1C11DC9E10E4909B (pickup_request_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, amount_cents INT NOT NULL, platform_fee_cents INT NOT NULL, collector_amount_cents INT NOT NULL, currency CHAR(3) DEFAULT \'EUR\' NOT NULL, status VARCHAR(20) DEFAULT \'pending\' NOT NULL, checkout_session_id VARCHAR(255) DEFAULT NULL, payment_intent_id VARCHAR(255) DEFAULT NULL, transfer_id VARCHAR(255) DEFAULT NULL, refund_id VARCHAR(255) DEFAULT NULL, paid_at DATETIME DEFAULT NULL, transferred_at DATETIME DEFAULT NULL, refunded_at DATETIME DEFAULT NULL, pickup_request_id INT NOT NULL, UNIQUE INDEX UNIQ_6D28840DDA6D31C4 (checkout_session_id), UNIQUE INDEX UNIQ_6D28840D8BC036E4 (payment_intent_id), UNIQUE INDEX UNIQ_6D28840D537048AF (transfer_id), UNIQUE INDEX UNIQ_6D28840D189801D5 (refund_id), UNIQUE INDEX UNIQ_6D28840D10E4909B (pickup_request_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE pickup_item (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(150) NOT NULL, quantity SMALLINT DEFAULT 1 NOT NULL, `condition` VARCHAR(20) NOT NULL, unit_price_cents INT DEFAULT NULL, photo_file VARCHAR(255) DEFAULT NULL, pickup_request_id INT NOT NULL, device_category_id INT NOT NULL, INDEX IDX_61569D7C10E4909B (pickup_request_id), INDEX IDX_61569D7C60C6C924 (device_category_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE pickup_request (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(20) DEFAULT NULL, status VARCHAR(20) DEFAULT \'draft\' NOT NULL, street VARCHAR(255) DEFAULT NULL, postal_code VARCHAR(10) DEFAULT NULL, city VARCHAR(120) DEFAULT NULL, latitude NUMERIC(10, 7) DEFAULT NULL, longitude NUMERIC(10, 7) DEFAULT NULL, access_info VARCHAR(255) DEFAULT NULL, contact_phone VARCHAR(20) DEFAULT NULL, comment LONGTEXT DEFAULT NULL, handover_code VARCHAR(255) DEFAULT NULL, deposit_proof_file VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, published_at DATETIME DEFAULT NULL, accepted_at DATETIME DEFAULT NULL, collected_at DATETIME DEFAULT NULL, deposited_at DATETIME DEFAULT NULL, closed_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, cancel_reason VARCHAR(255) DEFAULT NULL, requester_id INT NOT NULL, collector_id INT DEFAULT NULL, collection_point_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_54B58932AEA34913 (reference), INDEX idx_pickup_request_status (status), INDEX idx_pickup_request_coordinates (latitude, longitude), INDEX idx_pickup_request_created_at (created_at), INDEX IDX_54B58932ED442CF4 (requester_id), INDEX IDX_54B58932670BAFFE (collector_id), INDEX IDX_54B5893231A80092 (collection_point_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE status_history (id INT AUTO_INCREMENT NOT NULL, from_status VARCHAR(20) DEFAULT NULL, to_status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, pickup_request_id INT NOT NULL, actor_id INT DEFAULT NULL, INDEX IDX_2F6A07CE10E4909B (pickup_request_id), INDEX IDX_2F6A07CE10DAF24A (actor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE stripe_event (id VARCHAR(255) NOT NULL, type VARCHAR(100) NOT NULL, received_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE availability_slot ADD CONSTRAINT FK_1C11DC9E10E4909B FOREIGN KEY (pickup_request_id) REFERENCES pickup_request (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D10E4909B FOREIGN KEY (pickup_request_id) REFERENCES pickup_request (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pickup_item ADD CONSTRAINT FK_61569D7C10E4909B FOREIGN KEY (pickup_request_id) REFERENCES pickup_request (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pickup_item ADD CONSTRAINT FK_61569D7C60C6C924 FOREIGN KEY (device_category_id) REFERENCES device_category (id)');
        $this->addSql('ALTER TABLE pickup_request ADD CONSTRAINT FK_54B58932ED442CF4 FOREIGN KEY (requester_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE pickup_request ADD CONSTRAINT FK_54B58932670BAFFE FOREIGN KEY (collector_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE pickup_request ADD CONSTRAINT FK_54B5893231A80092 FOREIGN KEY (collection_point_id) REFERENCES collection_point (id)');
        $this->addSql('ALTER TABLE status_history ADD CONSTRAINT FK_2F6A07CE10E4909B FOREIGN KEY (pickup_request_id) REFERENCES pickup_request (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE status_history ADD CONSTRAINT FK_2F6A07CE10DAF24A FOREIGN KEY (actor_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE availability_slot DROP FOREIGN KEY FK_1C11DC9E10E4909B');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D10E4909B');
        $this->addSql('ALTER TABLE pickup_item DROP FOREIGN KEY FK_61569D7C10E4909B');
        $this->addSql('ALTER TABLE pickup_item DROP FOREIGN KEY FK_61569D7C60C6C924');
        $this->addSql('ALTER TABLE pickup_request DROP FOREIGN KEY FK_54B58932ED442CF4');
        $this->addSql('ALTER TABLE pickup_request DROP FOREIGN KEY FK_54B58932670BAFFE');
        $this->addSql('ALTER TABLE pickup_request DROP FOREIGN KEY FK_54B5893231A80092');
        $this->addSql('ALTER TABLE status_history DROP FOREIGN KEY FK_2F6A07CE10E4909B');
        $this->addSql('ALTER TABLE status_history DROP FOREIGN KEY FK_2F6A07CE10DAF24A');
        $this->addSql('DROP TABLE availability_slot');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE pickup_item');
        $this->addSql('DROP TABLE pickup_request');
        $this->addSql('DROP TABLE status_history');
        $this->addSql('DROP TABLE stripe_event');
    }
}
