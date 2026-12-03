<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * Crée un compte client : ROLE_USER uniquement, jamais de rôle issu de la requête.
     */
    public function register(RegistrationData $data): User
    {
        $user = (new User())
            ->setEmail($data->email)
            ->setFirstName(trim($data->firstName))
            ->setLastName(trim($data->lastName))
            ->setRoles([]);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailAlreadyUsedException('Un compte existe déjà avec cette adresse e-mail.', 0, $e);
        }

        return $user;
    }
}
