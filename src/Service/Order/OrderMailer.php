<?php

declare(strict_types=1);

namespace App\Service\Order;

use App\Dto\Email\OrderEmailView;
use App\Entity\Order;
use App\Enum\OrderEmail;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoi des e-mails de commande au client, dans la langue de la commande (ADR 0008 §7, ADR 0011 §3).
 *
 * L'e-mail part par Messenger (transport « async » = Doctrine sur la connexion de l'ORM) : appelé dans une
 * transaction, le message est annulé avec elle et reste invisible du worker tant qu'elle n'est pas validée
 * (ADR 0011 §4).
 *
 * Le message est mis en file NON rendu et sérialisé dans `messenger_messages` : son contexte ne contient que des
 * valeurs simples (OrderEmailView), jamais d'entité, pour ne pas y copier le graphe Doctrine chargé (User et hash
 * de son mot de passe compris ; audit de sécurité de l'étape 17, M1).
 *
 * Le nom de la boutique (expéditeur et corps ; les objets de commande ne le citent pas) est traduit ICI dans la
 * langue de la commande (clé « brand.name » du domaine « messages », amendement de l'ADR 0009) et voyage en chaîne
 * dans le contexte : le worker n'a rien à traduire de plus, et l'en-tête From, construit avant la mise en file,
 * porte le même nom.
 */
final class OrderMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.shop_email%')]
        private readonly string $shopEmail,
    ) {
    }

    /**
     * @param array<string, mixed> $context variables supplémentaires des gabarits : valeurs simples seulement
     *                                     (string, int, float, bool, null), contrôlées ci-dessous, car sérialisées
     *                                     vers le worker (aucune entité)
     */
    public function send(Order $order, OrderEmail $email, array $context = []): void
    {
        // Tout objet ou tableau est refusé : il pourrait copier une entité dans la file d'attente (contre-audit de
        // l'étape 17).
        foreach ($context as $cle => $valeur) {
            if (null !== $valeur && !\is_scalar($valeur)) {
                throw new \InvalidArgumentException(\sprintf('Le contexte d\'un e-mail ne contient que des valeurs simples : « %s » est de type %s.', $cle, get_debug_type($valeur)));
            }
        }

        // Vue construite ici, tant que l'EntityManager est disponible (lignes chargées depuis la base).
        $view = OrderEmailView::fromOrder($order);

        // Langue de la commande (et non celle de la requête courante) : BodyRenderer rend le gabarit dans
        // cette locale, y compris dans le worker (ADR 0008 §7).
        $locale = $view->locale;
        $shopName = $this->translator->trans('brand.name', [], 'messages', $locale);

        $this->mailer->send(
            (new TemplatedEmail())
                ->locale($locale)
                ->from(new Address($this->shopEmail, $shopName))
                ->to($view->customerEmail)
                ->subject($this->translator->trans($email->subjectKey(), ['reference' => $view->reference], 'emails', $locale))
                ->htmlTemplate($email->htmlTemplate())
                ->textTemplate($email->textTemplate())
                ->context(['order' => $view, 'shopName' => $shopName] + $context),
        );
    }
}
