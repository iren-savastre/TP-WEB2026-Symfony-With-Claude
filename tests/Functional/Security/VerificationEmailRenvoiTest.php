<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\LiensVerificationEmailTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Renvoi de l'e-mail de vérification et état affiché dans « Mon compte » (ADR 0012 §3 et §4).
 * Jeton CSRF stateless « email_verification » : preuve d'origine (en-tête Origin) ou double-submit.
 */
final class VerificationEmailRenvoiTest extends WebTestCase
{
    use Factories;
    use LiensVerificationEmailTrait;
    use ResetDatabase;

    private const BOUTON = 'Renvoyer l\'e-mail de vérification';

    private function client(bool $origine = true): KernelBrowser
    {
        $client = static::createClient();
        if ($origine) {
            $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        }
        // Isolation du limiteur par compte entre les tests.
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    private function nonVerifie(string $email = 'nouveau@example.com'): User
    {
        return UserFactory::new()->unverified()->create(['email' => $email, 'firstName' => 'Nina', 'lastName' => 'Nouvelle']);
    }

    // --- « Mon compte » ---

    public function testMonCompteAfficheEtatNonVerifieEtLeBoutonDeRenvoi(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());

        $client->request('GET', '/fr/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'E-mail non vérifié');
        self::assertSelectorExists('form[action="/fr/verification-email/renvoyer"] button[type="submit"]');
        self::assertSelectorTextContains('form[action="/fr/verification-email/renvoyer"]', self::BOUTON);
    }

    public function testMonCompteAfficheEtatVerifieSansBoutonDeRenvoi(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'E-mail vérifié');
        self::assertSelectorTextNotContains('dl', 'E-mail non vérifié');
        self::assertSelectorNotExists('form[action$="/verification-email/renvoyer"]');
    }

    public function testMonCompteNonVerifieEnRoumain(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());

