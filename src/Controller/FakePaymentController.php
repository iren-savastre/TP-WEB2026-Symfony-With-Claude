<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\PaymentResult;
use App\Security\Voter\OrderVoter;
use App\Service\CartService;
use App\Service\Order\OrderPaymentService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/** Passerelle bancaire simulée (sandbox) : aucun paiement réel. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly OrderPaymentService $payments,
        private readonly CartService $cart,
    ) {
    }

    #[Route('/paiement/simulation/{id}', name: 'app_fake_payment', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        return $this->refuseSiNonPayable($order) ?? $this->render('payment/fake_gateway.html.twig', ['order' => $order]);
    }

    #[Route(
        '/paiement/simulation/{id}/{issue}',
        name: 'app_fake_payment_issue',
        requirements: ['id' => Requirement::UUID_V7, 'issue' => 'succes|echec|abandon'],
        methods: ['POST'],
    )]
    public function issue(Request $request, #[MapEntity(id: 'id')] Order $order, string $issue): Response
    {
        // Contrôle d'accès avant le jeton CSRF : pas d'oracle d'existence, pas de redirection vers la connexion.
        $refus = $this->refuseSiNonPayable($order);
        if (null !== $refus) {
            return $refus;
        }

        if (!$this->isCsrfTokenValid('fake_payment', (string) $request->request->get('_token'))) {
            $this->addFlash('error', new TranslatableMessage('flash.payment.session_expired'));

            return $this->redirectToRoute('app_fake_payment', ['id' => $order->getId()], Response::HTTP_SEE_OTHER);
        }

        if ('echec' === $issue) {
            $this->addFlash('error', new TranslatableMessage('flash.payment.declined'));

            return $this->redirectToRoute('app_checkout');
        }

        if ('abandon' === $issue) {
            if (!$this->payments->abandon($order)) {
                return $this->dejaTraitee($order);
            }
            $this->addFlash('warning', new TranslatableMessage('flash.payment.abandoned', ['reference' => $order->getReference()]));

            return $this->redirectToRoute('app_cart');
        }

        $resultat = $this->payments->confirm($order);
        if (PaymentResult::AlreadyProcessed === $resultat) {
            return $this->dejaTraitee($order);
        }
        if (PaymentResult::OutOfStock === $resultat) {
            $this->addFlash('error', new TranslatableMessage('flash.payment.out_of_stock', ['reference' => $order->getReference()]));

            return $this->redirectToRoute('app_cart');
        }

        $this->cart->clear();
        $this->addFlash('success', new TranslatableMessage('flash.payment.accepted', ['reference' => $order->getReference()]));

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()]);
    }

    /**
     * 404 pour qui ne peut pas voir la commande ; redirection vers le détail avec un message si la commande
     * n'est plus en attente de paiement (double clic, onglet périmé) ; null si elle est payable.
     */
    private function refuseSiNonPayable(Order $order): ?Response
    {
        if (!$this->isGranted(OrderVoter::VIEW, $order)) {
            throw $this->createNotFoundException();
        }

        return $this->isGranted(OrderVoter::PAY, $order) ? null : $this->dejaTraitee($order);
    }

    private function dejaTraitee(Order $order): Response
    {
        $this->addFlash('warning', new TranslatableMessage('flash.payment.already_processed'));

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()]);
    }
}
