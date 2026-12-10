# 0011 — E-mails de suivi de commande : expédiée, remboursée, annulée

- **Statut :** **Accepté le 2026-12-09** (proposé le 2026-12-09 ; étape 17, branche `feature/17-emails-commande`). Les questions ouvertes ont été tranchées par l'utilisateur le 2026-12-09 (voir « Choix de l'utilisateur ») ; le texte décrit ce qui a été livré, corrections de l'audit de sécurité de l'étape 17 comprises (§8).
- **Date :** 2026-12-09
- **Auteur :** agent `architecte`

## Contexte

Choix de l'utilisateur (étape 17) : prévenir le client par e-mail quand sa commande est **expédiée** (`ship`), **remboursée** (`refund`) ou **annulée** (`cancel`), dans la **langue de la commande** (`Order::getLocale()`, fr / en / nl / ro), comme l'e-mail de confirmation de paiement. Hors périmètre : remboursement par la passerelle, numéro de suivi, remise en stock (ADR 0006 inchangé).

Existant :
- `OrderPaidSubscriber` (`workflow.order_process.completed.pay`) décrémente le stock puis envoie la confirmation : `TemplatedEmail::locale()`, objet traduit par `TranslatorInterface::trans(…, 'emails', $locale)`, expéditeur `app.shop_email` / `app.shop_name`, gabarits `emails/order_confirmation.{html,txt}.twig` (ADR 0008 §7).
- Envoi asynchrone : `SendEmailMessage` routé vers le transport `async`, DSN `doctrine://default?auto_setup=0` (`.env`, non surchargé par `compose.prod.yaml`) ; `in-memory://` en test.
- Qui déclenche quoi : `ship` et `refund` (depuis `paid` ou `shipped`) uniquement par `AdminOrderTransitions` ; `cancel` par **quatre** chemins, tous dans une transaction et sous verrou de la commande :
  1. le client abandonne le paiement (`OrderPaymentService::abandon()`) ;
  2. rupture de stock au paiement (`OrderPaymentService::confirm()`, garde `pay` bloquée → `cancel`, ADR 0006) ;
  3. un nouveau checkout remplace la commande en attente (`CheckoutService`, ADR 0005 §4) ;
  4. l'administrateur (`AdminOrderTransitions`, depuis `pending_payment`).

## Décision

### 1. Déclencheurs : événements `workflow.order_process.completed.<transition>`

Un abonné écoute `completed.ship`, `completed.refund` et `completed.cancel`, comme la confirmation écoute `completed.pay` (CLAUDE.md §4.3). L'événement est émis par le workflow quel que soit l'appelant : aucun chemin ne peut l'oublier, et le statut et les dates sont déjà posés par le marking store (ADR 0004) quand il est reçu.

### 2. Annulation : la raison voyage dans le **contexte du workflow** ; e-mail pour rupture et annulation par la boutique seulement

- `OrderTransitions::apply(Order, OrderTransition, array $context = [])` transmet le contexte à `WorkflowInterface::apply()` ; l'abonné le relit par `CompletedEvent::getContext()`.
- Nouvelle enum `App\Enum\CancellationReason: string` : `CustomerAbandoned`, `Superseded`, `OutOfStock`, `Admin` ; clé de contexte `CancellationReason::CONTEXT_KEY = 'cancellation_reason'`. Chaque appelant de `cancel` passe sa raison (chemins 1 à 4 ci-dessus).
- **Liste blanche** : l'e-mail « annulée » part pour `OutOfStock` et `Admin` ; **pas** pour `CustomerAbandoned` ni `Superseded` (le client vient de le faire lui-même et le voit à l'écran) ni en l'absence de raison (tests, futur appelant qui n'a pas choisi : opt-in explicite plutôt qu'un e-mail inattendu). **Choix de l'utilisateur** (2026-12-09).
- La liste blanche est portée par l'enum : `CancellationReason::notifiesCustomer()` (`match` exhaustif : une raison ajoutée plus tard oblige à trancher). L'abonné ne transmet au gabarit que la **valeur** de la raison (`'reason' => $reason->value`, une chaîne), pas l'enum (§8).
- Aucune colonne `cancellation_reason` : la raison ne sert qu'à l'e-mail (le journal d'audit admin trace déjà l'annulation par la boutique). Aucune migration.

