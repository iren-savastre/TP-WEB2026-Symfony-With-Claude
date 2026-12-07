# 0007 — Formulaires HTML : FormType et DTO mutable

- **Statut :** Accepté le 2026-12-03 (régularise la pratique de l'étape 7, appliquée au checkout de l'étape 9)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §5.2 recommande `#[MapRequestPayload]` / `#[MapQueryString]` avec des DTO `readonly`. Ces attributs conviennent aux requêtes API et aux paramètres de requête (le catalogue utilise `#[MapQueryString]` avec `CatalogQuery`). Pour un **formulaire HTML** que l'on doit réafficher avec ses erreurs, `#[MapRequestPayload]` répond par une erreur HTTP 422 générique en cas de violation, sans réaffichage ni pré-remplissage, et n'apporte pas de protection CSRF. L'inscription (étape 7) utilise déjà `RegistrationType` + DTO mutable `RegistrationData`, sans que ce choix ait été consigné. Le checkout (étape 9) a le même besoin : saisie d'une adresse, pré-remplissage, erreurs par champ, CSRF.

## Décision

1. **Formulaires HTML** : un `FormType` (`src/Form/`) lié à un **DTO mutable** (`final class`, propriétés publiques typées, contraintes `Symfony\Component\Validator\Constraints`) dans `src/Dto/` ; le DTO n'est jamais une entité. Le service métier reçoit le DTO validé et construit les objets de domaine (ex. `CheckoutData::toShippingAddress(): ShippingAddress`).
2. **API, webhooks et paramètres d'URL** : `#[MapRequestPayload]` / `#[MapQueryString]` avec DTO `readonly`, conformément à `CLAUDE.md` §5.2 (ex. catalogue ; webhook Stripe éventuel).
3. Checkout : `App\Form\CheckoutType` + `App\Dto\Checkout\CheckoutData`, CSRF actif (jeton stateless comme les autres formulaires du site).

## Conséquences

- Réaffichage avec erreurs, pré-remplissage et CSRF fournis par le composant Form, cohérents avec l'inscription.
- Le DTO n'est pas `readonly` (le composant Form écrit dans l'objet) : écart assumé et limité aux formulaires HTML.
- Alternatives écartées :
  - `#[MapRequestPayload]` sur un formulaire HTML : pas de réaffichage des erreurs (422), CSRF à gérer à la main ;
  - formulaire lié directement à l'entité `Order` ou à l'embeddable `ShippingAddress` : l'embeddable est immuable (`readonly`, sans setter) et une entité ne doit pas transiter dans un état invalide.
