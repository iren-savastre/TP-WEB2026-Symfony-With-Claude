<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\OrderPaidSubscriber;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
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

        $abonne = new OrderPaidSubscriber($repository, $em, $mailer, $this->createStub(TranslatorInterface::class), 'boutique@example.com', 'Boutique');
        $abonne->onPaid(new CompletedEvent(new \stdClass(), new Marking()));
    }
}
