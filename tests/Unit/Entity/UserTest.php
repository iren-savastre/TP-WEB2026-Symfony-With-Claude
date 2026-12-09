<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class UserTest extends TestCase
{
    public function testIdentifiantUuidV7(): void
    {
        self::assertInstanceOf(UuidV7::class, (new User())->getId());
    }

    public function testEmailNormaliseEtIdentifiant(): void
    {
        $user = (new User())->setEmail('  Jean.Dupont@Example.COM ');

        self::assertSame('jean.dupont@example.com', $user->getEmail());
        self::assertSame('jean.dupont@example.com', $user->getUserIdentifier());
    }

    public function testRoleUserToujoursPresent(): void
    {
        $user = new User();
        self::assertSame(['ROLE_USER'], $user->getRoles());

        $user->setRoles(['ROLE_ADMIN']);
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    /**
     * Audit de sécurité de l'étape 17, M1 (b) : le hash du mot de passe n'est jamais sérialisé (session, file
     * Messenger) ; seule son empreinte crc32c l'est, que ContextListener::hasUserChanged() sait comparer.
     */
    public function testLaSerialisationRemplaceLeHashParSonEmpreinteCrc32c(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0';
        $user = (new User())->setEmail('jean@example.com')->setPassword($hash)->setFirstName('Jean')->setLastName('Dupont');

        $serialise = serialize($user);
        $relu = unserialize($serialise);

        self::assertStringNotContainsString('$2y$', $serialise);
        self::assertSame($hash, $user->getPassword(), 'L\'objet d\'origine garde son hash.');
        self::assertInstanceOf(User::class, $relu);
        self::assertSame(hash('crc32c', $hash), $relu->getPassword());
        self::assertSame(8, \strlen($relu->getPassword()), 'Format attendu par ContextListener::hasUserChanged().');
        self::assertSame('jean@example.com', $relu->getUserIdentifier());
        self::assertSame('Jean', $relu->getFirstName());
        self::assertTrue($user->getId()->equals($relu->getId()));
    }
}
