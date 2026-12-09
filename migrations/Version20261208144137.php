<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208144137 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la langue de la commande (customer_order.locale, défaut fr) pour les e-mails traduits (ADR 0008).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order ADD locale VARCHAR(5) DEFAULT \'fr\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_order DROP locale');
    }
}
