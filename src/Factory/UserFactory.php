<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\Clock\Clock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public const DEFAULT_PASSWORD = 'password';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->userName().'@example.com',
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'plainPassword' => self::DEFAULT_PASSWORD,
            'roles' => [],
            // Vérifié par défaut (ADR 0012) : les comptes de démo et les tests existants restent utilisables.
            'emailVerified' => true,
        ];
    }

    /** Compte dont l'adresse e-mail n'est pas encore vérifiée. */
    public function unverified(): static
    {
        return $this->with(['emailVerified' => false]);
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): User {
            $user = (new User())
                ->setEmail($attributes['email'])
                ->setFirstName($attributes['firstName'])
                ->setLastName($attributes['lastName'])
                ->setRoles($attributes['roles']);

            if ($attributes['emailVerified']) {
                $user->markEmailVerified(Clock::get()->now());
            }

            return $user->setPassword($this->passwordHasher->hashPassword($user, $attributes['plainPassword']));
        });
    }
}
