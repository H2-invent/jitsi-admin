<?php

namespace App\Controller\Api;

use App\Helper\BearerTokenAuthHelper;
use App\Helper\RequestParamHelper;
use App\Repository\RoomsRepository;
use App\Repository\ServerRepository;
use App\Service\ServerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ServerAPIController extends AbstractController
{
    public function __construct(
        private readonly ServerRepository $serverRepository,
        private readonly RoomsRepository $roomsRepository,
        private readonly BearerTokenAuthHelper $bearerTokenAuthHelper,
        private readonly ServerService $serverService,
    ) {
    }

    #[Route('/api/v1/server/create', name: 'api_server_create', methods: ['POST'])]
    public function index(Request $request): Response
    {
        $apiKey = $this->bearerTokenAuthHelper->getBearerTokenFromRequest($request);
        $server = $this->serverRepository->findOneBy(['apiKey' => $apiKey, 'isAllowedToCloneForAutoscale' => true]);
        if (!$server) {
            return new JsonResponse([
                'error' => true,
                'text'  => 'No Server found. The server mus be allowed to be cloned to autoscale',
                'hint'  => 'use the command php bin/console app:server:allowTo #serverid to allow to clone'
            ]);
        }

        $newServer = $this->serverService->cloneServerForAutoscaling(
            $server,
            RequestParamHelper::getString($request, 'url'),
            RequestParamHelper::getString($request, 'name'),
            RequestParamHelper::getString($request, 'app_id'),
            RequestParamHelper::getString($request, 'app_secret'),
        );

        return new JsonResponse([
            'server_id' => $newServer->getId(),
            'sucess'    => true,
            'error'     => false
        ]);
    }

    #[Route('/api/v1/server/getRooms', name: 'api_server_getRooms', methods: ['GET'])]
    public function getRooms(Request $request): Response
    {
        $apiKey = $this->bearerTokenAuthHelper->getBearerTokenFromRequest($request);
        $server = $this->serverRepository->findOneBy(['apiKey' => $apiKey]);
        if (!$server) {
            return new JsonResponse(['error' => true, 'text' => 'No Server found']);
        }

        $rooms   = $this->roomsRepository->findRoomsForRoomInGivenMinutes($server, (int)$request->query->get('minutes'));
        $roomIds = array_map(fn($room) => $room->getUidReal(), $rooms);

        return new JsonResponse([
            'server_id' => $server->getId(),
            'success'   => true,
            'error'     => false,
            'room_ids'  => $roomIds
        ]);
    }
}
