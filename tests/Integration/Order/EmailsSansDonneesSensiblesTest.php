<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Enum\OrderTransition;
use App\Enum\PaymentResult;
use App\Factory\OrderFactory;
use App\Factory\UserFactory;
use App\Service\Order\AdminOrderTransitions;
use App\Service\Order\OrderPaymentService;
use App\Tests\Support\CatalogDonneesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Audit de sécurité de l'étape 17, M1 : l'e-mail est mis en file NON rendu et sérialisé dans `messenger_messages`
 * (où il reste en cas d'échec). Il ne doit contenir aucune entité, donc ni le User de la commande ni le hash de
 * son mot de passe, même quand ce User est déjà chargé dans l'EntityManager (client connecté).
 */
final class EmailsSansDonneesSensiblesTest extends KernelTestCase
{
    use CatalogDonneesTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Commande d'un client dont le User est chargé dans l'EntityManager, hash bcrypt compris.
     */
    private function commandeDUnClientCharge(OrderStatus $statut): Order
    {
        $produit = $this->creerProduit(['name' => 'Tulnic de Bucovine', 'priceInCents' => 45000, 'stock' => 5]);
        $commande = OrderFactory::createOne([
            'user' => UserFactory::createOne(['email' => 'julien@example.com', 'plainPassword' => 'un-mot-de-passe-solide']),
            'status' => $statut,
            'shippingAddress' => OrderFactory::address('Julien Martin', '12 rue des Lilas', '69003', 'Lyon', null, 'FR'),
            'lines' => [[$produit, 1]],
        ]);

        $client = $commande->getUser();
        self::assertInstanceOf(User::class, $client);
        self::assertTrue($this->em()->contains($client), 'Précondition : User géré par l\'EntityManager.');
        self::assertStringStartsWith('$2y$', $client->getPassword(), 'Précondition : hash bcrypt en mémoire.');

        return $commande;
    }

    /** Le message tel que le transport Doctrine l'écrirait dans messenger_messages.body. */
    private function messageSerialise(): string
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        $messages = array_values(array_filter(
            array_map(static fn (Envelope $e): object => $e->getMessage(), $transport->getSent()),
            static fn (object $m): bool => $m instanceof SendEmailMessage,
        ));
        self::assertCount(1, $messages, 'Exactement un e-mail en file.');

        $corps = (new PhpSerializer())->encode(new Envelope($messages[0]))['body'];
        // PhpSerializer écrit addslashes(serialize()), ou sa version base64 si la chaîne n'est pas en UTF-8 : on
        // revient dans les deux cas à la chaîne sérialisée brute, et on vérifie aussi serialize() du message seul.
        $brut = str_starts_with($corps, 'O:') ? stripslashes($corps) : stripslashes((string) base64_decode($corps, true));
        self::assertInstanceOf(Envelope::class, unserialize($brut), 'Précondition : chaîne sérialisée complète.');

        return $corps."\n".$brut."\n".serialize($messages[0]);
    }

    private static function assertSansDonneesSensibles(string $serialise): void
    {
        self::assertStringNotContainsString('$2y$', $serialise, 'Aucun hash bcrypt dans le message en file.');
        self::assertStringNotContainsString('password', $serialise, 'Aucune propriété « password » dans le message en file.');
        self::assertStringNotContainsString('App\\Entity\\', $serialise, 'Aucune entité Doctrine dans le message en file.');
        self::assertStringContainsString('App\\Dto\\Email\\OrderEmailView', $serialise, 'Le gabarit reçoit la vue en valeurs simples.');
        self::assertStringContainsString('Tulnic de Bucovine', $serialise, 'La vue porte les lignes (nom figé).');
    }

    public function testLaConfirmationDePaiementNeMetEnFileNiEntiteNiHash(): void
    {
        $commande = $this->commandeDUnClientCharge(OrderStatus::PendingPayment);

        self::assertSame(PaymentResult::Paid, self::getContainer()->get(OrderPaymentService::class)->confirm($commande));

        self::assertSansDonneesSensibles($this->messageSerialise());
    }

    public function testLEmailExpedieeNeMetEnFileNiEntiteNiHash(): void
    {
        $commande = $this->commandeDUnClientCharge(OrderStatus::Paid);

        self::getContainer()->get(AdminOrderTransitions::class)->apply($commande, OrderTransition::Ship);

        self::assertSansDonneesSensibles($this->messageSerialise());
    }
}
