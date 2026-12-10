<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends AbstractCrudController<User>
 */
final class UserCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Pas de création (inscription publique) ni de suppression (historique des commandes).
        return $actions
            ->disable(Action::NEW, Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        // E-mail en lecture seule ; aucun champ de mot de passe (hash jamais exposé ni modifiable ici).
        yield EmailField::new('email', 'E-mail')
            ->hideOnForm();

        yield TextField::new('firstName', 'Prénom')
            ->setColumns(6);

        yield TextField::new('lastName', 'Nom')
            ->setColumns(6);

        yield ChoiceField::new('roles', 'Rôles')
            ->allowMultipleChoices()
            ->setChoices(['ROLE_USER' => 'ROLE_USER', 'ROLE_ADMIN' => 'ROLE_ADMIN'])
            ->renderAsBadges()
            ->setColumns(6);

        yield DateTimeField::new('createdAt', 'Créé le')
            ->hideOnForm();

        // Lecture seule : la date n'est posée que par le lien de vérification (ADR 0012).
        yield DateTimeField::new('emailVerifiedAt', 'E-mail vérifié le')
            ->hideOnForm();
    }
}