### 3. Un abonné pour les trois e-mails, un service d'envoi commun à quatre e-mails

- `App\Service\Order\OrderMailer` (final) : `send(Order $order, OrderEmail $email, array $context = []): void` construit le `TemplatedEmail` comme le faisait `OrderPaidSubscriber` (locale de la commande, expéditeur `app.shop_email` / `app.shop_name`, destinataire = e-mail de la commande, objet `trans('<email>.subject', ['reference' => …], 'emails', $locale)`, gabarits HTML et texte), avec le contexte `order` + `shopName` + `$context`, où **`order` est une vue en valeurs simples `OrderEmailView`, et non l'entité** (§8) et `$context` est limité aux scalaires (`array<string, string|int|bool|null>`).
- `App\Enum\OrderEmail: string` : `Confirmation = 'order_confirmation'`, `Shipped = 'order_shipped'`, `Refunded = 'order_refunded'`, `Cancelled = 'order_cancelled'` ; la valeur donne la section du catalogue (`<valeur>.subject`) et les gabarits (`emails/<valeur>.{html,txt}.twig`) : aucune chaîne magique.
- `OrderPaidSubscriber` garde le stock et délègue l'e-mail à `OrderMailer::send($order, OrderEmail::Confirmation)` : même objet, mêmes gabarits, même catalogue, même rendu ; ses tests unitaires ne changent que dans la construction de l'abonné. Les gabarits de confirmation lisent désormais la vue (mêmes noms : `order.shippingAddress.fullName`, `order.items`, `order.totalInCents`…).
- Nouvel abonné `App\EventSubscriber\OrderStatusEmailSubscriber` : trois méthodes `#[AsEventListener]` (une par transition), ignorent un sujet qui n'est pas une `Order`. Un abonné unique parce que les trois e-mails ont la même mécanique ; la confirmation reste à part parce qu'elle porte aussi le décrément du stock.

### 4. Envoi **après commit** : garanti par le transport Doctrine sur la connexion `default`

Analyse du comportement actuel :
- `Mailer::send()` rend une **copie** de l'e-mail dans la requête (événement `MessageEvent` « queued » → `BodyRenderer`), puis expédie l'original au bus ; le `worker` le rend de nouveau avant l'envoi SMTP.
- Le transport `doctrine://default` écrit le message dans `messenger_messages` par **la même connexion DBAL** que l'ORM : l'`INSERT` fait partie de la transaction ouverte par `AdminOrderTransitions` / `OrderPaymentService` / `CheckoutService`. Transaction annulée = message annulé ; message invisible du `worker` tant que la transaction n'est pas validée (InnoDB). C'est déjà ce qui protège la confirmation (commentaire de `OrderPaidSubscriber`).
- `DispatchAfterCurrentBusStamp` et le middleware `doctrine_transaction` ne s'appliquent pas : ils concernent les messages émis **pendant le traitement d'un message** par un bus, pas une transaction ouverte par un service.

Décision : **pas de mécanisme supplémentaire** ; l'invariant « transport des e-mails = Doctrine sur la connexion de l'ORM » est écrit en commentaire dans `messenger.yaml` et protégé par un test unitaire (DSN de `.env` en `doctrine://default`, routage de `SendEmailMessage` vers `async`, aucune surcharge de `MESSENGER_TRANSPORT_DSN` dans `compose.prod.yaml`). Passer à Redis / AMQP imposerait de revoir ce point (e-mail parti pour une transaction annulée).

