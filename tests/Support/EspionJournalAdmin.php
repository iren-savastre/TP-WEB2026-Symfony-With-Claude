<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;

/**
 * Handler Monolog espion branché sur le canal « admin » (aucun handler n'y est défini en env test).
 * Contrairement à TestHandler, il ne se vide pas au reset des services entre deux requêtes.
 * Les kernels de test qui l'utilisent doivent éviter le reboot (KernelBrowser::disableReboot()).
 */
final class EspionJournalAdmin extends AbstractProcessingHandler
{
    /** @var list<LogRecord> */
    public array $enregistrements = [];

    public static function brancher(object $conteneur): self
    {
        $logger = $conteneur->get('monolog.logger.admin');
        \assert($logger instanceof Logger);
        $espion = new self(Level::Debug);
        $logger->pushHandler($espion);

        return $espion;
    }

    public function reset(): void
    {
    }

    protected function write(LogRecord $record): void
    {
        $this->enregistrements[] = $record;
    }

    /**
     * @return list<LogRecord>
     */
    public function parAction(string $action, ?Level $niveau = null): array
    {
        return array_values(array_filter(
            $this->enregistrements,
            static fn (LogRecord $r): bool => ($r->context['action'] ?? null) === $action && (null === $niveau || $r->level === $niveau),
        ));
    }

    /** Sérialisation JSON de tous les contextes, pour vérifier l'absence de données sensibles. */
    public function toutEnTexte(): string
    {
        return json_encode(array_map(static fn (LogRecord $r): array => [$r->message, $r->context], $this->enregistrements), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
