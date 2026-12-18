<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218101500 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS pat_policy (
            school INT PRIMARY KEY, enabled TINYINT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB');
        $this->addSql('CREATE TABLE IF NOT EXISTS pat_key (
            id INT AUTO_INCREMENT PRIMARY KEY, school INT NOT NULL, owner_id INT NOT NULL,
            label VARCHAR(60) NOT NULL, digest CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
            created BIGINT NOT NULL, expires BIGINT NOT NULL, revoked BIGINT DEFAULT NULL,
            revoked_by INT DEFAULT NULL, last_used BIGINT DEFAULT NULL,
            INDEX pat_owner (school, owner_id, expires),
            FOREIGN KEY (owner_id) REFERENCES `user` (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->addSql('CREATE TABLE IF NOT EXISTS pat_usage (
            key_id INT NOT NULL, bucket BIGINT NOT NULL, attempts INT UNSIGNED NOT NULL,
            denied INT UNSIGNED NOT NULL DEFAULT 0, limited INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (key_id, bucket), INDEX pat_window (bucket)
        ) ENGINE=InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE pat_usage');
        $this->addSql('DROP TABLE pat_key');
        $this->addSql('DROP TABLE pat_policy');
    }
}
