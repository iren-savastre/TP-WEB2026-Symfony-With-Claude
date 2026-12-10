<?php

declare(strict_types=1);

namespace App\Service\Credits;

use App\Enum\PhotoCreditRemark;
use App\Enum\PhotoLicense;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Crédits des photos libres, lus dans config/photo_credits.yaml : source unique (étape 21) de la page
 * « Crédits photos » et des crédits affichés sous les photos de l'accueil. Les crédits ne sont pas en base ;
 * src/DataFixtures/images/CREDITS.md en est la version lisible, dont la concordance est vérifiée par CreditsPhotosTest.
 */
final class PhotoCreditCatalog
{
    public const string FILE = 'config/photo_credits.yaml';

    /** @var array{products: list<PhotoCredit>, home: list<PhotoCredit>}|null */
    private ?array $credits = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return list<PhotoCredit> photos des produits de démonstration, dans l'ordre du fichier */
    public function products(): array
    {
        return $this->load()['products'];
    }

    /** @return list<PhotoCredit> photos de la page d'accueil */
    public function homePage(): array
    {
        return $this->load()['home'];
    }

    /** @return list<PhotoCredit> toutes les photos créditées */
    public function all(): array
    {
        return [...$this->products(), ...$this->homePage()];
    }

    /** Crédit d'une photo, par son champ « file » ; exception si la photo n'est pas créditée. */
    public function get(string $file): PhotoCredit
    {
        foreach ($this->all() as $credit) {
            if ($credit->file === $file) {
                return $credit;
            }
        }

        throw new \OutOfBoundsException(\sprintf('Aucun crédit pour la photo « %s » dans %s.', $file, self::FILE));
    }

    /** @return array{products: list<PhotoCredit>, home: list<PhotoCredit>} */
    private function load(): array
    {
        if (null !== $this->credits) {
            return $this->credits;
        }

        $data = Yaml::parseFile($this->projectDir.'/'.self::FILE);
        if (!\is_array($data)) {
            throw new \UnexpectedValueException(self::FILE.' doit contenir les listes « products » et « home ».');
        }

        return $this->credits = [
            'products' => $this->entries($data['products'] ?? null, true),
            'home' => $this->entries($data['home'] ?? null, false),
        ];
    }

    /** @return list<PhotoCredit> */
    private function entries(mixed $entries, bool $isProduct): array
    {
        if (!\is_array($entries) || !array_is_list($entries)) {
            throw new \UnexpectedValueException(self::FILE.' : liste attendue.');
        }

        $credits = [];
        foreach ($entries as $entry) {
            if (!\is_array($entry)) {
                throw new \UnexpectedValueException(self::FILE.' : entrée invalide.');
            }
            $file = self::text($entry, 'file');
            $remark = isset($entry['remark']) ? PhotoCreditRemark::from(self::text($entry, 'remark')) : null;

            $credits[] = new PhotoCredit(
                file: $file,
                productName: $isProduct ? self::text($entry, 'product') : null,
                sourceTitle: self::text($entry, 'source_title'),
                sourceUrl: self::text($entry, 'source_url'),
                author: isset($entry['author']) ? self::text($entry, 'author') : null,
                license: PhotoLicense::from(self::text($entry, 'license')),
                remark: $remark,
                instrument: PhotoCreditRemark::RelatedInstrument === $remark ? self::text($entry, 'instrument') : null,
            );
        }

        return $credits;
    }

    /** @param array<mixed> $entry */
    private static function text(array $entry, string $key): string
    {
        $value = $entry[$key] ?? null;
        if (!\is_string($value) || '' === trim($value)) {
            throw new \UnexpectedValueException(\sprintf('%s : champ « %s » manquant ou vide.', self::FILE, $key));
        }

        return $value;
    }
}
