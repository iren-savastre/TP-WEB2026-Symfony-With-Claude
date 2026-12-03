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
}
