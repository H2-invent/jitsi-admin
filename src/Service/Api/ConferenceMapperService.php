<?php

namespace App\Service\Api;

use App\Entity\CallerRoom;
use App\Entity\Rooms;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Livekit\SipTrunkGenerator;
use App\Service\RoomService;
use App\Service\Webhook\RoomStatusFrontendService;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ConferenceMapperService
{
    public function __construct(
        private readonly RoomStatusFrontendService $roomStatusFrontendService,
        private readonly RoomService               $roomService,
        private readonly UserRepository            $userRepository,
        private readonly ParameterBagInterface     $parameterBag,
        private HttpClientInterface                $httpClient,
        private readonly LoggerInterface           $logger,
        private readonly SipTrunkGenerator         $sipTrunkGenerator
    ) {
    }

    public function setHttpClient(HttpClientInterface $httpClient): void
    {
        $this->httpClient = $httpClient;
    }

    /**
     * @return array<string, mixed>
     */
    public function checkConference(?CallerRoom $callerRoom, ?string $apiKey, ?string $callerId): array
    {
        /** @var string $showNameInConference */
        $showNameInConference = $this->parameterBag->get('laf_showNameInConference');

        if (!$callerRoom) {
            return ['error' => true, 'reason' => 'ROOM_NOT_FOUND'];
        }
        if ($apiKey === null || $apiKey === '') {
            return ['error' => true, 'text' => 'AUTHORIZATION_FAILED'];
        }
        $room    = $callerRoom->getRoom();

        $started = $this->findRoomStatusFromOtherServer($room, $apiKey);
        if (!$started) {
            $started = $this->roomStatusFrontendService->isRoomCreated($room);

            // skip beyond "Bearer "
            $apiKey = substr($apiKey, 7);
            $server = $room->getServer();
            if (!$server) {
                return ['error' => true, 'text' => 'NO_SERVER_FOUND'];
            }

            if ($apiKey !== $server->getApiKey()) {
                return ['error' => true, 'text' => 'AUTHORIZATION_FAILED'];
            }
        }

        // Phone participants can not decrypt E2EE media, so no JWT or SIP trunk is handed out for such rooms.
        if ($room->isE2EEActive()) {
            $this->logger->info('SIP dial-in refused because E2EE is active for the room', ['room' => $room->getId(), 'callerId' => $callerId]);

            return ['error' => true, 'reason' => 'E2EE_ENABLED'];
        }

        if (!$started) {
            return [
                'state'  => 'WAITING',
                'reason' => 'NOT_STARTED'
            ];
        }
        $user = null;
        if ($callerId) {
            $user = $this->findNameFromCallerId(callerId: $callerId);
        }

        try {
            $res = [
                'state'        => 'STARTED',
                'jwt'          => $this->roomService->generateJwt($room, null, $user ? $user->getFormatedName($this->parameterBag->get('laf_showNameInConference')) : $callerId),
                'room_name'    => $room->getUid() . '@' . $room->getServer()->getJigasiProsodyDomain(),
                'display_name' => $user ? $user->getFormatedName($this->parameterBag->get('laf_showNameInConference')) : $callerId
            ];
        } catch (\Throwable $exception) {
            $this->logger->error(
                'Could not build the conference payload',
                [
                    'room'      => $room->getId(),
                    'callerId'  => $callerId,
                    'exception' => $exception->getMessage(),
                ]
            );

            return ['error' => true, 'text' => 'INTERNAL_ERROR'];
        }

        if ($room->getServer()->isLiveKitServer()) {
            try {
                $res['sip_trunk'] = $this->sipTrunkGenerator->createNewSIPNumber($room, $callerId);
            }catch (\Throwable $exception){
                $this->logger->error(
                    'Could not create the livekit sip trunk',
                    ['room' => $room->getId(), 'exception' => $exception->getMessage()]
                );
                $res['sip_trunk'] = 'error during fetching sip trunk from livekit';
            }
        }

        return $res;
    }

    public function findNameFromCallerId(string $callerId): ?User
    {
        $this->logger->debug('Caller id fetched to find user', ['callerid' => $callerId]);
        $user = $this->userRepository->findUsersByCallerId(callerId: $callerId);

        return $user;
    }

    public function findRoomStatusFromOtherServer(Rooms $room, string $token): bool
    {
        if ($room->getServer()?->getJitsiEventSyncUrl()) {
            $url      = $room->getServer()->getJitsiEventSyncUrl() . '/api/v1/event/sync/?room_uid=' . $room->getUid();
            try {
                $response = $this->httpClient->request(method: 'GET', url: $url, options: [
                    'headers' => [
                        'Authorization' => $token
                    ],
                    'timeout' => 5
                ]);
                $content  = $response->toArray();
            } catch (ExceptionInterface $exception) {
                // Fall back to the local room status, the api key is checked there.
                $this->logger->error('Event sync server is not available', ['url' => $url, 'exception' => $exception]);
                return false;
            }

            // Überprüfe den Status und gib entsprechend true oder false zurück
            if (isset($content['status'])) {
                if ($content['status'] === 'ROOM_STARTED') {
                    return true;
                }

                if ($content['status'] === 'ROOM_CLOSED') {
                    return false;
                }
            }
        }

        return false;
    }
}
