<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table export_v2_modele pour enregistrer des modèles personnalisés d\'export V2';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE export_v2_modele (id INT AUTO_INCREMENT NOT NULL, auteur_id INT DEFAULT NULL, libelle VARCHAR(120) NOT NULL, description VARCHAR(255) DEFAULT NULL, column_keys JSON NOT NULL, default_alternance_only TINYINT NOT NULL, partage TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_EXPORT_V2_MODELE_AUTEUR (auteur_id), INDEX IDX_EXPORT_V2_MODELE_PARTAGE (partage), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('ALTER TABLE export_v2_modele ADD CONSTRAINT FK_EXPORT_V2_MODELE_AUTEUR FOREIGN KEY (auteur_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE export_v2_modele DROP FOREIGN KEY FK_EXPORT_V2_MODELE_AUTEUR');
        $this->addSql('DROP TABLE export_v2_modele');
    }
}