        $client->request('GET', '/ro/mon-compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/ro/verification-email/renvoyer"]');
    }

    // --- Renvoi ---

    public function testRenvoiAvecJetonValideMetUnEmailEnFile(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());
        $client->request('GET', '/fr/mon-compte');

        $client->submitForm(self::BOUTON);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        $emails = $this->emailsVerificationEnFile();
        self::assertCount(1, $emails);
        self::assertSame('nouveau@example.com', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('fr', $emails[0]->getLocale());
        self::assertStringContainsString('/fr/verification-email', $emails[0]->getContext()['verificationUrl']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Un nouvel e-mail de vérification a été envoyé à nouveau@example.com');
    }

    public function testRenvoiDepuisLaPageRoumaineEnvoieUnEmailEnRoumain(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());
        $client->request('GET', '/ro/mon-compte');

        $client->submitForm('Retrimiteți e-mailul de verificare');

        $emails = $this->emailsVerificationEnFile();
        self::assertCount(1, $emails);
        self::assertSame('ro', $emails[0]->getLocale());
        self::assertStringContainsString('/ro/verification-email', $emails[0]->getContext()['verificationUrl']);
    }

    public function testRenvoiSansJetonEstRefuse(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());

        $client->request('POST', '/fr/verification-email/renvoyer');

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertSame([], $this->emailsVerificationEnFile());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'session a expiré');
    }

    public function testRenvoiAvecJetonInvalideEstRefuse(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());

        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'faux']);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertSame([], $this->emailsVerificationEnFile());
    }

    public function testRenvoiAvecJetonLitteralMaisSansPreuveDOrigineEstRefuse(): void
    {
        $client = $this->client(false);
        $client->loginUser($this->nonVerifie());

        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertSame([], $this->emailsVerificationEnFile(), 'Sans Origin ni cookie de double-submit, le jeton stateless est refusé.');
    }

    public function testRenvoiEnGetNEstPasAutorise(): void
    {
        $client = $this->client();
        $client->loginUser($this->nonVerifie());

        $client->request('GET', '/fr/verification-email/renvoyer');

        self::assertResponseStatusCodeSame(405);
        self::assertSame([], $this->emailsVerificationEnFile());
    }

    public function testAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = $this->client();

        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/fr/connexion', 302);
        self::assertSame([], $this->emailsVerificationEnFile());
    }

    public function testDejaVerifieFlashDInfoEtAucunEmail(): void
    {
        $client = $this->client();
        $client->loginUser(UserFactory::createOne());

        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertSame([], $this->emailsVerificationEnFile());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'déjà confirmée');
    }

    /**
     * Le transport en mémoire est remis à zéro à chaque requête (ResetInterface) : les e-mails se comptent
     * juste après chaque POST, avant la requête suivante.
     */
    public function testQuatriemeDemandeDansLHeureEstRefuseeSansEmail(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $client->loginUser($this->nonVerifie());

        for ($i = 1; $i <= 3; ++$i) {
            $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);
            self::assertResponseRedirects('/fr/mon-compte', 303);
            self::assertCount(1, $this->emailsVerificationEnFile(), 'Demande '.$i.' : un e-mail.');
        }

        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertCount(0, $this->emailsVerificationEnFile(), 'La 4e demande n\'envoie rien.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Trop de demandes');
    }

    public function testLeLimiteurEstParCompteUnAutreCompteNEstPasBloque(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $client->loginUser($this->nonVerifie('premier@example.com'));
        for ($i = 1; $i <= 4; ++$i) {
            $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);
        }
        self::assertCount(0, $this->emailsVerificationEnFile(), 'Le premier compte est bloqué à la 4e demande.');

        $client->loginUser($this->nonVerifie('second@example.com'));
        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        $emails = $this->emailsVerificationEnFile();
        self::assertCount(1, $emails, 'Le second compte n\'est pas bloqué par le premier.');
        self::assertSame('second@example.com', $emails[0]->getTo()[0]->getAddress());
    }

    /**
     * Plafond journalier : 10 renvois par jour et par compte. Le limiteur horaire (3/h) est réinitialisé
     * entre les demandes pour ne tester que le plafond journalier.
     */
    public function testOnziemeRenvoiDansLaJourneeEstRefuseMemeSiLeLimiteurHoraireEstLibre(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        for ($i = 1; $i <= 10; ++$i) {
            $this->reinitialiserLimiteurHoraire($user);
            $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);
            self::assertResponseRedirects('/fr/mon-compte', 303);
            self::assertCount(1, $this->emailsVerificationEnFile(), 'Renvoi '.$i.' : un e-mail.');
        }

        $this->reinitialiserLimiteurHoraire($user);
        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertResponseRedirects('/fr/mon-compte', 303);
        self::assertCount(0, $this->emailsVerificationEnFile(), 'Le 11e renvoi de la journée n\'envoie rien.');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Trop de demandes');
        $minutes = (int) preg_replace('/\D/u', '', (string) preg_replace('/^.*réessayez dans/u', '', $client->getCrawler()->filter('.flash-error')->text()));
        self::assertGreaterThan(60, $minutes, 'Le message annonce la plus longue attente (journalière), pas celle de l\'heure.');
    }

    public function testLePlafondJournalierEstParCompteUnAutreCompteNEstPasBloque(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $premier = $this->nonVerifie('premier@example.com');
        $client->loginUser($premier);
        for ($i = 1; $i <= 11; ++$i) {
            $this->reinitialiserLimiteurHoraire($premier);
            $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);
        }
        self::assertCount(0, $this->emailsVerificationEnFile(), 'Le premier compte est bloqué à son 11e renvoi.');

        $client->loginUser($this->nonVerifie('second@example.com'));
        $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);

        self::assertCount(1, $this->emailsVerificationEnFile(), 'Le second compte n\'est pas bloqué par le premier.');
    }

    public function testUnRefusHoraireNeConsommePasLeJetonJournalier(): void
    {
        $client = $this->client();
        $client->disableReboot();
        $user = $this->nonVerifie();
        $client->loginUser($user);

        // 3 acceptés puis 5 refusés par le limiteur horaire : seuls 3 jetons journaliers sont consommés.
        for ($i = 1; $i <= 8; ++$i) {
            $client->request('POST', '/fr/verification-email/renvoyer', ['_token' => 'csrf-token']);
        }

        $journalier = self::getContainer()->get('limiter.email_verification_daily')->create($user->getId()->toRfc4122());
        self::assertSame(7, $journalier->consume(0)->getRemainingTokens(), 'Les refus horaires ne consomment pas le plafond journalier.');
    }

    private function reinitialiserLimiteurHoraire(User $user): void
    {
        self::getContainer()->get('limiter.email_verification')->create($user->getId()->toRfc4122())->reset();
    }
}
