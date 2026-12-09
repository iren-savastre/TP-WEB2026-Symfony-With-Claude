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
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'registration.email.already_used')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'registration.first_name.not_blank')]
    #[Assert\Length(max: 100)]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'registration.last_name.not_blank')]
    #[Assert\Length(max: 100)]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'registration.email.not_blank')]
    #[Assert\Email(message: 'registration.email.invalid')]
    #[Assert\Length(max: 180)]
    public string $email = '' {
        set(?string $value) => mb_strtolower(trim($value ?? ''));
    }

    #[Assert\NotBlank(message: 'registration.password.not_blank')]
    #[Assert\Length(min: 12, minMessage: 'registration.password.too_short', max: 4096)]
    #[Assert\NotCompromisedPassword(message: 'registration.password.compromised', skipOnError: true)]
    public string $plainPassword = '' {
        set(?string $value) => $value ?? '';
    }
}
