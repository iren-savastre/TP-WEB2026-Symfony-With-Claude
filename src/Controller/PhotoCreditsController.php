<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Credits\PhotoCreditCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page « Crédits photos » (étape 21) : attribution exigée par les licences CC BY / CC BY-SA. Aucune requête en base. */
final class PhotoCreditsController extends AbstractController
{
    public function __construct(private readonly PhotoCreditCatalog $credits)
    {
    }

    #[Route('/credits-photos', name: 'app_photo_credits', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('credits/photos.html.twig', [
            'product_credits' => $this->credits->products(),
            'home_credits' => $this->credits->homePage(),
        ]);
    }
}
