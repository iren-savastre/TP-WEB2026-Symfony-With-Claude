<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Order;

use App\Entity\Order;
use App\Enum\AppLocale;
use App\Enum\OrderEmail;
use App\Service\Order\OrderMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Le contexte d'un e-mail mis en file ne contient que des valeurs simples, contrôlées aussi à l'exécution
 * (ADR 0011 §8, contre-audit de l'étape 17) : une entité y copierait le graphe Doctrine dans messenger_messages.
 */
final class OrderMailerTest extends TestCase
{
    /** @var list<RawMessage> */
    private array $envoyes = [];

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valeursRefusees(): iterable
    {
        yield 'entité' => [new Order(AppLocale::Fr)];
        yield 'objet quelconque' => [new \stdClass()];
        yield 'tableau' => [['order' => 'x']];
        yield 'enum' => [OrderEmail::Shipped];
    }

    #[DataProvider('valeursRefusees')]
    public function testUnContexteNonScalaireEstRefuseSansRienEnvoyer(mixed $valeur): void
    {
        try {
            $this->mailer()->send($this->commande(), OrderEmail::Shipped, ['piege' => $valeur]);
            self::fail('Une valeur non scalaire aurait dû être refusée.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('« piege »', $e->getMessage());
        }

        self::assertSame([], $this->envoyes, 'Aucun e-mail ne part si le contexte est refusé.');
    }

    public function testLesValeursSimplesSontAcceptees(): void
    {
        $this->mailer()->send($this->commande(), OrderEmail::Cancelled, ['reason' => 'admin', 'n' => 1, 'b' => true, 'vide' => null]);

        self::assertCount(1, $this->envoyes);
        $courriel = $this->envoyes[0];
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertSame('admin', $courriel->getContext()['reason']);
    }

    public function testLeNomDeLaBoutiqueEstTraduitDansLaLangueDeLaCommandeEtVoyageEnChaine(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
            $this->envoyes[] = $message;
        });
        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willReturnCallback(static fn (string $cle, array $parametres = [], ?string $domaine = null, ?string $langue = null): string => match ([$cle, $domaine, $langue]) {
            ['brand.name', 'messages', 'ro'] => 'Suflul Carpaților',
            ['brand.name', 'messages', 'fr'] => 'Souffle des Carpates',
            default => 'Objet',
        });

        (new OrderMailer($mailer, $traducteur, 'boutique@example.com'))
            ->send((new Order(AppLocale::Ro))->setCustomerEmail('client@example.com'), OrderEmail::Shipped);

        self::assertCount(1, $this->envoyes);
        $courriel = $this->envoyes[0];
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertSame('Suflul Carpaților', $courriel->getFrom()[0]->getName(), 'Expéditeur dans la langue de la commande, pas en français.');
        self::assertSame('boutique@example.com', $courriel->getFrom()[0]->getAddress());
        self::assertSame('Suflul Carpaților', $courriel->getContext()['shopName'] ?? null, 'Nom déjà traduit, en chaîne simple (ADR 0011 §8).');
    }

    private function mailer(): OrderMailer
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $message): void {
            $this->envoyes[] = $message;
        });
        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willReturn('Objet');

        return new OrderMailer($mailer, $traducteur, 'boutique@example.com');
    }

    private function commande(): Order
    {
        return (new Order(AppLocale::Fr))->setCustomerEmail('client@example.com');
    }
}
