<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Credits\PhotoCredit;
use App\Service\Credits\PhotoCreditCatalog;
use Twig\Attribute\AsTwigFunction;

/** Crédit d'une photo libre dans un gabarit (source unique : config/photo_credits.yaml, étape 21). */
final class PhotoCreditExtension
{
    public function __construct(private readonly PhotoCreditCatalog $catalog)
    {
    }

    /** @param string $file chemin tel qu'écrit dans config/photo_credits.yaml (ex. « assets/images/decouvrir/… ») */
    #[AsTwigFunction('photo_credit')]
    public function photoCredit(string $file): PhotoCredit
    {
        return $this->catalog->get($file);
    }
}
