<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'user')]
#[UniqueEntity(fields: ['email'], message: 'registration.email.already_used')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: 'registration.email.not_blank')]
    #[Assert\Email(message: 'registration.email.invalid')]
    #[Assert\Length(max: 180)]
    private string $email = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    /** Hash du mot de passe, jamais le mot de passe en clair. */
    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'registration.first_name.not_blank')]
    #[Assert\Length(max: 100)]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'registration.last_name.not_blank')]
    #[Assert\Length(max: 100)]
    private string $lastName = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** Date de vérification de l'adresse e-mail ; null tant qu'elle n'est pas vérifiée (ADR 0012). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /** @var Collection<int, Order> */
    #[ORM\OneToMany(targetEntity: Order::class, mappedBy: 'user')]
    private Collection $orders;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = Clock::get()->now();
        $this->orders = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $nouvelle = mb_strtolower(trim($email));

        // Une date de vérification vaut pour une adresse : si l'adresse change, elle n'est plus vérifiée.
        if ($nouvelle !== $this->email) {
            $this->emailVerifiedAt = null;
        }
        $this->email = $nouvelle;

        return $this;
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    /**
     * Marque l'adresse comme vérifiée. Sans effet si elle l'est déjà : la date d'origine est conservée.
     */
    public function markEmailVerified(\DateTimeImmutable $at): static
    {
        $this->emailVerifiedAt ??= $at;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
     * ROLE_USER est toujours présent ; seuls les rôles supplémentaires sont stockés.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_filter($roles, static fn (string $role): bool => 'ROLE_USER' !== $role));

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Requis par UserInterface en 7.4 (déprécié) : aucun mot de passe en clair n'est conservé.
     */
    public function eraseCredentials(): void
    {
    }

    /**
     * Le hash du mot de passe n'est jamais sérialisé (session, file Messenger, cache…) : on le remplace par son
     * empreinte crc32c (audit de sécurité de l'étape 17, M1 ; recommandation de PasswordAuthenticatedUserInterface).
     * À chaque requête, ContextListener::hasUserChanged() compare cette empreinte à celle du hash relu en base :
     * changer le mot de passe invalide donc toujours les sessions ouvertes. Pas de __unserialize() : PHP restaure
     * les propriétés depuis ce tableau (l'utilisateur désérialisé ne porte que l'empreinte).
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        // Lire le mot de passe d'abord : sur un proxy Doctrine non initialisé, cet accès le charge avant la copie.
        $passwordFingerprint = hash('crc32c', $this->password);
        $data = (array) $this;
        $data["\0".self::class."\0password"] = $passwordFingerprint;

        return $data;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Order> */
    public function getOrders(): Collection
    {
        return $this->orders;
    }
}
