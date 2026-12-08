<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Product;
use App\Entity\User;
use App\Enum\AppLocale;
use App\Enum\InstrumentFamily;
use App\Enum\OrderStatus;
use App\Enum\ProductCondition;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démonstration : catalogue clarinettes et pianos, utilisateurs, commandes.
 *
 * Comptes de démo (mot de passe : « password ») :
 *  - admin@example.com  (ROLE_ADMIN)
 *  - client@example.com (ROLE_USER)
 *
 * Les images sources sont versionnées dans src/DataFixtures/images/ et copiées dans
 * public/uploads/products/ (ce dossier reste ignoré par Git).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function build(): void
    {
        $this->copyImages();

        $users = $this->createUsers();
        $products = $this->createCatalogue();
        $this->createOrders($users, $products);
    }

    private function copyImages(): void
    {
        $filesystem = new Filesystem();
        $source = $this->projectDir.'/src/DataFixtures/images';
        $target = $this->projectDir.'/public/uploads/products';
        $filesystem->mkdir($target);

        foreach (glob($source.'/*.jpg') ?: [] as $file) {
            $filesystem->copy($file, $target.'/'.basename($file), true);
        }
    }

    /**
     * @return array<string, User>
     */
    private function createUsers(): array
    {
        $users = [
            'admin' => UserFactory::new()->admin()->create(['email' => 'admin@example.com', 'firstName' => 'Camille', 'lastName' => 'Administrateur']),
            'client' => UserFactory::createOne(['email' => 'client@example.com', 'firstName' => 'Julien', 'lastName' => 'Martin']),
            'lea' => UserFactory::createOne(['email' => 'lea.dubois@example.com', 'firstName' => 'Léa', 'lastName' => 'Dubois']),
            'marc' => UserFactory::createOne(['email' => 'marc.lefevre@example.com', 'firstName' => 'Marc', 'lastName' => 'Lefèvre']),
            'sofia' => UserFactory::createOne(['email' => 'sofia.janssens@example.com', 'firstName' => 'Sofia', 'lastName' => 'Janssens']),
        ];

        foreach ($users as $key => $user) {
            $this->addState('user_'.$key, $user);
        }

        return $users;
    }

    /**
     * @return array<string, Product> produits indexés par leur slug
     */
    private function createCatalogue(): array
    {
        $categories = [];
        foreach (['Clarinettes en si bémol', 'Clarinettes en la et clarinettes basses', 'Becs, anches et ligatures', 'Étuis et entretien', 'Pianos à queue', 'Pianos droits', 'Banquettes et accessoires', 'Métronomes et accompagnement'] as $position => $name) {
            $categories[$name] = CategoryFactory::createOne(['name' => $name, 'position' => $position]);
        }

        $products = [];
        foreach ($this->catalogue() as [$catName, $family, $name, $brand, $year, $condition, $price, $stock, $image, $description]) {
            $product = ProductFactory::createOne([
                'category' => $categories[$catName],
                'family' => $family,
                'name' => $name,
                'brand' => $brand,
                'yearOfManufacture' => $year,
                'condition' => $condition,
                'priceInCents' => $price,
                'stock' => $stock,
                'imageFilename' => $image.'.jpg',
                'description' => $description,
            ]);
            $products[$product->getSlug()] = $product;
        }

        return $products;
    }

    /**
     * @param array<string, User>    $users
     * @param array<string, Product> $products
     */
    private function createOrders(array $users, array $products): void
    {
        $p = static fn (string $slug): Product => $products[$slug];
        $now = new \DateTimeImmutable();
        $ago = static fn (string $interval): \DateTimeImmutable => $now->modify('-'.$interval);

        $client = $users['client'];
        $adresseClient = OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon');
        $adresseLea = OrderFactory::address('Léa Dubois', '5 avenue du Conservatoire', '75009', 'Paris', 'Bâtiment B');
        $adresseMarc = OrderFactory::address('Marc Lefèvre', '8 place Saint-Lambert', '4000', 'Liège');

        // Commande en attente de paiement (le panier vit en session : aucune commande « cart » en base).
        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('anches-vandoren-v12-boite-de-10'), 2], [$p('metronome-wittner-mecanique-acajou'), 1]],
            'createdAt' => $ago('2 hours'),
        ]);

        OrderFactory::createOne([
            'user' => $users['lea'],
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => $adresseLea,
            'lines' => [[$p('clarinette-buffet-crampon-e11-si-bemol'), 1], [$p('ligature-bg-tradition-argentee'), 1]],
            'createdAt' => $ago('1 day'),
        ]);

        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::Paid,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('banquette-de-piano-reglable-hetre-noir'), 1], [$p('metronome-seth-thomas-vintage-1950'), 1]],
            'createdAt' => $ago('3 days'),
            'paidAt' => $ago('3 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['marc'],
            'status' => OrderStatus::Shipped,
            'shippingAddress' => $adresseMarc,
            'locale' => AppLocale::Nl,
            'lines' => [[$p('clarinette-basse-selmer-privilege'), 1], [$p('etui-clarinette-basse-rigide'), 1]],
            'createdAt' => $ago('12 days'),
            'paidAt' => $ago('12 days'),
            'shippedAt' => $ago('9 days'),
        ]);

        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::Shipped,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('anches-vandoren-v12-boite-de-10'), 3], [$p('bec-vandoren-b45-13-series'), 1], [$p('chiffon-de-nettoyage-microfibre'), 2]],
            'createdAt' => $ago('30 days'),
            'paidAt' => $ago('30 days'),
            'shippedAt' => $ago('28 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['sofia'],
            'status' => OrderStatus::Cancelled,
            'shippingAddress' => OrderFactory::address('Sofia Janssens', '21 Meir', '2000', 'Anvers'),
            'locale' => AppLocale::En,
            'lines' => [[$p('piano-droit-yamaha-u1-noir-laque'), 1]],
            'createdAt' => $ago('6 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['lea'],
            'status' => OrderStatus::Refunded,
            'shippingAddress' => $adresseLea,
            'lines' => [[$p('clarinette-yamaha-ycl-255-si-bemol'), 1]],
            'createdAt' => $ago('45 days'),
            'paidAt' => $ago('45 days'),
        ]);
    }

    /**
     * @return list<array{string, InstrumentFamily, string, string, ?int, ProductCondition, int, int, string, string}>
     */
    private function catalogue(): array
    {
        $c = InstrumentFamily::Clarinet;
        $pi = InstrumentFamily::Piano;
        $n = ProductCondition::New;
        $u = ProductCondition::Used;
        $r = ProductCondition::Restored;

        return [
            // Clarinettes en si bémol
            ['Clarinettes en si bémol', $c, 'Clarinette Buffet Crampon E11 si bémol', 'Buffet Crampon', null, $n, 139900, 4, 'clarinette-sib', 'Clarinette d\'étude en grenadille, 17 clés et 6 anneaux, système Boehm. Un instrument fiable pour progresser.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Buffet Crampon R13 si bémol', 'Buffet Crampon', null, $n, 389000, 2, 'clarinette-sib', 'Le modèle de référence des orchestres : sonorité ronde et justesse exemplaire, grenadille sélectionnée.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Yamaha YCL-255 si bémol', 'Yamaha', null, $n, 69900, 8, 'clarinette-sib', 'Clarinette en ABS robuste, idéale pour les premières années d\'apprentissage.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Selmer Paris Series 10 si bémol', 'Selmer', null, $n, 259000, 3, 'clarinette-sib', 'Instrument de niveau avancé à la projection généreuse et au timbre chaleureux.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Selmer Mark VI vintage', 'Selmer', 1962, $r, 289000, 1, 'clarinette-sib', 'Rare clarinette des années 1960, révisée par notre atelier : tampons neufs, liège remplacé, mécanique réglée.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Leblanc Paris Symphonie', 'Leblanc', 1978, $u, 119000, 1, 'clarinette-sib', 'Clarinette d\'occasion en bon état, un classique des conservatoires français.'],
            ['Clarinettes en si bémol', $c, 'Clarinette Buffet Crampon Tosca si bémol', 'Buffet Crampon', null, $n, 549000, 1, 'clarinette-sib', 'Haut de gamme : clés argentées, perce optimisée, réponse immédiate dans tous les registres.'],
            // Clarinettes en la et basses
            ['Clarinettes en la et clarinettes basses', $c, 'Clarinette en la Buffet Crampon R13', 'Buffet Crampon', null, $n, 429000, 2, 'clarinette-la', 'Clarinette en la au timbre soyeux, indispensable pour le répertoire symphonique.'],
            ['Clarinettes en la et clarinettes basses', $c, 'Clarinette en la Selmer Privilège', 'Selmer', 1995, $u, 310000, 1, 'clarinette-la', 'Modèle d\'occasion révisé, bague et pavillon d\'origine.'],
            ['Clarinettes en la et clarinettes basses', $c, 'Clarinette basse Selmer Privilège', 'Selmer', null, $n, 689000, 1, 'clarinette-basse', 'Clarinette basse descendant au do grave, sonorité profonde et boisée.'],
            ['Clarinettes en la et clarinettes basses', $c, 'Clarinette basse Buffet Crampon Prestige', 'Buffet Crampon', 2009, $u, 549000, 1, 'clarinette-basse', 'Instrument de concert d\'occasion en excellent état, livrée avec son étui d\'origine.'],
            ['Clarinettes en la et clarinettes basses', $c, 'Clarinette basse Yamaha YCL-221', 'Yamaha', null, $n, 349000, 2, 'clarinette-basse', 'Clarinette basse d\'étude jusqu\'au mi bémol grave, mécanique précise.'],
            // Becs, anches, ligatures
            ['Becs, anches et ligatures', $c, 'Anches Vandoren V12 boîte de 10', 'Vandoren', null, $n, 3990, 60, 'bec-anches', 'Anches de force 3, coupe fine pour une attaque nette et un son brillant.'],
            ['Becs, anches et ligatures', $c, 'Anches Vandoren 56 Rue Lepic boîte de 5', 'Vandoren', null, $n, 2490, 40, 'bec-anches', 'Anches à profil spécial pour un son rond et sombre.'],
            ['Becs, anches et ligatures', $c, 'Bec Vandoren B45 13 Series', 'Vandoren', null, $n, 18900, 12, 'bec-anches', 'Bec en ébonite, ouverture moyenne, pour jazz comme pour classique.'],
            ['Becs, anches et ligatures', $c, 'Bec Selmer Paris HS** vintage', 'Selmer', 1975, $u, 14900, 2, 'bec-anches', 'Bec d\'époque, table plane vérifiée, recherché par les collectionneurs.'],
            ['Becs, anches et ligatures', $c, 'Ligature BG Tradition argentée', 'BG France', null, $n, 6900, 15, 'bec-anches', 'Ligature argentée à deux vis, serrage uniforme.'],
            // Étuis et entretien
            ['Étuis et entretien', $c, 'Étui clarinette si bémol double rigide', 'Buffet Crampon', null, $n, 17900, 9, 'etui', 'Étui rigide doublé, deux clarinettes, compartiment accessoires.'],
            ['Étuis et entretien', $c, 'Étui clarinette basse rigide', 'Selmer', null, $n, 28900, 4, 'etui', 'Étui moulé pour clarinette basse avec bandoulière.'],
            ['Étuis et entretien', $c, 'Chiffon de nettoyage microfibre', 'Vandoren', null, $n, 1290, 100, 'accessoire', 'Chiffon d\'entretien pour corps et mécanique.'],
            ['Étuis et entretien', $c, 'Graisse pour liège et tenons', 'Selmer', null, $n, 890, 80, 'accessoire', 'Graisse neutre pour assemblages en liège.'],
            // Pianos à queue
            ['Pianos à queue', $pi, 'Piano à queue Steinway & Sons Modèle B', 'Steinway & Sons', 1998, $u, 9800000, 1, 'piano-queue', 'Piano de concert de 211 cm, révisé, table d\'harmonie d\'origine, sonorité exceptionnelle.'],
            ['Pianos à queue', $pi, 'Piano à queue Steinway & Sons Modèle M', 'Steinway & Sons', 1927, $r, 7900000, 1, 'piano-queue', 'Pièce de collection des années 1920, entièrement restaurée : marteaux neufs et finition refaite.'],
            ['Pianos à queue', $pi, 'Piano à queue Bechstein Modèle A 190', 'Bechstein', 2004, $u, 6500000, 1, 'piano-queue', 'Piano à queue allemand de 190 cm, timbre clair et touche précise.'],
            ['Pianos à queue', $pi, 'Piano à queue Pleyel Modèle 3', 'Pleyel', 1935, $r, 3900000, 1, 'piano-queue', 'Pleyel Art déco de 1935, restauré. Une rareté pour les amateurs de répertoire français.'],
            ['Pianos à queue', $pi, 'Piano à queue Yamaha C3X', 'Yamaha', null, $n, 3990000, 2, 'piano-queue', 'Piano de 186 cm, mécanique réactive, très apprécié des conservatoires.'],
            // Pianos droits
            ['Pianos droits', $pi, 'Piano droit Yamaha U1 noir laqué', 'Yamaha', null, $n, 749000, 3, 'piano-droit', 'Piano droit de 121 cm, référence mondiale de sa catégorie.'],
            ['Pianos droits', $pi, 'Piano droit Pleyel Modèle P 118', 'Pleyel', 1965, $u, 280000, 1, 'piano-droit', 'Piano droit français d\'occasion, accordé et révisé.'],
            ['Pianos droits', $pi, 'Piano droit Bechstein Millenium 116', 'Bechstein', 2001, $u, 480000, 1, 'piano-droit', 'Piano droit allemand de 116 cm au timbre noble.'],
            ['Pianos droits', $pi, 'Piano droit Schimmel Classic', 'Schimmel', null, $n, 899000, 2, 'piano-droit', 'Piano droit neuf à la facture soignée, silencieux en option.'],
            ['Pianos droits', $pi, 'Piano droit Érard 1890', 'Érard', 1890, $r, 520000, 1, 'piano-droit', 'Piano de collection du XIXe siècle, mécanique d\'origine restaurée, ébénisterie en palissandre.'],
            // Banquettes
            ['Banquettes et accessoires', $pi, 'Banquette de piano réglable hêtre noir', 'Yamaha', null, $n, 14900, 12, 'banquette', 'Banquette à hauteur réglable, assise capitonnée.'],
            ['Banquettes et accessoires', $pi, 'Banquette de concert double Steinway', 'Steinway & Sons', null, $n, 42900, 3, 'banquette', 'Banquette en bois massif pour duo, finition noir brillant.'],
            ['Banquettes et accessoires', $pi, 'Housse de protection pour piano à queue', 'Bechstein', null, $n, 22900, 6, 'accessoire', 'Housse matelassée à bandes élastiques.'],
            // Métronomes
            ['Métronomes et accompagnement', $pi, 'Métronome Wittner mécanique acajou', 'Wittner', null, $n, 8900, 14, 'metronome', 'Métronome à pendule, mécanisme suisse, boîtier en acajou.'],
            ['Métronomes et accompagnement', $pi, 'Métronome Seth Thomas vintage 1950', 'Seth Thomas', 1950, $r, 12900, 2, 'metronome', 'Métronome de collection révisé, balancier calibré.'],
            ['Métronomes et accompagnement', $pi, 'Métronome numérique Korg TM-60', 'Korg', null, $n, 3490, 25, 'metronome', 'Métronome et accordeur numérique avec tonalité de référence.'],
        ];
    }
}
