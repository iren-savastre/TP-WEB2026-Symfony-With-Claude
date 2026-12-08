<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Product;
use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Formulaire « Ajuster le stock » du back-office : delta relatif, jamais négatif. */
final class AdminStockTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    private function admin(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) self::getContainer()->get(Connection::class)
            ->fetchOne('SELECT stock FROM product WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function url(Product $produit): string
    {
        return '/admin/product/'.$produit->getId()->toRfc4122().'/ajuster-stock';
    }

    private function soumettre(KernelBrowser $client, Product $produit, string $delta): void
    {
        $crawler = $client->request('GET', $this->url($produit));
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton("Enregistrer l'ajustement")->form(['stock_adjustment[delta]' => $delta]));
    }

    public function testFormulaireReserveAuxAdministrateurs(): void
    {
        $client = static::createClient();
        $produit = $this->creerProduit(['stock' => 5]);

        $client->request('GET', $this->url($produit));
        self::assertResponseRedirects('/fr/connexion', 302);

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', $this->url($produit));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAjustementPositif(): void
    {
        $client = $this->admin();
        $produit = $this->creerProduit(['stock' => 5]);

        $this->soumettre($client, $produit, '7');

        self::assertResponseRedirects();
        self::assertSame(12, $this->stockEnBase($produit));
        $client->followRedirect();
        self::assertSelectorTextContains('body', '12 en stock');
    }

    public function testAjustementNegatif(): void
    {
        $client = $this->admin();
        $produit = $this->creerProduit(['stock' => 5]);

        $this->soumettre($client, $produit, '-5');

        self::assertResponseRedirects();
        self::assertSame(0, $this->stockEnBase($produit));
    }

    public function testRefusSousZero(): void
    {
        $client = $this->admin();
        $produit = $this->creerProduit(['stock' => 3]);

        $this->soumettre($client, $produit, '-4');

        self::assertResponseRedirects();
        self::assertSame(3, $this->stockEnBase($produit));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Stock insuffisant');
    }

    public function testValeursInvalidesRefusees(): void
    {
        $client = $this->admin();
        $produit = $this->creerProduit(['stock' => 3]);

        foreach (['0', '1001', '-1001', ''] as $delta) {
            $this->soumettre($client, $produit, $delta);
            self::assertResponseStatusCodeSame(422, 'delta « '.$delta.' »');
            self::assertSame(3, $this->stockEnBase($produit));
        }
    }

    public function testPostSansJetonCsrfRefuse(): void
    {
        $client = $this->admin();
        $produit = $this->creerProduit(['stock' => 3]);

        $client->request('POST', $this->url($produit), ['stock_adjustment' => ['delta' => '10']]);

        self::assertSame(3, $this->stockEnBase($produit));
    }
}
