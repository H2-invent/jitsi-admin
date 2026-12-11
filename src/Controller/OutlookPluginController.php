<?php

namespace App\Controller;

use App\Entity\Server;
use App\Entity\User;
use App\Helper\RequestParamHelper;
use App\Service\CreateHttpsUrl;
use App\Service\PublicConference\PublicConferenceService;
use App\Service\ServerUserManagment;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/outlook/plugin', name: 'app_outlook_plugin')]
final class OutlookPluginController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface           $entityManager,
        private ServerUserManagment              $serverUserManagment,
        private readonly PublicConferenceService $publicConferenceService,
        private readonly CreateHttpsUrl          $createHttpsUrl,
        private LoggerInterface                  $logger,
    )
    {

    }


    #[Route('/logout', name: 'logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        if (!$request->headers->has('Authorization')) {
            return new JsonResponse(['error' => 'Error reading Authorization']);
        }
        $token = $request->headers->get('Authorization');
        if (!$token) {
            return new JsonResponse(['error' => 'Error reading token']);
        }
        $token = substr($token, 7);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['outlookPluginToken' => $token]);
        if (!$user) {
            return new JsonResponse(['error' => true, 'reason' => 'No user loged found']);
        }
        if ($user->getOutlookPluginToken()) {
            $user->setOutlookPluginToken(null);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        }
        return new JsonResponse(['success' => true]);
    }

    #[Route('/server', name: 'server', methods: ['GET'])]
    public function server(Request $request): Response
    {
        if (!$request->headers->has('Authorization')) {
            return new JsonResponse(['error' => 'Error reading Authorization']);
        }
        $token = $request->headers->get('Authorization');
        if (!$token) {
            return new JsonResponse(['error' => 'Error reading token']);
        }
        $token = substr($token, 7);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['outlookPluginToken' => $token]);
        if (!$user) {
            return new JsonResponse(['error' => true, 'reason' => 'User not found']);
        }

        $servers = $this->serverUserManagment->getServersFromUser($user);
        $serverArr = [];
        foreach ($servers as $server) {
            $serverArr[] = ['id' => $server->getId(), 'name' => $server->getServerName()];
        }
        return new JsonResponse($serverArr);

    }

    #[Route('/createConference', name: 'createConference', methods: ['POST'])]
    public function createConference(Request $request): Response
    {
        $serverID = RequestParamHelper::getString($request, 'server_id');
        $server = $this->entityManager->getRepository(Server::class)->find($serverID);
        if (!$server) {
            return new JsonResponse(['error' => true, 'reason' => 'Server not found']);
        }
        if (!$request->headers->has('Authorization')) {
            return new JsonResponse(['error' => 'Error reading Authorization']);
        }
        $token = $request->headers->get('Authorization');
        if (!$token) {
            return new JsonResponse(['error' => 'Error reading token']);
        }
        $token = substr($token, 7);

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['outlookPluginToken' => $token]);
        if (!$user) {
            return new JsonResponse(['error' => true, 'reason' => 'User not found']);
        }
        $serverAvailable = $this->serverUserManagment->getServersFromUser($user);
        if (!in_array($server, $serverAvailable)) {
            return new JsonResponse(['error' => true, 'reason' => 'Server not allowed for user']);
        }
        $room = $this->publicConferenceService->createNewRoomFromName(md5(uniqid()), $server);
        $room
            ->setModerator($user)
            ->setPublic(true)
            ->setTotalOpenRooms(true)
            ->setIsFastConference(true);
        $this->entityManager->persist($room);
        $this->entityManager->flush();
        $phone = [];
        try {
            if ($server->getJigasiNumberUrl()) {
                $nubers = json_decode($server->getJigasiNumberUrl(), true);
                $phone['numbers'] = $nubers;
                $phone['dialIn'] = $room->getCallerRoom()->getCallerId();
            }

        } catch (\Exception $exception) {
            $this->logger->error($exception->getMessage());
        }

        return new JsonResponse(
            [
                'url' => $this->createHttpsUrl->createHttpsUrl($this->generateUrl('own_room_startPage', ['uid' => $room->getUid()])),
                'title' => $room->getName(),
                'id' => $room->getId(),
                'phone' => $phone
            ]

        );
    }
}
