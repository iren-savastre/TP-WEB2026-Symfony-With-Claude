<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class AccountOrderController extends AbstractController
{
    public function __construct(private readonly OrderRepository $orders)
    {
    }

    #[Route('/mon-compte/commandes', name: 'app_account_orders', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/orders.html.twig', ['orders' => $this->orders->findForCustomer($user)]);
    }

    #[Route('/mon-compte/commandes/{id}', name: 'app_account_order_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        return $this->render('account/order_show.html.twig', ['order' => $order]);
    }
}
