<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AppLocale;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** « / » : redirige vers l'accueil dans la langue préférée du navigateur (français par défaut). */
#[AsController]
final class RootController
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function __invoke(Request $request): Response
    {
        $locale = $request->getPreferredLanguage(AppLocale::values()) ?? AppLocale::Fr->value;

        $response = new RedirectResponse(
            $this->urlGenerator->generate('app_home', ['_locale' => $locale]),
            Response::HTTP_FOUND,
        );
        $response->setVary(['Accept-Language'], false);

        return $response;
    }
}
