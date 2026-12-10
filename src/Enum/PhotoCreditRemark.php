<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Remarque affichée avec un crédit photo (étape 21) : traduite par la clé « photo_credits.remark.<valeur> »
 * du domaine « messages » (paramètre ICU {instrument} pour un instrument apparenté).
 */
enum PhotoCreditRemark: string
{
    /** La photo montre un instrument voisin (trembita, ligawka…), faute de photo libre du modèle vendu. */
    case RelatedInstrument = 'related_instrument';

    /** Photo d'illustration (accessoire) : pas le produit vendu lui-même. */
    case Illustration = 'illustration';
}
