<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Traductions du contenu du catalogue (ADR 0013 § 10) : colonne JSON « translations » sur product et category.
 *
 * En trois temps : sur MariaDB, JSON = LONGTEXT + CHECK (json_valid(…)) ; une colonne NOT NULL ajoutée
 * à une table non vide recevrait une valeur implicite vide, refusée par la contrainte. « [] » est ce que
 * Doctrine écrit pour un tableau vide (comme user.roles). Aucune copie de données : le français reste
 * dans name / description ; les traductions arrivent par les fixtures ou le back-office.
 *
 * down() supprime les colonnes, donc les traductions saisies (perte assumée) ; le français est intact.
 */
final class Version20261210145732 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la colonne JSON translations (en, nl, ro) sur product et category (ADR 0013).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD translations JSON DEFAULT NULL');
        $this->addSql("UPDATE product SET translations = '[]'");
        $this->addSql('ALTER TABLE product MODIFY translations JSON NOT NULL');

        $this->addSql('ALTER TABLE category ADD translations JSON DEFAULT NULL');
        $this->addSql("UPDATE category SET translations = '[]'");
        $this->addSql('ALTER TABLE category MODIFY translations JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Perte assumée des traductions saisies (le français est dans name / description).
        $this->addSql('ALTER TABLE product DROP translations');
        $this->addSql('ALTER TABLE category DROP translations');
    }
}
