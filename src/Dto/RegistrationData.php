<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription (mutable : requis par le composant Form).
 * Aucun rôle n'est accepté : il est fixé par UserRegistration.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Un compte existe déjà avec cette adresse e-mail.')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    public string $lastName = '';

    #[Assert\NotBlank(message: "L'adresse e-mail est obligatoire.")]
    #[Assert\Email(message: "L'adresse e-mail n'est pas valide.")]
    #[Assert\Length(max: 180)]
    public string $email = '' {
        set(?string $value) => mb_strtolower(trim($value ?? ''));
    }

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
    #[Assert\Length(min: 12, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.', max: 4096)]
    #[Assert\NotCompromisedPassword(message: 'Ce mot de passe a été compromis dans une fuite de données : choisissez-en un autre.', skipOnError: true)]
    public string $plainPassword = '' {
        set(?string $value) => $value ?? '';
    }
}
