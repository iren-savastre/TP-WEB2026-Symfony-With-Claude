<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Enum\AppLocale;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EmailVerificationMailer $emailVerificationMailer,
    ) {
    }

    /**
     * Crée un compte client : ROLE_USER uniquement, jamais de rôle issu de la requête. L'adresse n'est pas
     * vérifiée : l'e-mail de vérification part dans la même transaction que la création du compte, qui sont donc
     * validés ou annulés ensemble (ADR 0012 §6).
     *
     * @param AppLocale $locale langue de la requête, utilisée pour l'e-mail de vérification
     */
    public function register(RegistrationData $data, AppLocale $locale): User
    {
        $user = (new User())
            ->setEmail($data->email)
            ->setFirstName(trim($data->firstName))
            ->setLastName(trim($data->lastName))
            ->setRoles([]);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));

        try {
            $this->entityManager->wrapInTransaction(function () use ($user, $locale): void {
                $this->entityManager->persist($user);
                $this->entityManager->flush();
                $this->emailVerificationMailer->send($user, $locale);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailAlreadyUsedException(EmailAlreadyUsedException::TRANSLATION_KEY, 0, $e);
        }

        return $user;
    }
}
