<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Catalog\CatalogQuery;
use App\Entity\Product;
use App\Enum\InstrumentFamily;
use App\Enum\ProductSort;
use App\Service\Catalog\CatalogService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogController extends AbstractController
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    #[Route('/catalogue', name: 'app_catalog', methods: ['GET'])]
    public function index(#[MapQueryString] ?CatalogQuery $query = null): Response
    {
        $query ??= new CatalogQuery();
        $page = $this->catalog->search($query);

        // Page demandée au-delà de la dernière : 404 propre.
        if ($query->page > 1 && $query->page > $page->pageCount()) {
            throw $this->createNotFoundException('Page de catalogue inexistante.');
        }

        return $this->render('catalog/index.html.twig', [
            'query' => $query,
            'page' => $page,
            'categories' => $this->catalog->categories(),
            'families' => InstrumentFamily::cases(),
            'sorts' => ProductSort::cases(),
        ]);
    }

    #[Route('/catalogue/{id}', name: 'app_product_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Product $product): Response
    {
        if (!$product->isActive()) {
            throw $this->createNotFoundException('Produit indisponible.');
        }

        return $this->render('catalog/show.html.twig', ['product' => $product]);
    }
}
