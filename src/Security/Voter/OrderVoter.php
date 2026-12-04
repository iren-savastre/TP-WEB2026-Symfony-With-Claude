<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès aux commandes : consultation (propriétaire ou administrateur), paiement et annulation
 * (propriétaire d'une commande en attente de paiement).
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const PAY = 'ORDER_PAY';
    public const CANCEL = 'ORDER_CANCEL';

    public function __construct(private readonly AccessDecisionManagerInterface $decisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Order && \in_array($attribute, [self::VIEW, self::PAY, self::CANCEL], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isOwner = null !== $subject->getUser() && $subject->getUser()->getId()->equals($user->getId());

        return match ($attribute) {
            self::VIEW => $isOwner || $this->decisionManager->decide($token, ['ROLE_ADMIN']),
            self::PAY, self::CANCEL => $isOwner && OrderStatus::PendingPayment === $subject->getStatus(),
            default => false,
        };
    }
}
