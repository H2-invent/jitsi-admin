<?php

namespace App\Controller;

use App\Form\Type\ProfileImageType;
use App\Helper\JitsiAdminController;
use App\Service\Theme\ThemeService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ProfileImageChangeController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry               $managerRegistry,
        TranslatorInterface           $translator,
        LoggerInterface               $logger,
        ParameterBagInterface         $parameterBag,
        private readonly ThemeService $themeService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/profileImage/change', name: 'profile_image_change')]
    public function index(Request $request, TranslatorInterface $translator): Response
    {
        if ($this->themeService->getApplicationProperties('LAF_HIDE_PROFILEPICTURE') === 1) {
            throw new NotFoundHttpException('This function is not allowed here');
        }
        $user = $this->getUser();
        $form = $this->createForm(ProfileImageType::class, $user, ['action' => $this->generateUrl('profile_image_save')]);

        return $this->render(
            'time_zone/index.html.twig',
            [
                'form'  => $form->createView(),
                'title' => $translator->trans('second.email.title')
            ]
        );
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/profileImage/save', name: 'profile_image_save')]
    public function new(Request $request, TranslatorInterface $translator, LoggerInterface $logger, ValidatorInterface $validator): Response
    {
        $user = $this->getUser();

        $form = $this->createForm(ProfileImageType::class, $user, ['action' => $this->generateUrl('profile_image_save')]);
        try {
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $user  = $form->getData();
                $error = $user->getProfilePicture() ? $validator->validate($user->getProfilePicture()) : [];
                if (sizeof($error)) {
                    foreach ($error as $data) {
                        $this->addFlash('danger', $data->getMessage());
                    }

                    return $this->redirectToRoute('dashboard');
                }

                if ($user->getSecondEmail()) {
                    foreach (explode(',', $user->getSecondEmail()) as $data) {
                        if (!filter_var(trim($data), FILTER_VALIDATE_EMAIL)) {
                            throw new \InvalidArgumentException('Invalid Email: ' . $data);
                        }
                    }
                }

                $user->getProfilePicture()?->setUpdatedAt(new \DateTimeImmutable());
                $user->setUpdatedAt(new \DateTimeImmutable());
                $em = $this->doctrine->getManager();
                $em->persist($user);
                $em->flush();
                $user = $this->getUser();
                if ($user->getProfilePicture() && !$user->getProfilePicture()->getDocumentFileName()) {
                    $user->setProfilePicture(null);
                    $em->persist($user);
                    $em->flush();
                }
            }
        } catch (\InvalidArgumentException $exception) {
            $logger->error($exception->getMessage());
            $this->addFlash('danger', $translator->trans('Ungültige Email. Bitte überprüfen Sie ihre Emailadresse.'));
            return $this->redirectToRoute('dashboard');
        } catch (\Throwable $exception) {
            $logger->error('Could not save the profile', ['exception' => $exception]);
            $this->addFlash('danger', $translator->trans('Fehler'));
            return $this->redirectToRoute('dashboard');
        }
        $this->addFlash('success', $translator->trans('CC-E-Mails erfolgreich geändert auf: {secondEmails}', ['{secondEmails}' => $user->getSecondEmail()]));

        return $this->redirectToRoute('dashboard');
    }
}
