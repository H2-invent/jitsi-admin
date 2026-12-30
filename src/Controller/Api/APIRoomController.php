<?php

namespace App\Controller\Api;

use App\Entity\Rooms;
use App\Entity\Server;
use App\Helper\BearerTokenAuthHelper;
use App\Helper\JitsiAdminController;
use App\Repository\ServerRepository;
use App\Service\Api\KeycloakService;
use App\Service\Api\RoomService;
use App\Service\LicenseService;
use App\Service\ServerUserManagment;
use App\Service\UserCreatorService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class APIRoomController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry                        $managerRegistry,
        TranslatorInterface                    $translator,
        LoggerInterface                        $logger,
        ParameterBagInterface                  $parameterBag,
        private readonly BearerTokenAuthHelper $bearerTokenAuthHelper,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/api/v1/room', name: 'api_room_create', methods: ['POST'])]
    public function index(
        UserCreatorService    $userCreatorService,
        LicenseService        $licenseService,
        Request               $request,
        ParameterBagInterface $parameterBag,
        RoomService           $roomService,
        KeycloakService       $keycloakService
    ): Response {
        //we are looking for the user
        $email = (string)$request->get('email');
        $user  = $keycloakService->getUSer($email, $request->get('keycloakId'));

        $serverUrl = $request->get('server');
        $apiKey    = $this->bearerTokenAuthHelper->getBearerTokenFromRequest($request);

        /** @var ServerRepository $serverRepository */
        $serverRepository = $this->doctrine->getRepository(Server::class);
        $server           = $apiKey ? $serverRepository->findServerWithEmailandUrl((string)$serverUrl, $email, $apiKey) : null;
        if (!$server) {
            return new JsonResponse(['error' => true, 'text' => 'No Server found']);
        }

        // if the user does not exist then we make a new one with the Email, but only for authorized requests
        if (!$user) {
            $user = $userCreatorService->createUser($email, $email, '', '');
        }

        //we create the start Datetime
        $start    = $this->parseStart($request);
        $duration = $request->get('duration');
        $name     = $request->get('name');
        if (!$start || !is_numeric($duration) || !is_string($name) || $name === '') {
            return new JsonResponse(['error' => true, 'text' => 'Parameter start, duration or name is missing or invalid']);
        }
        //we are looking for the server with the Email and the ServerUrl

        // If there is no server, then we take the default server which is accessabl for all jitsi admin users
        // We initialize the Room with the data;
        try {
            $room = $roomService->createRoom($user, $server, $start, (float)$duration, $name);
        } catch (\Throwable $exception) {
            $this->logger->error('Could not create the room via api', ['exception' => $exception]);
            return new JsonResponse(['error' => true]);
        }

        return new JsonResponse(['error' => false, 'uid' => $room->getUidReal(), 'text' => 'Meeting erfolgreich angelegt']);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/api/v1/room', name: 'apiV1_roomDelete', methods: ['DELETE'])]
    public function removeRoom(Request $request, ParameterBagInterface $parameterBag, RoomService $roomService): Response
    {
        $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uidReal' => $request->get('uid')]);

        if (!$room || $room->getModerator() === null) {
            return new JsonResponse(['error' => true, 'text' => 'Room not found ']);
        }
        if (!$this->bearerTokenAuthHelper->isAuthorizedForServer($request, $room->getServer())) {
            return new JsonResponse(['error' => true, 'text' => 'No Server found']);
        }
        $roomService->deleteRoom($room);
        return new JsonResponse(['error' => false, 'text' => 'Erfolgreich gelöscht']);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/api/v1/room', name: 'api_room_edit', methods: ['PUT'])]
    public function editRoom(LicenseService $licenseService, Request $request, ParameterBagInterface $parameterBag, RoomService $roomService): Response
    {
        $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uidReal' => $request->get('uid')]);

        if (!$room || $room->getModerator() === null) {
            return new JsonResponse(['error' => true, 'text' => 'Room no found']);
        };

        //we create the start Datetime
        $start    = $this->parseStart($request);
        $duration = $request->get('duration');
        $name     = $request->get('name');
        if (!$start || !is_numeric($duration) || !is_string($name) || $name === '') {
            return new JsonResponse(['error' => true, 'text' => 'Parameter start, duration or name is missing or invalid']);
        }

        // We are looking for the server with the Email and the ServerUrl
        $serverUrl = $request->get('server');
        $apiKey    = $this->bearerTokenAuthHelper->getBearerTokenFromRequest($request);

        /** @var ServerRepository $serverRepository */
        $serverRepository = $this->doctrine->getRepository(Server::class);
        $server           = $apiKey ? $serverRepository->findServerWithEmailandUrl((string)$serverUrl, (string)$room->getModerator()->getEmail(), $apiKey) : null;
        //If there is no server, then we take the default server which is accessabl for all jitsi admin users
        if (!$server) {
            return new JsonResponse(['error' => true, 'text' => 'No Server found']);
        }

        // We initialize the Room with the data;
        $room = $roomService->editRoom($room, $server, $start, (float)$duration, $name);
        return new JsonResponse(['error' => false, 'uid' => $room->getUidReal(), 'text' => 'Meeting erfolgreich geändert']);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/api/v1/serverInfo', name: 'api_user_get_server', methods: ['GET'])]
    public function getServers(
        ServerUserManagment   $serverUserManagment,
        Request               $request,
        ParameterBagInterface $parameterBag,
        RoomService           $roomService,
        KeycloakService       $keycloakService
    ): Response {
        $user = $keycloakService->getUSer((string)$request->get('email'), $request->get('keycloakId'));
        if (!$user) {
            return new JsonResponse(['error' => true, 'text' => 'User not found']);
        }
        $server = $serverUserManagment->getServersFromUser($user);

        $serv = [];
        $res  = [];
        foreach ($server as $data) {
            $serv[] = $data->getUrl();
        }
        $res['server'] = $serv;
        $res['email']  = $user->getEmail();
        $res['error']  = false;
        return new JsonResponse($res);
    }

    private function parseStart(Request $request): ?\DateTimeImmutable
    {
        $start = $request->get('start');
        if (!is_string($start) || $start === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($start);
        } catch (\Exception) {
            return null;
        }
    }
}
