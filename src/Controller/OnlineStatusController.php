<?php

namespace App\Controller;

use App\Helper\JitsiAdminController;
use App\Service\OnlineStatus\OnlineStatusService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class OnlineStatusController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry                      $managerRegistry,
        TranslatorInterface                  $translator,
        LoggerInterface                      $logger,
        ParameterBagInterface                $parameterBag,
        private readonly OnlineStatusService $onlineStatusService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    public static int $ONLINE  = 1;
    public static int $OFFLINE = 0;

    #[\Symfony\Component\Routing\Attribute\Route('/room/online/status', name: 'app_online_status', methods: ['POST'])]
    public function index(Request $request): Response
    {
        $status  = $request->request->get('status');
        $allowed = [(string) self::$OFFLINE, (string) self::$ONLINE];

        // The stored status is minted into the websocket JWT and read back as presence by every
        // other user's addressbook, so only the two states the profile menu can produce are kept.
        if (!is_scalar($status) || !in_array((string) $status, $allowed, true)) {
            return new JsonResponse(['error' => true], Response::HTTP_BAD_REQUEST);
        }

        // Changing the status must not be triggerable by a third party page; the token is
        // rendered into the profile menu and forwarded by assets/js/onlineStatus.js.
        $token = $request->request->get('_token');
        if (!is_string($token) || !$this->isCsrfTokenValid('online_status', $token)) {
            return new JsonResponse(['error' => true], Response::HTTP_FORBIDDEN);
        }

        $em   = $this->doctrine->getManager();
        $user = $this->getUser();
        $user->setOnlineStatus((int) $status);
        $em->persist($user);
        $em->flush();

        return new JsonResponse(['error' => false, 'status' => $this->onlineStatusService->getUserStatus($user)]);
    }
}
