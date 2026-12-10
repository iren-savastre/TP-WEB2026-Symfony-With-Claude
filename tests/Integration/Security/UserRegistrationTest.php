<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Dto\RegistrationData;
use App\Enum\AppLocale;
use App\Service\Security\EmailAlreadyUsedException;
use App\Service\Security\UserRegistration;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class UserRegistrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function donnees(): RegistrationData
    {
        $donnees = new RegistrationData();
        $donnees->firstName = '  Jean ';
        $donnees->lastName = ' Martin  ';
        $donnees->email = 'Jean@Example.COM';
        $donnees->plainPassword = 'Xk9#vQ2!mLw7Zr4pT';

        return $donnees;
    }

    public function testEmailNormaliseEnMinusculesEtNomsRognes(): void
    {
        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees(), AppLocale::Fr);

        self::assertSame('jean@example.com', $utilisateur->getEmail());
        self::assertSame('Jean', $utilisateur->getFirstName());
        self::assertSame('Martin', $utilisateur->getLastName());
    }

    public function testDoublonEnBaseLeveUneExceptionMetier(): void
    {
        $service = self::getContainer()->get(UserRegistration::class);
        $service->register($this->donnees(), AppLocale::Fr);

        // Le validateur (UniqueEntity) est contourné : seule la contrainte SQL protège ici.
        $this->expectException(EmailAlreadyUsedException::class);
        $service->register($this->donnees(), AppLocale::Fr);
    }

    public function testRoleForceEtMotDePasseHache(): void
    {
        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees(), AppLocale::Fr);

        self::assertSame(['ROLE_USER'], $utilisateur->getRoles());
        self::assertNotSame('Xk9#vQ2!mLw7Zr4pT', $utilisateur->getPassword());
        self::assertStringStartsWith('$', $utilisateur->getPassword(), 'Le hash doit être au format crypt.');
    }
}
