<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Dto\RegistrationData;
use App\Enum\AppLocale;
use App\Repository\UserRepository;
use App\Service\Security\EmailVerificationMailer;
use App\Service\Security\UserRegistration;
use App\Tests\Support\LiensVerificationEmailTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * E-mail de vérification de l'adresse (ADR 0012 §2 et §6) : mis en file à l'inscription, dans la langue de la requête,
 * contenu fixe, contexte scalaire, lien absolu signé, rendu HTML et texte.
 */
final class EmailVerificationEnvoiTest extends KernelTestCase
{
    use Factories;
    use LiensVerificationEmailTrait;
    use ResetDatabase;

    private function donnees(): RegistrationData
    {
        $donnees = new RegistrationData();
        $donnees->firstName = 'Zébulon';
        $donnees->lastName = 'Quasimodo';
        $donnees->email = 'Zebulon@Example.COM';
        $donnees->plainPassword = 'Xk9#vQ2!mLw7Zr4pT';

        return $donnees;
    }

    /** Rendu réel (BodyRenderer + LocaleSwitcher), comme dans le worker Messenger. */
    private function rendre(TemplatedEmail $courriel): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new MessageEvent($courriel, Envelope::create($courriel), 'smtp'));
    }

    public function testLInscriptionCreeUnCompteNonVerifie(): void
    {
        self::bootKernel();

        $utilisateur = self::getContainer()->get(UserRegistration::class)->register($this->donnees(), AppLocale::Fr);

        self::assertFalse($utilisateur->isEmailVerified());
        self::assertNull($utilisateur->getEmailVerifiedAt());
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertFalse(self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'zebulon@example.com'])->isEmailVerified(), 'Non vérifié aussi en base.');
    }

    /**
     * @return iterable<string, array{AppLocale}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => [AppLocale::Fr];
        yield 'ro' => [AppLocale::Ro];
        yield 'en' => [AppLocale::En];
        yield 'nl' => [AppLocale::Nl];
    }

    #[DataProvider('langues')]
    public function testUnEmailEstMisEnFileDansLaLangueDeLURLAvecLeBonDestinataire(AppLocale $langue): void
    {
        self::bootKernel();

        self::getContainer()->get(UserRegistration::class)->register($this->donnees(), $langue);

        $emails = $this->emailsVerificationEnFile();
        self::assertCount(1, $emails, 'Exactement un e-mail de vérification est mis en file.');
        $courriel = $emails[0];
        self::assertSame($langue->value, $courriel->getLocale());
        self::assertCount(1, $courriel->getTo());
        self::assertSame('zebulon@example.com', $courriel->getTo()[0]->getAddress(), 'Destinataire = adresse saisie (normalisée), rien d\'autre.');
        self::assertSame('', $courriel->getTo()[0]->getName(), 'Aucun nom (texte saisi) dans l\'en-tête To.');
        $traducteur = self::getContainer()->get('translator');
        $nom = $traducteur->trans('brand.name', [], 'messages', $langue->value);
        self::assertSame(
            $traducteur->trans('email_verification.subject', ['shop_name' => $nom], 'emails', $langue->value),
            $courriel->getSubject(),
        );
        self::assertStringNotContainsStringIgnoringCase('Zébulon', (string) $courriel->getSubject());
        self::assertStringContainsString('/'.$langue->value.'/verification-email', $courriel->getContext()['verificationUrl']);
    }

    public function testLeSujetFrancaisEtRoumainDifferent(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(UserRegistration::class);
        $service->register($this->donnees(), AppLocale::Fr);
        $autre = $this->donnees();
        $autre->email = 'autre@example.com';
        $service->register($autre, AppLocale::Ro);

        $emails = $this->emailsVerificationEnFile();
        self::assertSame('Confirmez votre adresse e-mail chez Souffle des Carpates', $emails[0]->getSubject());
        self::assertSame('Confirmați adresa dumneavoastră de e-mail la Suflul Carpaților', $emails[1]->getSubject());
    }

    public function testLeContexteEstStrictementScalaireEtLeLienAbsoluEtSigne(): void
    {
        self::bootKernel();
        self::getContainer()->get(UserRegistration::class)->register($this->donnees(), AppLocale::Ro);

        $contexte = $this->emailsVerificationEnFile()[0]->getContext();

        $cles = array_keys($contexte);
        sort($cles);
        self::assertSame(['expiresInHours', 'shopName', 'verificationUrl'], $cles, 'Clés attendues : verificationUrl, expiresInHours, shopName.');
        foreach ($contexte as $cle => $valeur) {
            self::assertTrue(\is_scalar($valeur), \sprintf('« %s » doit être scalaire, %s reçu.', $cle, get_debug_type($valeur)));
        }
        self::assertSame(24, $contexte['expiresInHours']);
        self::assertSame('Suflul Carpaților', $contexte['shopName'], 'Nom de la boutique déjà traduit dans la langue de l\'e-mail (chaîne).');

        $url = $contexte['verificationUrl'];
        self::assertStringStartsWith('http', $url, 'Lien absolu.');
        self::assertSame('/ro/verification-email', parse_url($url, \PHP_URL_PATH), 'Route app_verify_email avec _locale.');
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $requete);
        self::assertArrayHasKey('token', $requete);
        self::assertArrayHasKey('expires', $requete);
        self::assertArrayHasKey('signature', $requete, 'URL signée.');
        self::assertEqualsWithDelta(time() + 86400, (int) $requete['expires'], 5, 'Validité de 24 heures.');
    }

    /**
     * @return iterable<string, array{AppLocale, string, string}> [langue, durée attendue, libellé du lien]
     */
    public static function rendus(): iterable
    {
        yield 'fr' => [AppLocale::Fr, 'Ce lien est valable 24 heures.', 'Confirmer mon adresse e-mail'];
        yield 'ro' => [AppLocale::Ro, 'Acest link este valabil 24 de ore.', 'Confirm adresa mea de e-mail'];
        yield 'en' => [AppLocale::En, 'This link is valid for 24 hours.', 'Confirm my email address'];
        yield 'nl' => [AppLocale::Nl, 'Deze link is 24 uur geldig.', 'Mijn e-mailadres bevestigen'];
    }

    #[DataProvider('rendus')]
    public function testLeRenduHtmlEtTexteContientLeLienLaDureeEtAucunTexteSaisi(AppLocale $langue, string $duree, string $libelle): void
    {
        self::bootKernel();
        self::getContainer()->get(UserRegistration::class)->register($this->donnees(), $langue);
        $courriel = $this->emailsVerificationEnFile()[0];
        $url = $courriel->getContext()['verificationUrl'];

        $this->rendre($courriel);

        $html = (string) $courriel->getHtmlBody();
        $texte = (string) $courriel->getTextBody();
        self::assertStringContainsString($duree, $html);
        self::assertStringContainsString($duree, $texte);
        self::assertStringContainsString($libelle, $html);
        self::assertStringContainsString($libelle, $texte);
        self::assertStringContainsString('href="'.htmlspecialchars($url, \ENT_QUOTES).'"', $html, 'Lien HTML : « & » échappé en « &amp; ».');
        self::assertStringContainsString($url, $texte, 'Lien brut dans la version texte.');
        foreach (['Zébulon', 'Quasimodo', 'zebulon@example.com', 'Zebulon'] as $saisi) {
            self::assertStringNotContainsString($saisi, $html, 'Aucun texte saisi par l\'inscrit dans le HTML.');
            self::assertStringNotContainsString($saisi, $texte, 'Aucun texte saisi par l\'inscrit dans le texte.');
        }
        self::assertStringNotContainsString('{', $html, 'Aucun paramètre ICU non résolu.');
        self::assertStringNotContainsString('{', $texte);
    }

    /**
     * Noms validés par l'utilisateur (amendement de l'ADR 0009, 2026-12-10).
     *
     * @return iterable<string, array{AppLocale, string}>
     */
    public static function nomsDeLaBoutique(): iterable
    {
        yield 'fr' => [AppLocale::Fr, 'Souffle des Carpates'];
        yield 'en' => [AppLocale::En, 'Breath of the Carpathians'];
        yield 'nl' => [AppLocale::Nl, 'Adem van de Karpaten'];
        yield 'ro' => [AppLocale::Ro, 'Suflul Carpaților'];
    }

    #[DataProvider('nomsDeLaBoutique')]
    public function testLeNomDeLaBoutiqueEstTraduitDansLExpediteurLObjetEtLeCorpsMemeRenduParLeWorker(AppLocale $langue, string $nom): void
    {
        self::bootKernel();
        self::getContainer()->get(UserRegistration::class)->register($this->donnees(), $langue);
        $courriel = $this->emailsVerificationEnFile()[0];

        self::assertSame($nom, $courriel->getFrom()[0]->getName(), 'Nom de l\'expéditeur dans la langue de l\'e-mail.');
        self::assertSame('boutique@example.com', $courriel->getFrom()[0]->getAddress());
        self::assertStringContainsString($nom, (string) $courriel->getSubject());
        self::assertSame($nom, $courriel->getContext()['shopName']);

        // Comme dans le worker : message désérialisé, rendu hors requête, avec une autre langue courante.
        $copie = unserialize(serialize($courriel));
        self::assertInstanceOf(TemplatedEmail::class, $copie);
        self::getContainer()->get('translator')->setLocale(AppLocale::Fr === $langue ? 'en' : 'fr');
        $this->rendre($copie);

        $html = (string) $copie->getHtmlBody();
        $texte = (string) $copie->getTextBody();
        self::assertStringContainsString(htmlspecialchars($nom, \ENT_QUOTES), $html, 'Nom traduit dans le corps HTML.');
        self::assertStringContainsString($nom, $texte, 'Nom traduit dans le corps texte.');
        foreach (['Souffle des Carpates', 'Breath of the Carpathians', 'Adem van de Karpaten', 'Suflul Carpaților'] as $autre) {
            if ($autre !== $nom) {
                self::assertStringNotContainsString($autre, $html, 'Aucun nom d\'une autre langue.');
                self::assertStringNotContainsString($autre, $texte, 'Aucun nom d\'une autre langue.');
            }
        }
    }

    public function testLePluralIcuDuLienAuSingulierQuandIlResteUneHeure(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');

        $html = $twig->render('emails/email_verification.html.twig', ['verificationUrl' => 'http://localhost/fr/x', 'expiresInHours' => 1, 'shopName' => 'Boutique']);

        self::assertStringContainsString('Ce lien est valable 1 heure.', $html);
    }

    public function testLesValeursDuContexteSontEchappeesDansLeHtml(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');

        $html = $twig->render('emails/email_verification.html.twig', [
            'verificationUrl' => 'http://localhost/fr/verification-email?a=1&token="><script>alert(1)</script>',
            'expiresInHours' => 24,
            'shopName' => '<script>alert(2)</script>',
        ]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(2)&lt;/script&gt;', $html);
        self::assertStringContainsString('a=1&amp;token=&quot;&gt;&lt;script&gt;', $html);
    }

    public function testCompteEtMessageSontDansLaMemeTransactionUnEchecDEnvoiAnnuleLeCompte(): void
    {
        self::bootKernel();
        $mailerEnPanne = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \RuntimeException('Transport indisponible.');
            }
        };
        $mailer = new EmailVerificationMailer(
            $mailerEnPanne,
            self::getContainer()->get('translator'),
            self::getContainer()->get(\SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface::class),
            self::getContainer()->get('clock'),
            'boutique@example.com',
        );
        $service = new UserRegistration(
            self::getContainer()->get(EntityManagerInterface::class),
            self::getContainer()->get('security.user_password_hasher'),
            $mailer,
        );

        try {
            $service->register($this->donnees(), AppLocale::Fr);
            self::fail('L\'échec d\'envoi aurait dû remonter.');
        } catch (\RuntimeException $e) {
            self::assertSame('Transport indisponible.', $e->getMessage());
        }

        // Nouvelle connexion logique : l'EntityManager est fermé après l'exception.
        $nb = (int) self::getContainer()->get('doctrine')->getConnection()->fetchOne('SELECT COUNT(*) FROM `user`');
        self::assertSame(0, $nb, 'Le compte est annulé avec le message : tout ou rien.');
    }
}
