# 0012 — Vérification de l'adresse e-mail à l'inscription

- **Statut :** **Accepté le 2026-12-10** (proposé le 2026-12-09 ; étape 18, branche `feature/18-verification-email`). Les choix produit ont été tranchés par l'utilisateur le 2026-12-09 (voir « Choix de l'utilisateur ») ; le texte décrit ce qui a été livré, corrections de l'audit de sécurité de l'étape 18 comprises.
- **Date :** 2026-12-09
- **Auteur :** agent `architecte`

## Contexte

Audit de l'étape 17, **B2** (basse, ADR 0011 §8) : l'inscription ne vérifie pas l'adresse. Un attaquant peut ouvrir un compte avec l'adresse d'une victime, mettre un texte libre comme nom de livraison (repris dans « Bonjour … ») et faire envoyer par la boutique des e-mails de commande à la victime : confirmation (le paiement est factice), « annulée » pour rupture de stock (déclenchable sans payer), puis « expédiée » / « remboursée » si la boutique traite la commande.

Existant utile :
- `RegistrationController` → `UserRegistration::register()` (persist + flush), puis connexion automatique (`Security::login()`), flash `flash.registration.welcome`. Limiteur `registration` : 10 soumissions / heure / IP. Le message « compte déjà existant » permet l'énumération (risque accepté depuis l'audit de l'étape 7).
- Sécurité : `form_login` (pas d'authentificateur maison), `login_throttling` 5 / 15 min, `remember_me` (signature `password`, `email`), `LoginTimingEqualizerSubscriber` (temps égalisé pour un e-mail inconnu). Aucune réinitialisation de mot de passe, aucun changement d'e-mail (l'e-mail est en lecture seule dans EasyAdmin).
- `User` : pas de langue (ADR 0008 : la langue est portée par `Order`), `__serialize()` qui remplace le hash par son empreinte `crc32c` (ADR 0011 §8). `ContextListener::hasUserChanged()` compare mot de passe, rôles et identifiant, pas les autres champs.
- Toute adresse destinataire d'un e-mail de commande vient de `CheckoutService::placeOrder()` (`Order::customerEmail` = e-mail du compte) : **aucune commande, aucun e-mail de commande**.
- E-mails par Messenger, transport `doctrine://default` (écrit dans la transaction de l'appelant, ADR 0011 §4) ; `TemplatedEmail` sérialisé **non rendu** dans `messenger_messages`, rendu de nouveau dans le `worker` ; règle : **aucune entité dans le contexte d'un e-mail mis en file** (ADR 0011 §8).
- `DEFAULT_URI=http://localhost` dans `.env` (le site de dev est sur le port 8000) ; obligatoire dans `compose.prod.yaml`, non transmis au `worker` de dev. C'est la raison pour laquelle l'étape 17 n'a mis aucun lien dans les e-mails.
- `symfonycasts/verify-email-bundle` **absent** de `composer.json` ; dernière version **v1.19.0** : PHP `>=8.3`, Symfony `^6.4.5 | ^7.0` → compatible PHP 8.5 / Symfony 7.4.

## Décision

### 1. Mécanisme : `symfonycasts/verify-email-bundle` (^1.19)

Lien signé (`UriSigner` de HttpFoundation, **hôte compris** dans la signature), à durée limitée (`expires`), avec un jeton HMAC (secret du noyau) calculé sur **l'identifiant et l'e-mail** de l'utilisateur. `generateSignature('app_verify_email', id, email, ['_locale' => …])` le produit ; `validateEmailConfirmationFromRequest($request, id, email)` le contrôle et lève `ExpiredSignatureException`, `InvalidSignatureException` ou `WrongEmailVerifyException`.

- **Aucun jeton en base** : le lien est sans état. Il n'est pas « à usage unique » au sens strict, mais rejouer un lien sur un compte déjà vérifié ne fait rien (§5).
- **Lié à l'e-mail** : si l'adresse change, le jeton ne correspond plus (`WrongEmailVerifyException`).
- Durée : configurée par `symfonycasts_verify_email.lifetime` (**24 h**, choix de l'utilisateur).
- Les messages d'erreur du bundle (domaine `VerifyEmailBundle`, roumain non garanti) ne sont **pas** affichés : chaque exception est associée à une clé de nos catalogues.

### 2. Conséquence d'un compte non vérifié : connexion autorisée, **commande refusée**

- La connexion reste possible (connexion automatique après l'inscription conservée, panier de session conservé). Le contrôle d'accès, le limiteur de connexion, le « rester connecté » et l'égalisation des temps ne changent pas.
- **Le checkout est refusé** tant que l'adresse n'est pas vérifiée : `CheckoutController` affiche une page « confirmez votre adresse » (HTTP 403) avec le bouton de renvoi, et `CheckoutService::placeOrder()` lève `EmailNotVerifiedException` avant toute écriture (défense en profondeur).
- Contournement de B2 : sans commande, aucun e-mail de commande ne peut partir vers une adresse non vérifiée, quelle que soit la transition (paiement, rupture, back-office). Le seul e-mail qu'une adresse non vérifiée peut recevoir est **l'e-mail de vérification**, dont le contenu est **fixe** : salutation neutre (« Bonjour, »), sans le prénom ni aucun texte saisi par l'inscrit (§6).
- Pas de rôle dynamique (`ROLE_VERIFIED`) : `hasUserChanged()` compare les rôles, la vérification déconnecterait l'utilisateur dans ses autres navigateurs ; le contrôle se fait par `User::isEmailVerified()`.

### 3. Ouverture du lien : **utilisateur connecté exigé**, sur le compte du lien

- Route `GET /{_locale}/verification-email` (`app_verify_email`, chemin non traduit comme les autres, ADR 0008), `#[IsGranted('ROLE_USER')]` (une session « rester connecté » suffit : il faut à la fois le lien et la session).
- Lien ouvert dans un autre navigateur ou sans session : redirection vers la connexion, l'URL signée est mémorisée comme page cible (comportement standard de `form_login` pour un `GET`), puis vérification après connexion. Le lien reste valable (même URL, même hôte).
- Autre compte connecté dans ce navigateur : jeton différent → « lien invalide pour ce compte », rien n'est modifié.
- Pourquoi : une victime qui clique « par curiosité » sur le lien d'un compte ouvert à son nom ne connaît pas le mot de passe et ne peut donc pas vérifier ce compte à la place de l'attaquant ; les robots qui suivent les liens des e-mails (anti-spam) ne vérifient rien non plus. C'est aussi le réglage par défaut de `make:registration-form`.
- Le contrôleur ne **connecte jamais** quelqu'un par le lien (la possession du lien n'est pas une authentification).

### 4. Renvoi du lien : depuis le compte connecté seulement

- `POST /{_locale}/verification-email/renvoyer` (`app_verify_email_resend`), `ROLE_USER`, jeton CSRF **stateless** `email_verification` (ajouté à `stateless_token_ids`, champ `data-controller="csrf-protection"`, cf. `JetonsCsrfStatelessGabaritsTest`), réponse PRG (redirection + flash).
- **Aucune énumération possible** : on ne saisit pas d'adresse, le lien part vers l'adresse du compte connecté. Pas de formulaire anonyme « renvoyer à cette adresse ».
- Limiteur `email_verification` : **3 envois par heure et par compte**, complété après l'audit de l'étape 18 (B3) par un plafond de **10 envois par jour et par compte** (clé = UUID de l'utilisateur), `sliding_window`, sur le modèle de `RegistrationThrottle` ; dépassement → flash « trop de demandes, réessayez dans N minutes », aucun e-mail. L'e-mail envoyé à l'inscription ne consomme pas ce limiteur (il est déjà borné par `registration`).
- Compte déjà vérifié : flash d'information, aucun e-mail.

### 5. Vérification

`App\Service\Security\EmailVerifier::verify(Request, User)` : si `isEmailVerified()` → résultat « déjà vérifiée » (aucune écriture, la date n'est jamais réécrite) ; sinon validation par le bundle, puis `User::markEmailVerified($clock->now())` et `flush`. Le contrôleur traduit le résultat ou l'exception en flash et redirige vers « Mon compte » (le client peut reprendre son panier). Réponses du contrôleur avec `Referrer-Policy: no-referrer` ; aucune page n'est rendue avec le jeton dans l'URL (toujours une redirection).

### 6. E-mail de vérification

- Service `App\Service\Security\EmailVerificationMailer::send(User $user, AppLocale $locale)` : construit le lien **dans la requête** et le passe au gabarit **en chaîne** ; contexte = `verificationUrl` (string), `expiresInHours` (int), `shopName` (string) — **aucune entité** (règle de l'ADR 0011 §8, contrôle des scalaires comme dans `OrderMailer`).
- **Lien absolu** : produit dans la requête HTTP (inscription ou renvoi), donc avec le schéma et l'hôte de la requête (`trusted_proxies` / `trusted_hosts` en production) ; le `worker` ne génère aucune URL, `DEFAULT_URI` et `router.request_context` n'interviennent pas. Un en-tête `Host` forgé produirait un lien dont la signature (hôte compris) est refusée par le vrai site ; en production `trusted_hosts` le refuse déjà. Si un jour une commande console envoie ce lien, `DEFAULT_URI` devra être exact (dev : `http://localhost:8000`).
- **Langue** : celle de la requête au moment de l'inscription ou du renvoi (`_locale` du préfixe d'URL) ; `TemplatedEmail::locale()` et objet traduit dans cette langue (ADR 0008 §7). **Pas de colonne `locale` sur `User`** (ADR 0008 inchangé). Le lien porte aussi `_locale` : la page de retour est dans la même langue.
- Gabarits `emails/email_verification.{html,txt}.twig` ; catalogue `emails` section `email_verification` (`subject`, `greeting`, `body`, `link_label`, `expires` en ICU `plural` avec `one` / `few` / `other` pour `ro`, `not_you`, `team`, `disclaimer`) dans les quatre langues, **sans HTML** : le gabarit HTML compose le lien (`<a href="{{ verificationUrl }}">{{ 'email_verification.link_label'|trans }}</a>`), le texte affiche l'URL brute. Pas de prénom (§2). Phrase « si vous n'êtes pas à l'origine de cette inscription, ignorez ce message : aucune commande ne pourra être passée avec cette adresse ».
- Envoi **dans la transaction** de l'inscription (`UserRegistration` : persist, flush, envoi dans `wrapInTransaction`) : compte et message sont validés ou annulés ensemble (même mécanisme que l'ADR 0011 §4).

### 7. Données : `User::emailVerifiedAt`, migration

- `#[ORM\Column(type: DATETIME_IMMUTABLE, nullable: true)] private ?\DateTimeImmutable $emailVerifiedAt = null;` (colonne `email_verified_at`) ; `isEmailVerified(): bool`, `getEmailVerifiedAt()`, `markEmailVerified(\DateTimeImmutable $at): void` (sans effet si déjà vérifié). Aucun setter public pour « dévérifier » ; `setEmail()` remet la date à `null` si l'adresse **change** sur un compte vérifié (invariant : une date de vérification vaut pour une adresse). Une date plutôt qu'un booléen : même coût, et on sait quand.
- `__serialize()` inchangé (la date est sérialisée comme les autres champs, sans risque).
- Migration : `ALTER TABLE `user` ADD email_verified_at DATETIME DEFAULT NULL` puis **`UPDATE `user` SET email_verified_at = created_at`** : tous les comptes existants (démo, admin, clients) sont réputés vérifiés (choix de l'utilisateur). `down()` : suppression de la colonne.
- Fixtures : `UserFactory` crée par défaut un compte **vérifié** (les comptes de démo d'`AppStory` restent utilisables tels quels, les tests existants aussi) ; état `unverified()` pour les tests et pour le compte de démo non vérifié `nouveau@example.com`.
- Administrateurs : aucune règle particulière (créés par les fixtures, donc vérifiés ; le back-office n'est pas conditionné à la vérification). EasyAdmin affiche « E-mail vérifié le » en lecture seule.

### 8. Sécurité, résumé

- Jeton rejoué après vérification : sans effet. Rejoué après changement d'adresse : refusé. Expiré : refusé, renvoi proposé.
- Fuites : pas de page rendue avec le jeton (redirection, `Referrer-Policy: no-referrer`), aucune journalisation **volontaire** de l'URL. Restent l'accès nginx (requête complète), le journal applicatif de prod si une erreur survient dans la requête (`fingers_crossed` vide alors le tampon, dont la ligne « Matched route » du `RouterListener` avec la query string : audit étape 18, B2) et le message en file dans `messenger_messages` (supprimé après envoi, conservé dans `failed` en cas d'échec) : accepté par l'utilisateur (2026-12-09), car il faut un accès aux journaux, le lien expire, exige la session du compte et ne donne aucun autre droit. Remède possible plus tard : processeur Monolog masquant `token` et `signature` pour `app_verify_email`.
- Débit : inscription 10/h/IP (existant), renvoi **3/h et 10/jour par compte** (plafond journalier ajouté après l'audit de l'étape 18, B3) : une victime reçoit au plus une dizaine d'e-mails de vérification par jour, au contenu fixe. Chaque inscription envoie un e-mail vers l'adresse saisie (audit étape 18, B4) : accepté ; CAPTCHA ou plafond global à prévoir si le site devient public.
- Liaison à l'hôte : la signature couvre l'hôte (`sign_without_host: false`, testé) ; le lien étant construit avec l'hôte de la requête, `trusted_hosts` doit être exact en préproduction et en production (audit étape 18, B1 ; `docs/devops/vps-preprod.md`).

## Conséquences

- Nouvelle dépendance `symfonycasts/verify-email-bundle` (MIT), configuration `config/packages/verify_email.yaml`, une migration, un limiteur, un jeton CSRF stateless de plus.
- Un nouvel inscrit ne peut plus commander avant d'avoir cliqué sur le lien (Mailpit en dev). Les tests de parcours qui commandent avec un compte créé par `UserFactory` ne changent pas (vérifié par défaut).
- **Accaparement d'adresse** (inchangé, mais désormais visible) : un compte non vérifié ouvert avec l'adresse d'un tiers empêche ce tiers de s'inscrire (« compte déjà existant »). Il ne lui envoie plus d'e-mail de commande. Remèdes possibles plus tard : réinitialisation du mot de passe par e-mail (prouve la possession de l'adresse et vérifie le compte) ou purge des comptes non vérifiés anciens.
- Les URL des e-mails dépendent de l'hôte de la requête : en préproduction, `trusted_hosts` et `trusted_proxies` doivent être fixés (déjà requis par `compose.prod.yaml` et l'audit de l'étape 7).
- Expiration testée sans horloge simulée : le bundle compare `expires` à `time()` (pas de `ClockInterface`).
- Alternatives écartées :
  - **implémentation maison avec `UriSigner`** (HttpFoundation 7.4 : `sign($uri, $expiration)`, `verify()`, horloge injectable) : aucune dépendance et expiration testable par `MockClock`, mais la liaison à l'e-mail, le format et les cas d'erreur seraient à écrire et auditer nous-mêmes ; le bundle fait exactement cela et c'est l'outil standard de Symfony (`make:registration-form`) ;
  - **jeton aléatoire en base** (table ou colonne, haché) : usage unique réel, mais migration, purge et course de concurrence en plus, pour un gain nul (vérifier deux fois ne fait rien) ;
  - **refuser la connexion** tant que l'adresse n'est pas vérifiée (`UserChecker`) : supprime la connexion automatique et le renvoi depuis le compte (il faudrait un formulaire anonyme, donc gérer l'énumération) ; plus strict que nécessaire, puisque seul le checkout produit des e-mails ;
  - **autoriser le checkout sans envoyer d'e-mail** : un client légitime non vérifié perdrait silencieusement ses confirmations ; condition à disperser dans chaque envoi ; commandes passées au nom d'un tiers toujours possibles ;
  - **vérification anonyme par lien** (identifiant dans l'URL, pas de session exigée) : plus confortable sur un autre appareil, mais un clic de la victime ou d'un robot anti-spam vérifie le compte de l'attaquant (rouvre B2) ;
  - **rôle `ROLE_VERIFIED` calculé** : la vérification changerait les rôles et déconnecterait les autres sessions (`hasUserChanged()`) ;
  - **colonne `locale` sur `User`** pour la langue de l'e-mail : contraire à l'ADR 0008 et inutile (l'e-mail part pendant la requête dont on connaît la langue) ;
  - **générer le lien dans le gabarit (`url()`) au rendu par le `worker`** : dépendrait de `DEFAULT_URI`, faux en dev et non transmis au `worker`.

## Choix de l'utilisateur

**Tranchés par l'utilisateur le 2026-12-09 : les neuf recommandations ci-dessous sont acceptées** (compte de démo non vérifié : `nouveau@example.com`).

1. Effet d'un compte non vérifié : connexion autorisée, **checkout refusé** (§2) — recommandé.
2. Ouverture du lien : **connexion exigée** (§3) — recommandé — ou vérification anonyme.
3. Durée de validité du lien : **24 h** — recommandé (bundle : 1 h par défaut).
4. Renvoi : **depuis le compte connecté seulement, 3 par heure** — recommandé ; plafond de **10 par jour** ajouté après l'audit (B3).
5. Comptes existants : **réputés vérifiés par la migration** — recommandé.
6. Un **compte de démo non vérifié** dans `AppStory` (ex. `nouveau@example.com`) pour montrer le parcours — recommandé.
7. E-mail de vérification **sans prénom** (salutation neutre) — recommandé.
8. Accaparement d'adresse : **accepté pour l'instant**, réinitialisation du mot de passe à prévoir plus tard — recommandé.
9. Relecture par l'utilisateur des nouvelles traductions roumaines (comme aux étapes 16 et 17) : validées telles quelles (2026-12-09, « Se trimite… » le 2026-12-10).
