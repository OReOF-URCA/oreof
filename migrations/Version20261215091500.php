<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215091500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table coherence_tolerance pour mémoriser les faux positifs et acquittements de cohérence liés au hash du contenu';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE coherence_tolerance (id INT AUTO_INCREMENT NOT NULL, parcours_id INT DEFAULT NULL, fiche_matiere_id INT DEFAULT NULL, created_by_id INT DEFAULT NULL, entity_type VARCHAR(32) NOT NULL, entity_id INT NOT NULL, scope VARCHAR(16) NOT NULL, field VARCHAR(64) DEFAULT NULL, field_label VARCHAR(160) DEFAULT NULL, category VARCHAR(40) DEFAULT NULL, content_hash VARCHAR(64) NOT NULL, original_message LONGTEXT DEFAULT NULL, reason VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_300804F56E38C0DB (parcours_id), INDEX IDX_300804F55A3AD6AF (fiche_matiere_id), INDEX IDX_300804F5B03A8386 (created_by_id), INDEX IDX_COHERENCE_TOL_ENTITY (entity_type, entity_id), INDEX IDX_COHERENCE_TOL_SCOPE (scope), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
        $this->addSql('ALTER TABLE coherence_tolerance ADD CONSTRAINT FK_COHERENCE_TOL_PARCOURS FOREIGN KEY (parcours_id) REFERENCES parcours (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coherence_tolerance ADD CONSTRAINT FK_COHERENCE_TOL_FICHE FOREIGN KEY (fiche_matiere_id) REFERENCES fiche_matiere (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coherence_tolerance ADD CONSTRAINT FK_COHERENCE_TOL_CREATED_BY FOREIGN KEY (created_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE coherence_tolerance DROP FOREIGN KEY FK_COHERENCE_TOL_PARCOURS');
        $this->addSql('ALTER TABLE coherence_tolerance DROP FOREIGN KEY FK_COHERENCE_TOL_FICHE');
        $this->addSql('ALTER TABLE coherence_tolerance DROP FOREIGN KEY FK_COHERENCE_TOL_CREATED_BY');
        $this->addSql('DROP TABLE coherence_tolerance');
    }
}