Conséquences acceptées : une erreur de gabarit lève une exception **dans** la transaction (rendu de la copie dans la requête) : la transition est annulée (500 en back-office), comme pour la confirmation ; les tests de rendu la détectent avant livraison.

### 5. Idempotence

Le graphe `order_process` est **sans cycle** : `ship`, `refund` et `cancel` ne peuvent se produire qu'une fois par commande (`cancelled` et `refunded` sont finales, `paid` n'est jamais réatteinte). Tous les appelants relisent la commande sous `PESSIMISTIC_WRITE` avant d'appliquer la transition (ADR 0006, complément) : un double clic en back-office ou deux requêtes concurrentes donnent un refus du workflow pour la seconde, sans e-mail. Reste la sémantique « au moins une fois » de Messenger (réessai après une erreur SMTP survenue après acceptation) : doublon possible, accepté. Une commande remboursée après expédition reçoit deux e-mails distincts (expédiée, puis remboursée) : voulu.

### 6. Contenu des e-mails

Tous : langue de la commande, référence en gras (motif « texte traduit échappé, puis marqueur remplacé », comme la confirmation ; aucun `|raw` sur une traduction brute), récapitulatif des lignes (nom figé, prix unitaire, quantité, total de ligne) et total TTC, signature et mention « boutique fictive ». Pas de lien vers le site (URL absolues dépendantes de `DEFAULT_URI` et `trusted_hosts`, non fixés en préproduction) ni de date (fuseau du serveur, Europe/Paris, pour tous les clients) : l'e-mail est daté par son envoi.

| E-mail | Objet (fr) | Éléments propres |
| --- | --- | --- |
| Expédiée | « Votre commande {reference} a été expédiée » | adresse de livraison (pays localisé) |
| Remboursée | « Remboursement de votre commande {reference} » | montant remboursé = `totalInCents` de la commande, formaté par `price` |
| Annulée | « Annulation de votre commande {reference} » | phrase selon la raison (`out_of_stock` / `admin`), « aucun montant n'a été débité » (`cancel` ne part que de `cart` / `pending_payment`) |

La mention de la confirmation (« aucun article ne sera expédié ») contredit un e-mail « expédiée » : les nouveaux e-mails ont leur propre mention.

**Réalisation : un gabarit commun** `emails/_order_status_layout.{html,txt}.twig` (salutation, récapitulatif des lignes et total TTC, signature et mention), que chacun des trois e-mails étend (`{% extends %}`) en remplissant deux blocs : `message` (phrase propre, référence en gras ; pour « annulée », phrase selon la raison et « aucun montant débité ») et `details` (adresse de livraison dans « expédiée », montant remboursé dans « remboursée »). Retenu plutôt que des partiels inclus (récapitulatif, pied de page) : le squelette n'est écrit qu'une fois et chaque e-mail ne contient que ce qui lui est propre. La salutation reprend le nom de l'adresse de livraison, à défaut l'adresse e-mail. Les gabarits de confirmation n'utilisent pas ce gabarit commun (rendu inchangé, §7).

### 7. Catalogues `emails+intl-icu.{fr,en,nl,ro}.yaml`

Sections ajoutées, mêmes clés et même ordre dans les quatre langues, sans HTML (`CataloguesSansHtmlTest`), roumain au vouvoiement et diacritiques à virgule (`CatalogueRoumainTest`) :
- `order_email` (commun aux trois nouveaux e-mails) : `greeting`, `table.{article,unit_price,quantity,total}`, `total_incl_tax`, `shipping_address`, `team`, `disclaimer`, `text.{item_line,total_line,shipping_address}` ;
- `order_shipped` : `subject`, `body` ; `order_refunded` : `subject`, `body`, `amount` ; `order_cancelled` : `subject`, `body`, `reason.out_of_stock`, `reason.admin`, `no_charge`.

