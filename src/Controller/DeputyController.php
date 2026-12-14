<?php

namespace App\Controller;

use App\Entity\User;
use App\Helper\JitsiAdminController;
use App\Service\Deputy\DeputyService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\Symfony\Component\Routing\Attribute\Route('/room/deputy', name: 'app_deputy_')]
class DeputyController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry                $managerRegistry,
        TranslatorInterface            $translator,
        LoggerInterface                $logger,
        ParameterBagInterface          $parameterBag,
        private readonly DeputyService $deputyService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[\Symfony\Component\Routing\Attribute\Route('/toggle/{deputyUid}', name: 'add', methods: ['POST'])]
    public function index(string $deputyUid, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('deputy_toggle', $request->request->getString('_token'))) {
            $this->addFlash('danger', $this->translator->trans('Diese Aktion ist nicht erlaubt.'));

            return $this->redirectToRoute('dashboard');
        }

        $user   = $this->getUser();
        $deputy = $this->doctrine->getRepository(User::class)->findOneBy(['uid' => $deputyUid]);

        if (!in_array($deputy, $user->getAddressbook()->toArray())) {
            $this->addFlash('danger', $this->translator->trans('Diese Aktion ist nicht erlaubt.'));
        } else {
            $res = $this->deputyService->toggleDeputy($user, $deputy);
            $this->addFlash(
                'success',
                $res === DeputyService::$IS_DEPUTY ? $this->translator->trans('deputy.message.added') : $this->translator->trans('deputy.message.removed')
            );
        }

        return $this->redirectToRoute('dashboard');
    }

    #[\Symfony\Component\Routing\Attribute\Route('/toggle-ajax/{deputyUid}', name: 'add_ajax', methods: ['POST'])]
    public function toggleAjax(string $deputyUid, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('deputy_toggle', $request->request->getString('_token'))) {
            return new JsonResponse(['ok' => false], Response::HTTP_FORBIDDEN);
        }

        $user   = $this->getUser();
        $deputy = $this->doctrine->getRepository(User::class)->findOneBy(['uid' => $deputyUid]);

        if (!in_array($deputy, $user->getAddressbook()->toArray())) {
            return $this->render('addressbook/__addressBook.html.twig');
        }
        $this->deputyService->toggleDeputy($user, $deputy);

        return new JsonResponse(['ok' => true]);
    }
}
