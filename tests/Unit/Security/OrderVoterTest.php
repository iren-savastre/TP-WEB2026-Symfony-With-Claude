<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use App\Workflow\OrderStatusMarkingStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleHierarchyVoter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Workflow\Marking;

final class OrderVoterTest extends TestCase
{
    private OrderVoter $voter;

    protected function setUp(): void
    {
        // Gestionnaire réel avec hiérarchie : ROLE_SUPER_ADMIN hérite de ROLE_ADMIN.
        $this->voter = new OrderVoter(new AccessDecisionManager([
            new RoleHierarchyVoter(new RoleHierarchy(['ROLE_SUPER_ADMIN' => ['ROLE_ADMIN'], 'ROLE_ADMIN' => ['ROLE_USER']])),
        ]));
    }

    /**
     * @param list<string> $roles
     */
    private function utilisateur(array $roles = []): User
    {
        return (new User())->setEmail(uniqid().'@example.com')->setRoles($roles);
    }

    private function commande(?User $proprietaire, OrderStatus $statut = OrderStatus::PendingPayment): Order
    {
        $commande = (new Order())->setUser($proprietaire);
        if (OrderStatus::Cart !== $statut) {
            (new OrderStatusMarkingStore(new MockClock()))->setMarking($commande, new Marking([$statut->value => 1]));
        }

        return $commande;
    }

    private function vote(?User $utilisateur, string $attribut, Order $commande): int
    {
        $jeton = null === $utilisateur
            ? new NullToken()
            : new UsernamePasswordToken($utilisateur, 'main', $utilisateur->getRoles());

        return $this->voter->vote($jeton, $commande, [$attribut]);
    }

    public function testLeProprietairePeutConsulterSaCommande(): void
    {
        $client = $this->utilisateur();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($client, OrderVoter::VIEW, $this->commande($client)));
    }

    public function testUnAutreClientNePeutPasConsulterLaCommande(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur(), OrderVoter::VIEW, $this->commande($this->utilisateur())));
    }

    public function testUnAdministrateurPeutConsulterToutesLesCommandes(): void
    {
        $admin = $this->utilisateur(['ROLE_ADMIN']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, OrderVoter::VIEW, $this->commande($this->utilisateur())));
    }

    public function testUnAdministrateurParHierarchieDeRolesPeutConsulterToutesLesCommandes(): void
    {
        $superAdmin = $this->utilisateur(['ROLE_SUPER_ADMIN']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($superAdmin, OrderVoter::VIEW, $this->commande($this->utilisateur())));
    }

    public function testUnAnonymeNePeutRienFaire(): void
    {
        $commande = $this->commande($this->utilisateur());

        foreach ([OrderVoter::VIEW, OrderVoter::PAY, OrderVoter::CANCEL] as $attribut) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(null, $attribut, $commande), $attribut);
        }
    }

    public function testUneCommandeSansClientNEstVisibleQueDeLAdministrateur(): void
    {
        $commande = $this->commande(null);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur(), OrderVoter::VIEW, $commande));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->utilisateur(['ROLE_ADMIN']), OrderVoter::VIEW, $commande));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function attributsDActionClient(): iterable
    {
        yield 'payer' => [OrderVoter::PAY];
        yield 'annuler' => [OrderVoter::CANCEL];
    }

    #[DataProvider('attributsDActionClient')]
    public function testLeProprietairePeutAgirSurUneCommandeEnAttenteDePaiement(string $attribut): void
    {
        $client = $this->utilisateur();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($client, $attribut, $this->commande($client)));
    }

    #[DataProvider('attributsDActionClient')]
    public function testLeProprietaireNePeutPasAgirSurUneCommandeDansUnAutreStatut(string $attribut): void
    {
        $client = $this->utilisateur();

        foreach (OrderStatus::cases() as $statut) {
            if (OrderStatus::PendingPayment === $statut) {
                continue;
            }
            self::assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->vote($client, $attribut, $this->commande($client, $statut)),
                \sprintf('%s refusé au statut %s', $attribut, $statut->value),
            );
        }
    }

    #[DataProvider('attributsDActionClient')]
    public function testUnAutreClientOuUnAdministrateurNePeutPasPayerNiAnnuler(string $attribut): void
    {
        $commande = $this->commande($this->utilisateur());

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur(), $attribut, $commande));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->utilisateur(['ROLE_ADMIN']), $attribut, $commande), "L'administrateur ne paie pas à la place du client.");
    }

    public function testLeVoterSAbstientPourUnAttributOuUnSujetInconnu(): void
    {
        $client = $this->utilisateur();
        $jeton = new UsernamePasswordToken($client, 'main', []);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($jeton, $this->commande($client), ['AUTRE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($jeton, new Product(), [OrderVoter::VIEW]));
    }
}
