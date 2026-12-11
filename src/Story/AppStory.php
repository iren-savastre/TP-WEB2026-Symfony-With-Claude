<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Category;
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
use Symfony\Component\Yaml\Yaml;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démonstration : catalogue flûtes de Pan et buciums (ADR 0009), utilisateurs, commandes.
 *
 * Comptes de démo (mot de passe : « password ») :
 *  - admin@example.com  (ROLE_ADMIN)
 *  - client@example.com (ROLE_USER)
 *  - nouveau@example.com (ROLE_USER, adresse e-mail non vérifiée : commande impossible, ADR 0012)
 *
 * Les images sources sont versionnées dans src/DataFixtures/images/ et copiées dans
 * public/uploads/products/ (ce dossier reste ignoré par Git). Une photo par produit (Wikimedia Commons,
 * licences libres) : auteurs et licences dans config/photo_credits.yaml (source unique, page « Crédits photos »)
 * et src/DataFixtures/images/CREDITS.md ; un produit ajouté ou renommé avec photo doit y être reporté (CreditsPhotosTest).
 *
 * Contenu traduit (ADR 0013 § 9) : le français est ici ; en, nl, ro sont dans src/DataFixtures/catalogue_traductions.yaml
 * (clés = slugs français), posés avant createOrders() pour que les commandes en, nl, ro copient les noms traduits.
 * Un produit ou une catégorie ajouté ou renommé ici doit y être reporté (TraductionsCatalogueDemoTest).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const string TRANSLATIONS_FILE = 'src/DataFixtures/catalogue_traductions.yaml';

    /** Catégories de démo (noms français), dans l'ordre d'affichage. */
    public const array CATEGORIES = ['Nais roumains', 'Flûtes de Pan du monde', 'Buciums', 'Tulnics et trâmbițe', 'Accessoires et entretien'];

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
            'ioana' => UserFactory::createOne(['email' => 'ioana.popescu@example.com', 'firstName' => 'Ioana', 'lastName' => 'Popescu']),
            // Compte non vérifié (ADR 0012) : montre le parcours « confirmez votre adresse » (e-mail dans Mailpit).
            'nouveau' => UserFactory::new()->unverified()->create(['email' => 'nouveau@example.com', 'firstName' => 'Nina', 'lastName' => 'Nouvelle']),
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
        $translations = $this->translations();

        $categories = [];
        foreach (self::CATEGORIES as $position => $name) {
            $categories[$name] = CategoryFactory::new()
                ->afterInstantiate(static function (Category $category) use ($translations): void {
                    $category->setTranslations($translations['categories'][$category->getSlug()] ?? []);
                })
                ->create(['name' => $name, 'position' => $position]);
        }

        $products = [];
        foreach ($this->catalogue() as [$catName, $family, $name, $brand, $year, $condition, $price, $stock, $image, $description]) {
            $product = ProductFactory::new()
                ->afterInstantiate(static function (Product $product) use ($translations): void {
                    $product->setTranslations($translations['products'][$product->getSlug()] ?? []);
                })
                ->create([
                    'category' => $categories[$catName],
                    'family' => $family,
                    'name' => $name,
                    'brand' => $brand,
                    'yearOfManufacture' => $year,
                    'condition' => $condition,
                    'priceInCents' => $price,
                    'stock' => $stock,
                    'imageFilename' => null !== $image ? $image.'.jpg' : null,
                    'description' => $description,
                ]);
            $products[$product->getSlug()] = $product;
        }

        return $products;
    }

    /**
     * Traductions du catalogue de démo, lues dans TRANSLATIONS_FILE ; une catégorie devient [langue => [name => …]].
     *
     * @return array{categories: array<string, array<string, array<string, string>>>, products: array<string, array<string, array<string, string>>>}
     */
    private function translations(): array
    {
        $data = Yaml::parseFile($this->projectDir.'/'.self::TRANSLATIONS_FILE);
        if (!\is_array($data) || !\is_array($data['categories'] ?? null) || !\is_array($data['products'] ?? null)) {
            throw new \UnexpectedValueException(self::TRANSLATIONS_FILE.' doit contenir les sections « categories » et « products ».');
        }

        $categories = [];
        foreach ($data['categories'] as $slug => $names) {
            if (!\is_array($names)) {
                throw new \UnexpectedValueException(\sprintf('%s : la catégorie « %s » doit associer chaque langue à un nom.', self::TRANSLATIONS_FILE, $slug));
            }
            // Format compact « slug: { en: '…', nl: '…' } » ; setTranslations() écarte ce qui n'est pas une chaîne.
            $categories[(string) $slug] = array_map(static fn (mixed $name): array => ['name' => \is_string($name) ? $name : ''], $names);
        }

        $products = [];
        foreach ($data['products'] as $slug => $entry) {
            if (!\is_array($entry)) {
                throw new \UnexpectedValueException(\sprintf('%s : le produit « %s » doit associer chaque langue à un nom et une description.', self::TRANSLATIONS_FILE, $slug));
            }
            /** @var array<string, array<string, string>> $entry */
            $products[(string) $slug] = $entry;
        }

        return ['categories' => $categories, 'products' => $products];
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
        $adresseMarc = OrderFactory::address('Marc Lefèvre', '8 place Saint-Lambert', '4000', 'Liège', countryCode: 'BE');

        // Commande en attente de paiement (le panier vit en session : aucune commande « cart » en base).
        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('cire-d-accord-pour-nai-50-g'), 2], [$p('syrinx-en-roseau-5-tubes'), 1]],
            'createdAt' => $ago('2 hours'),
        ]);

        OrderFactory::createOne([
            'user' => $users['lea'],
            'status' => OrderStatus::PendingPayment,
            'shippingAddress' => $adresseLea,
            'lines' => [[$p('nai-de-concert-22-tubes-en-bambou-verni'), 1], [$p('antara-a-tressage-de-laine'), 1]],
            'createdAt' => $ago('1 day'),
        ]);

        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::Paid,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('siku-andin-double-rangee-13-tubes'), 1], [$p('huile-de-lin-pour-bois-d-instrument-250-ml'), 1]],
            'createdAt' => $ago('3 days'),
            'paidAt' => $ago('3 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['marc'],
            'status' => OrderStatus::Shipped,
            'shippingAddress' => $adresseMarc,
            'locale' => AppLocale::Nl,
            'lines' => [[$p('bucium-de-berger-2-4-m-en-epicea'), 1], [$p('housse-de-transport-pour-bucium'), 1]],
            'createdAt' => $ago('12 days'),
            'paidAt' => $ago('12 days'),
            'shippedAt' => $ago('9 days'),
        ]);

        // Commande payée en roumain, livrée en Roumanie (ADR 0010) : adresse fictive, code postal à 6 chiffres.
        OrderFactory::createOne([
            'user' => $users['ioana'],
            'status' => OrderStatus::Paid,
            'shippingAddress' => OrderFactory::address('Ioana Popescu', 'Strada Lipscani 27', '030031', 'București', 'Ap. 4', 'RO'),
            'locale' => AppLocale::Ro,
            'lines' => [[$p('nai-soprano-12-tubes'), 1], [$p('cire-d-accord-pour-nai-50-g'), 2]],
            'createdAt' => $ago('2 days'),
            'paidAt' => $ago('2 days'),
        ]);

        OrderFactory::createOne([
            'user' => $client,
            'status' => OrderStatus::Shipped,
            'shippingAddress' => $adresseClient,
            'lines' => [[$p('cire-d-accord-pour-nai-50-g'), 3], [$p('nai-soprano-12-tubes'), 1], [$p('huile-de-lin-pour-bois-d-instrument-250-ml'), 2]],
            'createdAt' => $ago('30 days'),
            'paidAt' => $ago('30 days'),
            'shippedAt' => $ago('28 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['sofia'],
            'status' => OrderStatus::Cancelled,
            'shippingAddress' => OrderFactory::address('Sofia Janssens', '21 Meir', '2000', 'Anvers', countryCode: 'BE'),
            'locale' => AppLocale::En,
            'lines' => [[$p('bucium-de-ceremonie-3-m'), 1]],
            'createdAt' => $ago('6 days'),
        ]);

        OrderFactory::createOne([
            'user' => $users['lea'],
            'status' => OrderStatus::Refunded,
            'shippingAddress' => $adresseLea,
            'lines' => [[$p('nai-d-etude-20-tubes-pyrograve'), 1]],
            'createdAt' => $ago('45 days'),
            'paidAt' => $ago('45 days'),
        ]);
    }

    /**
     * @return list<array{string, InstrumentFamily, string, string, ?int, ProductCondition, int, int, ?string, string}>
     */
    private function catalogue(): array
    {
        $pf = InstrumentFamily::PanFlute;
        $bu = InstrumentFamily::Bucium;
        $n = ProductCondition::New;
        $u = ProductCondition::Used;
        $r = ProductCondition::Restored;

        return [
            // Nais roumains
            ['Nais roumains', $pf, 'Nai de concert 22 tubes en bambou verni', 'Atelier Doina', null, $n, 89000, 3, 'nai-concert-22', 'Nai courbe de 22 tubes, accordé en sol : sonorité claire et vibrato expressif.'],
            ['Nais roumains', $pf, 'Nai d\'étude 20 tubes pyrogravé', 'Atelier Valea Verde', null, $n, 24900, 8, 'nai-etude-pyrograve', 'Nai robuste et juste au décor pyrogravé, pour les premières années d\'apprentissage.'],
            ['Nais roumains', $pf, 'Nai soprano 12 tubes', 'Atelier Valea Verde', null, $n, 18900, 10, 'nai-soprano-12', 'Petit nai à bandeau de noyer, pour les mélodies aiguës et le voyage.'],
            ['Nais roumains', $pf, 'Nai alto courbé 22 tubes, cadre acajou', 'Atelier Doina', null, $n, 79000, 2, 'nai-alto-courbe-22', 'Nai alto aux tubes de bambou montés sur un cadre cintré en acajou : un registre plus grave que le soprano, pour l\'accompagnement et le jeu d\'ensemble.'],
            // Flûtes de Pan du monde
            ['Flûtes de Pan du monde', $pf, 'Siku andin double rangée 13 tubes', 'Taller Viento del Lago', null, $n, 4900, 20, 'siku-double-rang', 'Siku en roseau à deux rangées (ira et arca), pour le jeu en dialogue.'],
            ['Flûtes de Pan du monde', $pf, 'Antara à tressage de laine', 'Taller Viento del Lago', null, $n, 6900, 12, 'antara-laine', 'Flûte de Pan andine à une rangée, tubes en bambou liés par une tresse de laine colorée.'],
            ['Flûtes de Pan du monde', $pf, 'Zampoña chromatique', 'Taller Viento del Lago', null, $n, 19900, 4, 'zampona-chromatique', 'Deux rangées décalées qui donnent toutes les notes chromatiques, galon tissé.'],
            ['Flûtes de Pan du monde', $pf, 'Siku toyo grand modèle', 'Taller Viento del Lago', null, $n, 18900, 2, 'siku-toyo', 'Siku basse aux tubes de plus d\'un mètre, ornée de bandes colorées.'],
            ['Flûtes de Pan du monde', $pf, 'Rondador équatorien', 'Taller Viento del Lago', 2006, $u, 12900, 1, 'rondador-equatorien', 'Flûte de Pan d\'Équateur aux tubes alternés, sonorité en tierces caractéristique.'],
            ['Flûtes de Pan du monde', $pf, 'Syrinx en roseau 5 tubes', 'Atelier Roseau d\'Arcadie', null, $n, 3900, 15, 'syrinx-roseau-5', 'Petite syrinx en roseau ligaturé, inspirée des modèles pastoraux.'],
            ['Flûtes de Pan du monde', $pf, 'Flûte de Pan ancienne 5 tubes en bambou', 'Facteur anonyme', 1930, $r, 29000, 1, 'flute-de-pan-ancienne-bambou', 'Pièce de collection aux ligatures tressées d\'origine, consolidées par notre atelier.'],
            ['Flûtes de Pan du monde', $pf, 'Siku ancien gravé', 'Facteur anonyme', 1960, $r, 39000, 1, 'siku-ancien-grave', 'Tubes gravés de motifs géométriques, ligatures refaites à l\'identique.'],
            ['Flûtes de Pan du monde', $pf, 'Flûte de Pan andine ancienne à cordelettes', 'Facteur anonyme', 1910, $r, 52000, 1, 'flute-andine-ancienne', 'Instrument ancien avec ses cordelettes tressées, stabilisé pour la vitrine.'],
            ['Flûtes de Pan du monde', $pf, 'Flûte de Pan des îles Salomon (collection)', 'Facteur anonyme', null, $r, 68000, 1, 'flute-de-pan-salomon', 'Pièce de collection des îles Salomon : tubes de bambou de longueurs décroissantes, tenus par un laçage croisé en fibres végétales. Ligatures consolidées, pour la vitrine plutôt que pour le jeu.'],
            ['Flûtes de Pan du monde', $pf, 'Kougikly russes 8 tubes en roseau', 'Facteur anonyme', null, $u, 34000, 1, 'kougikly-russes-8', 'Flûte de Pan russe à huit tubes de roseau liés par deux rangs de ficelle. Pièce de collection, patine d\'origine.'],
            ['Flûtes de Pan du monde', $pf, 'Flûte de Pan d\'Ica à coquillages (collection)', 'Facteur anonyme', null, $r, 58000, 1, 'flute-de-pan-ica-coquillages', 'Flûte de Pan de la vallée d\'Ica, au Pérou : tubes de roseau gainés de fil et ornés de petits coquillages. Pièce de collection fragile, stabilisée pour la vitrine.'],
            // Accessoires et entretien (catégorie commune aux deux familles)
            ['Accessoires et entretien', $pf, 'Cire d\'accord pour nai 50 g', 'Atelier Valea Verde', null, $n, 1490, 50, 'cire-accord-nai', 'Cire d\'abeille pure pour régler la hauteur de chaque tube.'],
            ['Accessoires et entretien', $bu, 'Housse de transport pour bucium', 'Atelier Trei Brazi', null, $n, 8900, 8, 'housse-bucium', 'Housse en toile épaisse doublée, avec poignée et bandoulière.'],
            ['Accessoires et entretien', $bu, 'Huile de lin pour bois d\'instrument 250 ml', 'Atelier Codru', null, $n, 1890, 40, 'huile-lin-bois', 'Nourrit le bois et l\'écorce ; à appliquer deux fois par an.'],
            // Buciums
            ['Buciums', $bu, 'Bucium de berger 2,4 m en épicéa', 'Atelier Trei Brazi', null, $n, 69000, 3, 'bucium-berger-240', 'Tube en épicéa fendu, évidé puis cerclé : un son qui porte à plusieurs kilomètres.'],
            ['Buciums', $bu, 'Bucium droit en érable 2 m', 'Atelier Trei Brazi', null, $n, 52000, 3, 'bucium-droit-erable', 'Bucium clair et léger, facile à transporter.'],
            ['Buciums', $bu, 'Bucium de cérémonie 3 m', 'Atelier Codru', null, $n, 89000, 2, 'bucium-ceremonie-300', 'Grand modèle des fêtes de village, grave et puissant.'],
            ['Buciums', $bu, 'Bucium ancien de Bucovine en écorce', 'Facteur anonyme', 1900, $r, 420000, 1, 'bucium-ancien-bucovine', 'Pièce de musée gainée d\'écorce, fissures stabilisées.'],
            ['Buciums', $bu, 'Bucium courbe décoré au fer', 'Atelier Codru', null, $u, 46000, 1, 'bucium-courbe-decore', 'Trompe courbe en bois cerclée de liens, ornée de rosaces gravées au fer chaud. Forme apparentée à la ligawka de Pologne ; patine d\'usage.'],
            // Tulnics et trâmbițe
            ['Tulnics et trâmbițe', $bu, 'Tulnic des monts Apuseni 1,5 m', 'Atelier Codru', null, $n, 49000, 3, 'tulnic-apuseni', 'Trompe droite des Moți, jouée traditionnellement par les femmes.'],
            ['Tulnics et trâmbițe', $bu, 'Trâmbiță des Carpates 2,8 m', 'Atelier Trei Brazi', null, $n, 79000, 2, 'trambita-carpates', 'Bois cerclé de laiton, son grave et puissant.'],
            ['Tulnics et trâmbițe', $bu, 'Trâmbiță coudée de Bucovine', 'Facteur anonyme', 1930, $u, 185000, 1, 'trambita-coudee-bucovine', 'Modèle à tube replié en U, patine d\'origine, rare en collection.'],
        ];
    }
}
