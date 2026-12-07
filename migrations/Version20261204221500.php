<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204221500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sépare le workflow de publication (etat_publication + dates) du workflow administratif dpeParcours et migre les états existants';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE dpe_parcours ADD etat_publication JSON NOT NULL, ADD date_publication_offre DATE DEFAULT NULL, ADD date_publication_maquettes DATE DEFAULT NULL');
        $this->addSql("UPDATE dpe_parcours SET etat_publication = JSON_OBJECT('non_publie', 1)");

        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours d
            LEFT JOIN formation f ON d.formation_id = f.id
            LEFT JOIN type_diplome td ON f.type_diplome_id = td.id
            SET d.etat_publication = JSON_OBJECT('publie_maquettes', 1),
                d.etat_validation = CASE
                    WHEN f.id IS NOT NULL AND COALESCE(f.classique, td.classique, 1) = 0 THEN JSON_OBJECT('valide_ses', 1)
                    ELSE JSON_OBJECT('valide_cfvu', 1)
                END
            WHERE JSON_CONTAINS(d.etat_validation, '{"publie":1}') = 1
        SQL
        );

        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours d
            LEFT JOIN formation f ON d.formation_id = f.id
            LEFT JOIN type_diplome td ON f.type_diplome_id = td.id
            SET d.etat_publication = JSON_OBJECT('a_publier_maquettes', 1),
                d.etat_validation = CASE
                    WHEN f.id IS NOT NULL AND COALESCE(f.classique, td.classique, 1) = 0 THEN JSON_OBJECT('valide_ses', 1)
                    ELSE JSON_OBJECT('valide_cfvu', 1)
                END
            WHERE JSON_CONTAINS(d.etat_validation, '{"valide_a_publier":1}') = 1
        SQL
        );

        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours d
            LEFT JOIN formation f ON d.formation_id = f.id
            LEFT JOIN type_diplome td ON f.type_diplome_id = td.id
            SET d.etat_validation = JSON_OBJECT('valide_ses', 1)
            WHERE JSON_CONTAINS(d.etat_validation, '{"valide_cfvu":1}') = 1
              AND f.id IS NOT NULL
              AND COALESCE(f.classique, td.classique, 1) = 0
        SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours
            SET etat_validation = JSON_OBJECT('publie', 1)
            WHERE JSON_CONTAINS(etat_publication, '{"publie_maquettes":1}') = 1
        SQL
        );

        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours
            SET etat_validation = JSON_OBJECT('valide_a_publier', 1)
            WHERE JSON_CONTAINS(etat_publication, '{"a_publier_maquettes":1}') = 1
        SQL
        );

        $this->addSql(<<<'SQL'
            UPDATE dpe_parcours
            SET etat_validation = JSON_OBJECT('valide_cfvu', 1)
            WHERE JSON_CONTAINS(etat_validation, '{"valide_ses":1}') = 1
               OR JSON_CONTAINS(etat_validation, '{"valide_sans_cfvu":1}') = 1
        SQL
        );

        $this->addSql('ALTER TABLE dpe_parcours DROP etat_publication, DROP date_publication_offre, DROP date_publication_maquettes');
    }
}
