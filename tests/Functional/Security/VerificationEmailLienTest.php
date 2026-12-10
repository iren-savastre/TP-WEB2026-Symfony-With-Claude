<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Support\LiensVerificationEmailTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lien de vérification de l'adresse e-mail (ADR 0012 §1 et §5) : il exige d'être connecté au compte concerné,
 * ne connecte jamais personne, et répond toujours par une redirection sans Referer.
 */
final class VerificationEmailLienTest extends WebTestCase
{
    use Factories;
    use LiensVerificationEmailTrait;
    use ResetDatabase;

    private function client(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    private function nonVerifie(string $email = 'nouveau@example.com'): User
    {
        return UserFactory::new()->unverified()->create(['email' => $email, 'firstName' => 'Nina', 'lastName' => 'Nouvelle']);
    }

    private function relire(User $user): User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(UserRepository::class)->find($user->getId());
    }

    public function testLienValideEtBonCompteVerifieRedirigeVersMonCompteAvecUnFlash(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('GET', $this->lienValide($user));

        self::assertResponseRedirects('/fr/mon-compte', 302);
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        $verifie = $this->relire($user);
        self::assertTrue($verifie->isEmailVerified());
        self::assertEqualsWithDelta(time(), $verifie->getEmailVerifiedAt()->getTimestamp(), 10);

        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Votre adresse e-mail est confirmée');
        self::assertSelectorTextContains('dl', 'E-mail vérifié');
        self::assertSelectorNotExists('form[action$="/verification-email/renvoyer"]', 'Plus de bouton de renvoi une fois vérifié.');
    }

    public function testLeLienDansUneAutreLangueRamenePageDeCompteDansCetteLangue(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('GET', $this->lienValide($user, 'ro'));

        self::assertResponseRedirects('/ro/mon-compte', 302);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Adresa dumneavoastră de e-mail a fost confirmată');
    }

    public function testDejaVerifieAucuneReecritureDeLaDate(): void
    {
        $client = $this->client();
        $user = UserFactory::createOne(['email' => 'ancien@example.com']);
        $avant = $this->relire($user)->getEmailVerifiedAt();
        self::assertNotNull($avant);
        $client->loginUser($user);

        $client->request('GET', $this->lienValide($user));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertEquals($avant, $this->relire($user)->getEmailVerifiedAt(), 'La date d\'origine est conservée.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'déjà confirmée');
    }

    public function testDejaVerifieMemeAvecUnLienPerimeAucuneErreurNiEcriture(): void
    {
        $client = $this->client();
        $user = UserFactory::createOne();
        $avant = $this->relire($user)->getEmailVerifiedAt();
        $client->loginUser($user);

        $client->request('GET', $this->lienPerime($user));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertEquals($avant, $this->relire($user)->getEmailVerifiedAt());
    }

    public function testAnonymeEstRedirigeVersLaConnexionSansRienVerifierNiConnecter(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();

        $client->request('GET', $this->lienValide($user));

        self::assertResponseRedirects('/fr/connexion', 302);
        self::assertFalse($this->relire($user)->isEmailVerified(), 'Le lien seul ne vérifie rien.');
        $client->request('GET', '/fr/mon-compte');
        self::assertResponseRedirects('/fr/connexion', 302, 'Le lien ne connecte jamais personne.');
    }

    public function testAnonymeSeConnecteEstRamenAuLienEtLAdresseEstVerifiee(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $lien = $this->lienValide($user);

        $client->request('GET', $lien);
        self::assertResponseRedirects('/fr/connexion');
        $client->followRedirect();
        $client->submitForm('Se connecter', ['email' => 'nouveau@example.com', 'password' => UserFactory::DEFAULT_PASSWORD]);

        self::assertResponseRedirects($lien, 302, 'Après connexion, retour sur le lien (chemin cible mémorisé).');
        $client->followRedirect();
        self::assertResponseRedirects('/fr/mon-compte');
        self::assertTrue($this->relire($user)->isEmailVerified());
    }

    public function testUnAutreCompteConnecteEstRefuseEtRienNEstModifie(): void
    {
        $client = $this->client();
        $destinataire = $this->nonVerifie('nouveau@example.com');
        $autre = $this->nonVerifie('autre@example.com');
        $client->loginUser($autre);

        $client->request('GET', $this->lienValide($destinataire));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertFalse($this->relire($destinataire)->isEmailVerified());
        self::assertFalse($this->relire($autre)->isEmailVerified(), 'Le compte connecté n\'est pas vérifié non plus.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'ne correspond pas au compte connecté');
    }

    public function testSignatureAltereeEstRefusee(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('GET', $this->lienAltere($user));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertFalse($this->relire($user)->isEmailVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'n\'est pas valide');
    }

    public function testSignatureSupprimeeEstRefusee(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('GET', '/fr/verification-email?token=abc&expires='.(time() + 3600));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertFalse($this->relire($user)->isEmailVerified());
    }

    public function testLienPerimeAvecSignatureValideEstRefuse(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('GET', $this->lienPerime($user));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertFalse($this->relire($user)->isEmailVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'a expiré');
    }

    public function testLienEmisAvantUnChangementDAdresseEstRefuse(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie('ancienne@example.com');
        $lien = $this->lienValide($user);
        $user->setEmail('nouvelle@example.com');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->loginUser($this->relire($user));

        $client->request('GET', $lien);

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertFalse($this->relire($user)->isEmailVerified(), 'Un lien émis pour l\'ancienne adresse ne vérifie pas la nouvelle.');
        $client->followRedirect();
        self::assertSelectorExists('.flash-error');
    }

    public function testLienSigneePourUnHoteEstRefuseSurUnAutreHote(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);
        $lien = $this->lienValide($user);
        self::assertStringStartsWith('http://localhost/', $lien, 'Le lien est signé pour l\'hôte localhost.');

        $client->request('GET', str_replace('//localhost/', '//autre.example/', $lien));

        self::assertResponseRedirects('/fr/mon-compte');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertFalse($this->relire($user)->isEmailVerified(), 'Un lien signé pour un hôte ne vérifie rien sur un autre hôte.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'n\'est pas valide');
    }

    public function testLeLienNEstAccepteQueEnGet(): void
    {
        $client = $this->client();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        $client->request('POST', $this->lienValide($user));

        self::assertResponseStatusCodeSame(405);
        self::assertFalse($this->relire($user)->isEmailVerified());
    }
}
