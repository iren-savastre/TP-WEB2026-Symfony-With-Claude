<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Catalog\Exception\StockAdjustmentException;
use App\Service\Catalog\StockAdjuster;
use App\Service\Order\AdminOrderTransitions;
use App\Service\Order\Exception\OrderTransitionException;
use App\Tests\Support\CatalogDonneesTrait;
use App\Tests\Support\EspionJournalAdmin;
use Monolog\Level;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Journal d'audit émis par les services eux-mêmes (hors contrôleur) : contenu et niveau. */
final class JournalAuditServicesTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private EspionJournalAdmin $journal;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->journal = EspionJournalAdmin::brancher(self::getContainer());
    }

    public function testAjustementDeStockJournaliseDeltaEtStocksAvantApres(): void
    {
        $produit = $this->creerProduit(['stock' => 10]);

        self::getContainer()->get(StockAdjuster::class)->adjust($produit, -4);

        $entrees = $this->journal->parAction('stock_adjust', Level::Info);
        self::assertCount(1, $entrees);
        self::assertSame('Product', $entrees[0]->context['entity']);
        self::assertSame($produit->getId()->toRfc4122(), $entrees[0]->context['id']);
        self::assertSame(-4, $entrees[0]->context['delta']);
        self::assertSame(10, $entrees[0]->context['stock_before']);
        self::assertSame(6, $entrees[0]->context['stock_after']);
    }

    public function testAjustementRefuseNeJournaliseAucuneModification(): void
    {
        $produit = $this->creerProduit(['stock' => 2]);

        try {
            self::getContainer()->get(StockAdjuster::class)->adjust($produit, -3);
            self::fail('Une StockAdjustmentException était attendue.');
        } catch (StockAdjustmentException) {
        }

        self::assertSame([], $this->journal->enregistrements, 'Un ajustement refusé ne laisse pas croire à une modification.');
    }

    public function testAjustementDeStockAvecAdminConnecteInscritSonUuidSansEmail(): void
    {
        $admin = UserFactory::new()->admin()->create(['email' => 'secret.admin@example.com']);
        $jeton = new \Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($admin, 'main', $admin->getRoles());
        self::getContainer()->get('security.token_storage')->setToken($jeton);

        self::getContainer()->get(StockAdjuster::class)->adjust($this->creerProduit(['stock' => 1]), 1);

        $entree = $this->journal->parAction('stock_adjust')[0];
        self::assertSame($admin->getId()->toRfc4122(), $entree->context['admin']);
        self::assertStringNotContainsString('secret.admin@example.com', $this->journal->toutEnTexte());
        self::assertStringNotContainsString((string) $admin->getPassword(), $this->journal->toutEnTexte());
    }

    public function testTransitionAdminReussieJournaliseLesStatutsAvantEtApres(): void
    {
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$this->creerProduit(['priceInCents' => 2500]), 1]],
        ]);

        self::getContainer()->get(AdminOrderTransitions::class)->apply($commande, OrderTransition::Ship);

        $entrees = $this->journal->parAction('transition', Level::Info);
        self::assertCount(1, $entrees);
        self::assertSame($commande->getReference(), $entrees[0]->context['reference']);
        self::assertSame('ship', $entrees[0]->context['transition']);
        self::assertSame('paid', $entrees[0]->context['status_before']);
        self::assertSame('shipped', $entrees[0]->context['status_after']);
        self::assertStringNotContainsString('Martin', $this->journal->toutEnTexte(), "Aucune adresse de livraison dans le journal.");
    }

    public function testTransitionAdminRefuseeNeJournalisePasDeSucces(): void
    {
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(),
            'status' => OrderStatus::Refunded,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon'),
            'lines' => [[$this->creerProduit(['priceInCents' => 2500]), 1]],
        ]);

        try {
            self::getContainer()->get(AdminOrderTransitions::class)->apply($commande, OrderTransition::Ship);
            self::fail('Une OrderTransitionException était attendue.');
        } catch (OrderTransitionException) {
        }

        self::assertCount(0, $this->journal->parAction('transition', Level::Info));
    }
}
