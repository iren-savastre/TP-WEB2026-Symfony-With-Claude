<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\UserFactory;
use App\Tests\Support\CatalogDonneesTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Non-régression F1 : le message flash du back-office est échappé (pas de XSS stockée via le nom d'un produit). */
final class AdminFlashEchappementTest extends WebTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    public function testLeNomDuProduitDansLeMessageFlashEstEchappe(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = $this->creerProduit(['name' => '<script>alert(1)</script>Clarinette', 'stock' => 5]);

        $crawler = $client->request('GET', '/admin/product/'.$produit->getId()->toRfc4122().'/ajuster-stock');
        $client->submit($crawler->selectButton("Enregistrer l'ajustement")->form(['stock_adjustment[delta]' => '2']));
        self::assertResponseRedirects();
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('ajusté de +2', $html, 'Le message flash doit être affiché.');
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Clarinette', $html, 'Le nom doit apparaître échappé.');
        self::assertStringNotContainsString('<script>alert(1)</script>', $html, 'La balise brute ne doit jamais être rendue.');
    }
}
