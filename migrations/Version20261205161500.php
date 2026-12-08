<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205161500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute is_active, use_base_layout, in_app_title, in_app_body et la contrainte unique sur email_template.workflow';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE e1
            FROM email_template e1
            INNER JOIN email_template e2
                ON e1.workflow = e2.workflow
               AND e1.id < e2.id
        SQL
        );

        $this->addSql('ALTER TABLE email_template ADD is_active TINYINT(1) DEFAULT 1 NOT NULL, ADD use_base_layout TINYINT(1) DEFAULT 1 NOT NULL, ADD in_app_title LONGTEXT DEFAULT NULL, ADD in_app_body LONGTEXT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_email_template_workflow ON email_template (workflow)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_email_template_workflow ON email_template');
        $this->addSql('ALTER TABLE email_template DROP is_active, DROP use_base_layout, DROP in_app_title, DROP in_app_body');
    }
}
