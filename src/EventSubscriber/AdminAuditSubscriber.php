<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Admin\AdminAuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\AfterEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityDeletedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Trace les créations, modifications et suppressions faites depuis EasyAdmin.
 * Les valeurs avant/après ne sont journalisées que pour une liste blanche de champs non
 * sensibles ; pour les autres (dont mot de passe, e-mail, adresses) seul le nom du champ l'est.
 */
final class AdminAuditSubscriber implements EventSubscriberInterface
{
    /** Champs dont les valeurs avant/après sont consignées : prix, stock, visibilité, rôles, catégorie, position. */
    private const array CHAMPS_VALEURS = ['priceInCents', 'stock', 'active', 'roles', 'category', 'position'];

    public function __construct(
        private readonly AdminAuditLogger $audit,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AfterEntityPersistedEvent::class => 'apresCreation',
            BeforeEntityUpdatedEvent::class => 'avantModification',
            BeforeEntityDeletedEvent::class => 'avantSuppression',
        ];
    }

    /** @param AfterEntityPersistedEvent<object> $event */
    public function apresCreation(AfterEntityPersistedEvent $event): void
    {
        $entite = $event->getEntityInstance();
        $this->audit->info('create', $this->nomCourt($entite), $this->identifiant($entite));
    }

    /** @param BeforeEntityUpdatedEvent<object> $event */
    public function avantModification(BeforeEntityUpdatedEvent $event): void
    {
        $entite = $event->getEntityInstance();
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $metadata = $this->entityManager->getClassMetadata($entite::class);

        // L'événement précède le flush : les changements sont calculés à la demande.
        $unitOfWork->computeChangeSet($metadata, $entite);
        /** @var array<string, array{mixed, mixed}> $changements */
        $changements = $unitOfWork->getEntityChangeSet($entite);

        $valeurs = [];
        foreach ($changements as $champ => $valeursChamp) {
            [$avant, $apres] = $valeursChamp;
            if (\in_array($champ, self::CHAMPS_VALEURS, true)) {
                $valeurs[$champ] = ['avant' => $this->normaliser($avant), 'apres' => $this->normaliser($apres)];
            }
        }

        $this->audit->info('update', $this->nomCourt($entite), $this->identifiant($entite), [
            'fields' => array_keys($changements),
            'values' => $valeurs,
        ]);
    }

    /** @param BeforeEntityDeletedEvent<object> $event */
    public function avantSuppression(BeforeEntityDeletedEvent $event): void
    {
        // Identifiant capturé avant la suppression (il peut disparaître de l'entité ensuite).
        $entite = $event->getEntityInstance();
        $this->audit->info('delete', $this->nomCourt($entite), $this->identifiant($entite));
    }

    private function nomCourt(object $entite): string
    {
        return $this->entityManager->getClassMetadata($entite::class)->getReflectionClass()->getShortName();
    }

    private function identifiant(object $entite): ?string
    {
        $valeurs = $this->entityManager->getClassMetadata($entite::class)->getIdentifierValues($entite);
        $id = reset($valeurs);

        return false === $id ? null : (string) $this->normaliser($id);
    }

    /** Ramène une valeur à un type simple pour le JSON (objets liés : leur identifiant). */
    private function normaliser(mixed $valeur): mixed
    {
        if (null === $valeur || \is_scalar($valeur)) {
            return $valeur;
        }
        if (\is_array($valeur)) {
            return array_map($this->normaliser(...), $valeur);
        }
        if ($valeur instanceof \BackedEnum) {
            return $valeur->value;
        }
        if ($valeur instanceof \Stringable) {
            return (string) $valeur;
        }
        if (\is_object($valeur) && !$this->entityManager->getMetadataFactory()->isTransient($valeur::class)) {
            $ids = $this->entityManager->getClassMetadata($valeur::class)->getIdentifierValues($valeur);

            return array_map(static fn (mixed $v): string => $v instanceof \Stringable ? (string) $v : (\is_scalar($v) ? (string) $v : $v::class), array_values($ids));
        }

        return \is_object($valeur) ? $valeur::class : null;
    }
}