La section `order_confirmation` n'est **pas** modifiée (son rendu et ses tests restent identiques) ; quelques libellés (en-têtes du tableau, total, adresse, signature) sont donc présents en double (choix de l'utilisateur). Les nouvelles traductions roumaines ont été **relues et validées telles quelles par l'utilisateur** le 2026-12-09. L'en-tête de commentaire des catalogues, qui décrit encore des clés `_html` supprimées, est corrigé.

### 8. Aucune entité dans le contexte d'un e-mail mis en file (audit de sécurité de l'étape 17)

Constat **M1** (gravité moyenne) : `Mailer::send()` met en file le `TemplatedEmail` **non rendu** ; il est sérialisé dans `messenger_messages`, contexte compris (et y reste en cas d'échec, transport `failed`). Le contexte contenait l'entité `Order` : le graphe Doctrine chargé était sérialisé avec elle, y compris, si le `User` était chargé, le **hash bcrypt de son mot de passe**. Défaut présent depuis l'e-mail de confirmation de l'étape 14 (ADR 0008 §7), que la proposition de cet ADR étendait aux trois nouveaux e-mails. Corrigé avant livraison par deux mesures complémentaires :

- **(a) Vue en valeurs simples** `App\Dto\Email\OrderEmailView` (`final readonly`) : référence, e-mail du client, locale, adresse de livraison (`OrderEmailAddress` : nom, rue, complément, code postal, ville, code pays, traduit dans le gabarit par `country_label`), lignes figées (`list<OrderEmailLine>` : nom, prix unitaire, quantité, total de ligne) et total, montants en centimes. Construite par `OrderEmailView::fromOrder()` dans `OrderMailer`, **dans la requête**, tant que l'`EntityManager` est disponible : le préchargement des lignes devient inutile et est supprimé. Elle est passée à **tous** les gabarits d'e-mail, confirmation comprise ; le `$context` supplémentaire est limité aux scalaires (la raison d'annulation y passe en chaîne).
- **(b) `User::__serialize()`** remplace le hash par son empreinte `hash('crc32c', …)` (recommandation de Symfony 7.3+ pour `PasswordAuthenticatedUserInterface`) : défense en profondeur pour toute sérialisation d'un `User` (session, file, cache). `ContextListener::hasUserChanged()` compare cette empreinte à celle du hash relu en base : un changement de mot de passe invalide toujours les sessions ouvertes. Le mot de passe est lu avant la copie des propriétés, pour initialiser un proxy Doctrine.

**Règle : aucune entité dans le contexte d'un e-mail mis en file** ; seulement des scalaires et des vues `readonly` de `src/Dto/Email/`. Tout futur e-mail (réinitialisation de mot de passe, vérification d'adresse…) la suit. Tests : `EmailsSansDonneesSensiblesTest` (le message en file de la confirmation et de « expédiée » ne contient ni entité ni hash), `UserTest::testLaSerialisationRemplaceLeHashParSonEmpreinteCrc32c`.

Autres constats de l'audit :
- **B1** (basse) : test d'échappement avec données hostiles (nom et adresse de livraison, nom de produit figé contenant du HTML) dans les quatre e-mails HTML, `EmailsEchappementTest` : ajouté.
- **B3** (basse) : doublon possible aussi par `messenger:failed:retry` d'un message en fait déjà parti : consigné dans les Conséquences.
- **B2** (basse, antérieur à l'étape 17) : l'adresse e-mail n'est pas vérifiée à l'inscription ; un compte ouvert avec l'adresse d'un tiers fait relayer par la boutique des e-mails de commande vers ce tiers, avec un nom libre dans « Bonjour … ». **Laissé ouvert** : à traiter plus tard par une vérification d'e-mail à l'inscription.

## Conséquences

- Aucune migration, aucune nouvelle dépendance, aucun changement de configuration hors commentaire de `messenger.yaml`.
- Sémantique **« au moins une fois »** : un doublon reste possible après un réessai automatique (erreur SMTP survenue après acceptation, §5) **ou** après un `messenger:failed:retry` d'un message qui était en fait déjà parti (audit B3). Accepté ; avant de rejouer le transport `failed`, vérifier que l'e-mail n'a pas été remis.
- Les messages en échec antérieurs à la livraison (transport `failed`) peuvent encore contenir le graphe `Order` sérialisé : à supprimer (`messenger:failed:remove`) plutôt qu'à rejouer.
- Changement de comportement voulu : la rupture de stock au paiement envoie désormais un e-mail « annulée » ; deux assertions « aucun e-mail » sont à mettre à jour (`OrderPaymentServiceTest`, `PaiementFactifTest`).
- Le `worker` doit être redémarré et le cache vidé après livraison (CLAUDE.md §2.1).
- Alternatives écartées :
  - **envoyer depuis `AdminOrderTransitions`** : oublierait la rupture de stock au paiement et tout futur appelant ; contraire à CLAUDE.md §4.3 (effets par abonnés aux événements du workflow) ;
  - **écouteur Doctrine (`postUpdate`) sur le statut** : contourne le workflow, ne connaît ni la transition ni sa raison ;
  - **événements `entered.<place>`** au lieu de `completed.<transition>` : équivalent ici, mais `completed` est le motif déjà employé pour `pay` ;
  - **un abonné par e-mail** : trois classes presque identiques ;
  - **e-mail « annulée » dans tous les cas** : un client qui abandonne ou recommande recevrait un e-mail pour son propre geste ;
  - **déduire la raison de l'état** (statut précédent, présence d'un administrateur connecté) : `pending_payment → cancelled` est commun aux quatre chemins ; le contexte du workflow est fait pour cela ;
  - **message Messenger propre envoyé après `postCommit`** (ou `DispatchAfterCurrentBusStamp`) : inutile tant que le transport est Doctrine sur la même connexion ; à reconsidérer seulement avec un transport non transactionnel ;
  - **refondre la confirmation sur la section commune `order_email`** : supprime les doublons mais modifie un catalogue et un gabarit validés et un test existant ; écarté par l'utilisateur ;
  - **partiels inclus** (récapitulatif, pied de page) au lieu d'un gabarit commun étendu : squelette répété dans chaque e-mail ;
  - **(M1) seulement `User::__serialize()`** : protège le hash mais laisse en file le reste du graphe (adresses, autres données chargées) et ne protège pas d'une future entité sensible ; gardé en complément de la vue.

## Choix de l'utilisateur (2026-12-09)

Les quatre questions ouvertes de la proposition ont été tranchées ainsi :

1. E-mail « annulée » **seulement pour une rupture de stock au paiement et une annulation par la boutique** ; ni pour un abandon par le client, ni pour une commande remplacée par un nouveau checkout (§2).
2. Contenu : **récapitulatif des articles et total** dans les trois e-mails, **adresse de livraison** dans « expédiée », **montant remboursé** dans « remboursée », **ni lien ni date** (§6).
3. Libellés communs **dupliqués** : l'e-mail de confirmation, son catalogue et ses tests restent intacts (§7).
4. Nouvelles traductions roumaines **relues et validées telles quelles** par l'utilisateur (§7).

Audit de sécurité de l'étape 17 : correction de M1 par (a) et (b) et de B1 demandée par l'utilisateur ; B2 et B3 consignés pour plus tard (§8).

## Amendement du 2026-12-10

Le paramètre `app.shop_name` cité plus haut (§ « Décision ») est supprimé : le nom de la boutique est désormais traduit (clé `brand.name` du domaine `messages`) et `OrderMailer` (langue de la commande) comme `EmailVerificationMailer` (langue de la requête) le traduisent à la construction de l'e-mail, pour l'expéditeur et le contexte `shopName` (chaîne scalaire). Voir l'amendement du 2026-12-10 de l'ADR 0009. Le reste de la décision est inchangé.
