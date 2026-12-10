<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209140631 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la date de vérification de l\'adresse e-mail (user.email_verified_at, ADR 0012) ; les comptes existants sont réputés vérifiés.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD email_verified_at DATETIME DEFAULT NULL');
        // Comptes existants (démo, administrateurs, clients) : réputés vérifiés à leur date de création.
        $this->addSql('UPDATE `user` SET email_verified_at = created_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP email_verified_at');
    }
}
