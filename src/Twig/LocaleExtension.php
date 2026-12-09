<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\AppLocale;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/** Sélecteur de langue et balises hreflang (ADR 0008). */
final class LocaleExtension
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /** @return list<AppLocale> */
    #[AsTwigFunction('app_locales')]
    public function locales(): array
    {
        return AppLocale::cases();
    }

    /**
     * URL de la page courante dans une autre langue (route, paramètres et query string conservés).
     * Repli sur l'accueil si la route courante n'est pas préfixée par la langue (page d'erreur…).
     */
    #[AsTwigFunction('locale_url')]
    public function localeUrl(string $locale, bool $absolute = false): string
    {
        $type = $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH;
        $request = $this->requestStack->getMainRequest();
        $route = $request?->attributes->get('_route');
        $params = $request?->attributes->get('_route_params', []) ?? [];

        if (!\is_string($route) || !\is_array($params) || !\array_key_exists('_locale', $params)) {
            return $this->urlGenerator->generate('app_home', ['_locale' => $locale], $type);
        }

        $params['_locale'] = $locale;
        // Les paramètres réservés du routeur (`_fragment`, `_locale`…) ne viennent jamais de la query string :
        // sinon un lien piégé (`?_fragment=…`) se recopierait dans le sélecteur et les hreflang (audit étape 14, B1).
        $query = array_filter(
            $request->query->all(),
            static fn (int|string $key): bool => !str_starts_with((string) $key, '_'),
            \ARRAY_FILTER_USE_KEY,
        );

        return $this->urlGenerator->generate($route, $params + $query, $type);
    }

    /** URL absolue de « / » (x-default). */
    #[AsTwigFunction('root_url')]
    public function rootUrl(): string
    {
        return $this->urlGenerator->generate('app_root', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
