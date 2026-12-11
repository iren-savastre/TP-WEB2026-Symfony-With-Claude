<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProductRepository;
use App\Service\Credits\PhotoCredit;
use App\Service\Credits\PhotoCreditCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page « Crédits photos » (étape 21) : attribution exigée par les licences CC BY / CC BY-SA.
 * Noms des produits dans la langue de la page (ADR 0013 § 5) : lus en base par nom de fichier, en une requête ;
 * repli sur le nom français de config/photo_credits.yaml si aucun produit ne porte ce fichier.
 */
final class PhotoCreditsController extends AbstractController
{
    public function __construct(
        private readonly PhotoCreditCatalog $credits,
        private readonly ProductRepository $products,
    ) {
    }

    #[Route('/credits-photos', name: 'app_photo_credits', methods: ['GET'])]
    public function index(): Response
    {
        $productCredits = $this->credits->products();

        return $this->render('credits/photos.html.twig', [
            'product_credits' => $productCredits,
            'home_credits' => $this->credits->homePage(),
            'products_by_file' => $this->products->findByImageFilenames(
                array_map(static fn (PhotoCredit $credit): string => $credit->file, $productCredits),
            ),
        ]);
    }
}
