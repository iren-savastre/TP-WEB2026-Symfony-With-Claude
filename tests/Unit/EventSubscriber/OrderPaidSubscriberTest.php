<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\Order;
use App\Enum\AppLocale;
use App\EventSubscriber\OrderPaidSubscriber;
use App\Repository\ProductRepository;
use App\Service\Order\OrderMailer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OrderPaidSubscriberTest extends TestCase
{
    public function testUnSujetQuiNEstPasUneCommandeNeDeclencheNiStockNiEmail(): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::never())->method('decrementStock');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('refresh');

        $abonne = new OrderPaidSubscriber($repository, $em, new OrderMailer($mailer, $this->createStub(TranslatorInterface::class), 'boutique@example.com'));
        $abonne->onPaid(new CompletedEvent(new \stdClass(), new Marking()));
    }

    public function testLEmailPorteLaLangueDeLaCommandeEtSonObjetEstTraduitDansCetteLangue(): void
    {
        $commande = new Order(AppLocale::Nl);
        $commande->setCustomerEmail('klant@example.com');

        $traducteur = $this->createMock(TranslatorInterface::class);
        $traducteur->expects(self::exactly(2))
            ->method('trans')
            ->willReturnCallback(static fn (string $cle, array $parametres = [], ?string $domaine = null, ?string $langue = null): string => match ([$cle, $parametres, $domaine, $langue]) {
                ['brand.name', [], 'messages', 'nl'] => 'Adem van de Karpaten',
                ['order_confirmation.subject', ['reference' => $commande->getReference()], 'emails', 'nl'] => 'Bevestiging van uw bestelling',
                default => throw new \LogicException('Traduction inattendue : '.$cle.' ('.$domaine.', '.$langue.')'),
            });
        $envoye = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (RawMessage $message) use (&$envoye): void {
            $envoye = $message;
        });

        $abonne = new OrderPaidSubscriber($this->createStub(ProductRepository::class), $this->createStub(EntityManagerInterface::class), new OrderMailer($mailer, $traducteur, 'boutique@example.com'));
        $abonne->onPaid(new CompletedEvent($commande, new Marking()));

        self::assertInstanceOf(TemplatedEmail::class, $envoye);
        self::assertSame('nl', $envoye->getLocale());
        self::assertSame('Bevestiging van uw bestelling', $envoye->getSubject());
        self::assertSame('Adem van de Karpaten', $envoye->getFrom()[0]->getName(), 'Expéditeur nommé dans la langue de la commande.');
    }

    public function testUneCommandeSansLangueExpliciteEnvoieEnFrancais(): void
    {
        $commande = new Order();
        $commande->setCustomerEmail('client@example.com');

        $envoye = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willReturnCallback(static function (RawMessage $message) use (&$envoye): void {
            $envoye = $message;
        });

        $abonne = new OrderPaidSubscriber($this->createStub(ProductRepository::class), $this->createStub(EntityManagerInterface::class), new OrderMailer($mailer, $this->createStub(TranslatorInterface::class), 'boutique@example.com'));
        $abonne->onPaid(new CompletedEvent($commande, new Marking()));

        self::assertInstanceOf(TemplatedEmail::class, $envoye);
        self::assertSame('fr', $envoye->getLocale());
    }
}
