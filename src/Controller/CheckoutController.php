<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\AppLocale;
use App\Form\CheckoutType;
use App\Payment\PaymentGatewayInterface;
use App\Service\CartService;
use App\Service\Order\CheckoutService;
use App\Service\Order\Exception\CartChangedException;
use App\Service\Order\Exception\EmailNotVerifiedException;
use App\Service\Order\Exception\EmptyCartException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly CartService $cart,
        private readonly PaymentGatewayInterface $paymentGateway,
    ) {
    }

    #[Route('/commande/validation', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        // Adresse non vérifiée : aucune commande (ADR 0012 §2) ; la page propose le renvoi du lien.
        if (!$user->isEmailVerified()) {
            return $this->render('checkout/email_not_verified.html.twig', [], new Response(status: Response::HTTP_FORBIDDEN));
        }

        $view = $this->cart->buildView();
        if ($view->isEmpty()) {
            $this->addFlash('warning', new TranslatableMessage('flash.checkout.cart_empty'));

            return $this->redirectToRoute('app_cart');
        }

        $form = $this->createForm(CheckoutType::class, $this->checkout->buildCheckoutData($user));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $order = $this->checkout->placeOrder($user, $form->getData(), AppLocale::tryFrom($request->getLocale()) ?? AppLocale::Fr);
            } catch (EmailNotVerifiedException) {
                // Filet de sécurité (défense en profondeur) : déjà traité plus haut.
                return $this->render('checkout/email_not_verified.html.twig', [], new Response(status: Response::HTTP_FORBIDDEN));
            } catch (EmptyCartException $e) {
                $this->addFlash('warning', new TranslatableMessage(EmptyCartException::TRANSLATION_KEY));

                return $this->redirectToRoute('app_cart');
            } catch (CartChangedException $e) {
                foreach ($e->getProblems() as $problem) {
                    $this->addFlash('warning', new TranslatableMessage($problem['key'], $problem['parameters']));
                }

                return $this->redirectToRoute('app_cart');
            }

            $this->addFlash('success', new TranslatableMessage('flash.checkout.order_placed', ['reference' => $order->getReference()]));

            return $this->redirect($this->paymentGateway->startPayment($order));
        }

        return $this->render('checkout/index.html.twig', [
            'form' => $form,
            'cart' => $view,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
