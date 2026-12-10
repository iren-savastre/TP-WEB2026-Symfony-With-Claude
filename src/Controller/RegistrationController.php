<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Enum\AppLocale;
use App\Form\RegistrationType;
use App\Service\Security\EmailAlreadyUsedException;
use App\Service\Security\RegistrationThrottle;
use App\Service\Security\UserRegistration;
use Symfony\Component\Form\FormError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistration $userRegistration,
        private readonly RegistrationThrottle $registrationThrottle,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $form = $this->createForm(RegistrationType::class, new RegistrationData());
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $retryAfter = $this->registrationThrottle->consume($request);
            if (null !== $retryAfter) {
                return $this->render('security/register_too_many.html.twig', ['retry_after' => $retryAfter], new Response(status: Response::HTTP_TOO_MANY_REQUESTS, headers: ['Retry-After' => (string) $retryAfter]));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $this->userRegistration->register($form->getData(), AppLocale::tryFrom($request->getLocale()) ?? AppLocale::Fr);
            } catch (EmailAlreadyUsedException) {
                $form->get('email')->addError(new FormError($this->translator->trans(EmailAlreadyUsedException::TRANSLATION_KEY, [], 'validators')));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->security->login($user, 'form_login', 'main');
            // Nom de la boutique traduit à l'affichage du flash, dans la langue de la page qui l'affiche
            // (TranslatableMessage traduit ses paramètres traduisibles ; amendement de l'ADR 0009).
            $this->addFlash('success', new TranslatableMessage('flash.registration.welcome', ['first_name' => $user->getFirstName(), 'shop_name' => new TranslatableMessage('brand.name')]));
            $this->addFlash('info', new TranslatableMessage('flash.registration.verify_email', ['email' => $user->getEmail()]));

            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
