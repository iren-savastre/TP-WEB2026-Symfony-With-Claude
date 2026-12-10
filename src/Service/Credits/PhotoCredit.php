<?php

declare(strict_types=1);

namespace App\Service\Credits;

use App\Enum\PhotoCreditRemark;
use App\Enum\PhotoLicense;

/**
 * Crédit d'une photo libre (une entrée de config/photo_credits.yaml).
 * Titres, auteurs et licences restent tels qu'indiqués sur Wikimedia Commons (non traduits).
 */
final readonly class PhotoCredit
{
    private const string HOME_PREFIX = 'assets/';

    public function __construct(
        /** Produit : nom du fichier (public/uploads/products/) ; accueil : chemin depuis la racine du dépôt (assets/…). */
        public string $file,
        /** Nom du produit de démo ; null pour une photo de la page d'accueil. */
        public ?string $productName,
        public string $sourceTitle,
        public string $sourceUrl,
        /** Null si Commons n'indique pas l'auteur. */
        public ?string $author,
        public PhotoLicense $license,
        public ?PhotoCreditRemark $remark = null,
        /** Nom de l'instrument photographié, pour la remarque « instrument apparenté ». */
        public ?string $instrument = null,
    ) {
    }

    public function isHomePage(): bool
    {
        return null === $this->productName;
    }

    /** Chemin logique AssetMapper d'une photo de l'accueil (pour asset()) ; null pour une photo de produit. */
    public function assetPath(): ?string
    {
        return str_starts_with($this->file, self::HOME_PREFIX) ? substr($this->file, \strlen(self::HOME_PREFIX)) : null;
    }
}
