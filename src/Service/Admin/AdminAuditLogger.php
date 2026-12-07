<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Journal d'audit des actions du back-office (canal Monolog « admin »).
 *
 * Contexte écrit : UUID de l'administrateur (jamais son e-mail), action, nom court de l'entité,
 * identifiant. Les appelants ne doivent JAMAIS y mettre de mot de passe, de jeton, de cookie,
 * ni d'adresse ou d'e-mail de client.
 */
class AdminAuditLogger
{
    public function __construct(
        #[Target('admin')]
        private readonly LoggerInterface $logger,
        private readonly Security $security,
    ) {
    }

    /** @param array<string, mixed> $details */
    public function info(string $action, string $entity, ?string $id, array $details = []): void
    {
        $this->logger->info('Action d\'administration', $this->context($action, $entity, $id, $details));
    }

    /** @param array<string, mixed> $details */
    public function refus(string $action, string $entity, ?string $id, array $details = []): void
    {
        $this->logger->warning('Action d\'administration refusée', $this->context($action, $entity, $id, $details));
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array<string, mixed>
     */
    private function context(string $action, string $entity, ?string $id, array $details): array
    {
        $user = $this->security->getUser();

        return [
            'admin' => $user instanceof User ? $user->getId()->toRfc4122() : ($user instanceof UserInterface ? 'inconnu' : null),
            'action' => $action,
            'entity' => $entity,
            'id' => $id,
        ] + $details;
    }
}
