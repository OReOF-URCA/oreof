<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205171000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime la colonne legacy formation.mention_texte et la table inutilisée formation_demande';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE formation DROP COLUMN mention_texte');
        $this->addSql('DROP TABLE IF EXISTS formation_demande');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE formation ADD mention_texte VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE TABLE formation_demande (id INT AUTO_INCREMENT NOT NULL, demandeur_id INT DEFAULT NULL, mention_id INT DEFAULT NULL, type_diplome_id INT DEFAULT NULL, date_demande DATETIME NOT NULL, validation_dpe TINYINT(1) NOT NULL, date_validation_dpe DATETIME DEFAULT NULL, mention_texte VARCHAR(255) DEFAULT NULL, INDEX IDX_636B92DE95A6EE59 (demandeur_id), INDEX IDX_636B92DE7A4147F0 (mention_id), INDEX IDX_636B92DE3BFB8FC7 (type_diplome_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE formation_demande ADD CONSTRAINT FK_636B92DE95A6EE59 FOREIGN KEY (demandeur_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE formation_demande ADD CONSTRAINT FK_636B92DE7A4147F0 FOREIGN KEY (mention_id) REFERENCES mention (id)');
        $this->addSql('ALTER TABLE formation_demande ADD CONSTRAINT FK_636B92DE3BFB8FC7 FOREIGN KEY (type_diplome_id) REFERENCES type_diplome (id)');
    }
}
