<?php

/**
 * Created by PhpStorm.
 * User: andreas.holzmann
 * Date: 06.06.2020
 * Time: 19:01
 */

namespace App\Service;

use App\Entity\PredefinedLobbyMessages;
use App\Entity\Rooms;
use App\Entity\RoomsUser;
use App\Entity\Server;
use App\Entity\User;
use App\Exceptions\InvalidSSLKeyExeption;
use App\Repository\PredefinedLobbyMessagesRepository;
use App\Service\Theme\ThemeService;
use App\UtilsHelper;
use Firebase\JWT\JWT;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\String\ByteString;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Vich\UploaderBundle\Templating\Helper\UploaderHelper;

/**
 * Class RoomService
 * @package App\Service
 */
class RoomService
{

    private const int DEFAULT_JWT_LIFETIME_IN_SEC = 3600;

    private const int MAX_LOBBY_CHAT_MESSAGES = 20;

    private readonly string $identity;

    public function __construct(
        private readonly UploaderHelper           $uploaderHelper,
        private readonly LoggerInterface          $logger,
        private readonly ParameterBagInterface    $parameterBag,
        private readonly CacheInterface           $cache,
        private HttpClientInterface               $httpClient,
        private readonly SluggerInterface         $slugger,
        private readonly UserPreferenceProvider   $userPreferences,
        private readonly LivekitRoomNameGenerator $livekitRoomNameGenerator,
        private readonly ThemeService             $themeService,
        private readonly ClockInterface           $clock,
        private readonly PredefinedLobbyMessagesRepository $predefinedLobbyMessagesRepository
    ) {
        $this->identity = time() . '_' . ByteString::fromRandom(8);
    }

    public function setHttpClient(HttpClientInterface $httpClient): self
    {
        $this->httpClient = $httpClient;
        return $this;
    }

    /**
     * Creates the JWT Token to send to the Information of the User to the jitsi-Meet Server
     * @author Emanuel Holzmann
     * @de
     */
    public function join(Rooms $room, ?User $user, string $type, ?string $userName): string
    {
        $roomUser = $this->findUserRoomAttributeForRoomAndUser($user, $room);

        $moderator = false;
        if (($user !== null && $room->getModerator() === $user) || $roomUser->getModerator()) {
            $moderator = true;
        }

        $avatar = null;
        if ($user && $user->getProfilePicture()) {
            $avatar = $this->uploaderHelper->asset($user->getProfilePicture(), 'documentFile');
        }

        return $this->createUrl($type, $room, $moderator, $user, $userName, $avatar);
    }

    /**
     * Creates the JWT Token to send to the Information of the User to the jitsi-Meet Server
     * @author Emanuel Holzmann
     * @de
     */
    public function joinUrl(string $type, Rooms $room, ?string $name, bool $isModerator): string
    {
        return $this->createUrl($type, $room, $isModerator, null, $name);
    }

    public function createUrl(
        string  $type,
        Rooms   $room,
        bool    $isModerator,
        ?User   $user,
        ?string $userName,
        ?string $avatar = null
    ): string {
        if ($type === 'a') {
            $protocol = 'jitsi-meet://';
        } else {
            $protocol = 'https://';
        }
        $roomUser         = $this->findUserRoomAttributeForRoomAndUser($user, $room);
        $serverUrl        = $room->getServer()->getUrl();
        $serverUrl        = str_replace(['https://', 'http://'], '', $serverUrl);
        $jitsi_server_url = $protocol . $serverUrl;
        $roomName         = $this->getRoomName($room);
        $url              = $jitsi_server_url . '/' . $roomName;

        if ($room->getServer()->getAppId() && $room->getServer()->getAppSecret()) {
            $token = $this->generateJwt($room, $user, $userName, $isModerator, $avatar);
            $url   = $url . '?jwt=' . $token;
        }

        return $url . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22';
    }

    public function generateJwt(
        Rooms            $room,
        ?User            $user,
        ?string          $userName,
        bool             $moderatorExplizit = false,
        ?string          $avatarUrl = null,
        bool|string      $noModerator = false,
        bool|string|null $skipLobby = false,
        bool|string|null $enableMic = null,
        bool|string|null $enableCamera = null
    ): string {
        $roomUser = $this->findUserRoomAttributeForRoomAndUser($user, $room);

        $moderator = false;
        if (($user !== null && $room->getModerator() === $user) || $roomUser->getModerator()) {
            $moderator = true;
        }

        if ($moderatorExplizit === true) {
            $moderator = true;
        }

        $lobbyModerator = false;
        if (($user !== null && $room->getModerator() === $user) || $roomUser->getLobbyModerator()) {
            $lobbyModerator = true;
        }

        $avatar = null;
        if ($user && $user->getProfilePicture()) {
            $avatar = $this->uploaderHelper->asset($user->getProfilePicture(), 'documentFile');
        }

        if ($avatarUrl) {
            $avatar = $avatarUrl;
        }

        $payload = $this->genereateJwtPayload(
            $userName,
            $room,
            $room->getServer(),
            $moderator,
            $user,
            $avatar,
            $noModerator,
            $skipLobby,
            $enableMic,
            $enableCamera,
            $lobbyModerator
        );
        if ($payload === null) {
            // The server has no JWT credentials configured (e.g. an open Jitsi
            // server or a LiveKit server that authenticates through the middleware).
            // There is nothing to sign, so return an empty token instead of passing
            // null to JWT::encode().
            return '';
        }

        return JWT::encode($payload, $room->getServer()->getAppSecret(), 'HS256');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function genereateJwtPayload(
        ?string          $userName,
        Rooms            $room,
        Server           $server,
        bool             $moderator,
        ?User            $user = null,
        ?string          $avatar = null,
        bool|string      $noModerator = false,
        bool|string|null $skipLobby = false,
        bool|string|null $enableMic = null,
        bool|string|null $enableCamera = null,
        bool             $lobbyModerator = false
    ): ?array {
        $roomUser = $this->findUserRoomAttributeForRoomAndUser($user, $room);
        if (!$server->getAppId()) {
            return null;
        }
        $roomName = $this->getRoomName($room);

        $issuedAt = $this->clock->now()->getTimestamp();
        $jwtLifetime = (int) $this->parameterBag->get('JWT_LIFETIME_IN_SEC');
        if ($jwtLifetime <= 0) {
            $this->logger->warning(
                'JWT_LIFETIME_IN_SEC must be a positive integer. Using the default of '
                . self::DEFAULT_JWT_LIFETIME_IN_SEC . ' seconds.',
                ['JWT_LIFETIME_IN_SEC' => $jwtLifetime]
            );
            $jwtLifetime = self::DEFAULT_JWT_LIFETIME_IN_SEC;
        }

        $payload = [
            "aud"     => "jitsi_admin",
            "iss"     => $room->getServer()->getAppId(),
            "sub"     => $room->getServer()->getUrl(),
            "iat"     => $issuedAt,
            "exp"     => $issuedAt + $jwtLifetime,
            "room"    => $roomName,
            "context" => [
                'room' => [
                    'name'          => $room->getName(),
                    'isE2EEEnabled' => $server->isEnforceE2e() || $room->isE2EEEnabled(),
                ],
                'user' => [
                    'name' => $userName,

                ],
            ],
        ];

        if ($skipLobby === "true") {
            $payload['context']['user']['skipLobby'] = true;
        }

        if ($enableMic !== null) {
            $payload['settings']['isMicrophoneEnabled'] = $enableMic === 'true';
        } else {
            $themeMicrophoneEnabled = $this->themeService->getThemeProperty('isMicrophoneEnabled');
            if ($themeMicrophoneEnabled !== null) {
                $payload['settings']['isMicrophoneEnabled'] = filter_var($themeMicrophoneEnabled, FILTER_VALIDATE_BOOLEAN);
            }
        }

        if ($enableCamera !== null) {
            $payload['settings']['isCameraEnabled'] = $enableCamera === 'true';
        } else {
            $themeCameraEnabled = $this->themeService->getThemeProperty('isCameraEnabled');
            if ($themeCameraEnabled !== null) {
                $payload['settings']['isCameraEnabled'] = filter_var($themeCameraEnabled, FILTER_VALIDATE_BOOLEAN);
            }
        }

        if ($userName === null && $server->isLiveKitServer()) {
            // The name is only transmitted when it was set by a logged-in user.
            // Anonymous participants are asked for name and company by the LiveKit
            // middleware, which shows its form when the claim is absent.
            unset($payload['context']['user']['name']);
        }

        if ($server->getJigasiNumberUrl()) {
            try {
                $dialInNumbers                                   = json_decode($server->getJigasiNumberUrl(), true);
                $payload['context']['room']['dialIn']['numbers'] = $dialInNumbers['numbers'];
                $payload['context']['room']['dialIn']['pin']     = $room->getCallerRoom()->getCallerId();
            } catch (\Exception $exception) {
                $this->logger->error($exception->getMessage());
            }
        }

        if ($server->isLiveKitServer()) {
            try {
                $encSecret = $this->generateEncryptedSecret($server);
                if ($encSecret) {
                    $payload['livekit'] = [
                        "host" => $server->getUrl(),
                        "key"  => $server->getAppId(),
                    ];
                }
            } catch (InvalidSSLKeyExeption) {
                $this->logger->error('Invalid livekit public key', ['server' => $server->getUrl()]);
                $payload['livekit'] = [
                    "error" => 'Invalid Foreign encryption key',
                ];
            }
            if ($server->getLivekitBackgroundImages()) {
                try {
                    $backgroundImages = json_decode($server->getLivekitBackgroundImages(), true);
                    if ($backgroundImages) {
                        $payload['backgroundImages'] = $backgroundImages;
                    }
                } catch (\Exception) {
                    $this->logger->error('Invalid JSON in background images');
                }
            }
            // The middleware shows this link next to its own name/company form.
            $privacyPolicyUrl = $this->themeService->getApplicationProperties('dataPrivacy');
            if (is_string($privacyPolicyUrl) && $privacyPolicyUrl !== '') {
                $payload['context']['user']['privacyPolicy'] = $privacyPolicyUrl;
            }
            $identityName = (string) $userName;
            $identity = 'meetling_' . $this->slugger->slug($identityName) . '_' . $this->identity;
            $payload['context']['user']['identity'] = $identity;
        }

        if (!$avatar) {
            $this->logger->debug('profile picure is added to the jwt');
            if ($roomUser->getUser() && $roomUser->getUser()->getProfilePicture()) {
                $avatar = $this->uploaderHelper->asset($roomUser->getUser()->getProfilePicture(), 'documentFile');
            }
        }

        if ($avatar) {
            $payload['context']['user']['avatar'] = $avatar;
            if ($room->getServer()->isLiveKitServer()) {
                $payload['context']['user']['avatarAway'] = 'https://www3.h2-invent.com/user_away.webp';
            }
        }

        if (!$noModerator) {
            if ($room->getServer()->getJwtModeratorPosition() == 0) {
                $this->logger->debug('We add moderator rights to the root claim');
                $payload['moderator']      = $moderator;
                $payload['lobbyModerator'] = $lobbyModerator;
            } elseif ($room->getServer()->getJwtModeratorPosition() == 1) {
                $payload['context']['user']['moderator']      = $moderator;
                $payload['context']['user']['lobbyModerator'] = $lobbyModerator;
            }
        }
        if (!$noModerator && ($moderator || $lobbyModerator)) {
            $payload['context']['lobby']['chatMessages'] = $this->getLobbyChatMessages();
        }

        $payload['context']['user']['language'] = $this->userPreferences->getLanguage();
        $payload['context']['user']['timezone'] = $this->userPreferences->getTimezone();

        if ($user && $this->themeService->getApplicationProperties('LAF_SHOW_HOTSTANDBY')) {
            $payload['context']['user']['hotstandby'] = [
                'isEnabled' => $user->isHotstandbyEnabled() ?? false,
                'groupId' => $user->getUid() ?? ($user->getId() !== null ? (string) $user->getId() : null),
            ];
        } else {
            $payload['context']['user']['hotstandby'] = [
                'isEnabled' => false,
                'groupId' => null,
            ];
        }

        $screen = [
            'screen-sharing'  => true,
            'private-message' => true,

        ];
        if ($room->getServer()->getFeatureEnableByJWT()) {
            $this->logger->debug('The features Enabled by JWT is enabled on the server and is set here');
            if ($room->getDissallowScreenshareGlobal()) {
                $screen['screen-sharing'] = false;
                if ($roomUser->getShareDisplay() || $moderator) {
                    $screen['screen-sharing'] = true;
                }
            }
            if ($room->getDissallowPrivateMessage()) {
                $screen['private-message'] = false;
                if ($roomUser->getPrivateMessage() || $moderator) {
                    $screen['private-message'] = true;
                }
            }
            $payload['context']['features'] = $screen;
        }

        $payload['theme'] = [
            'colorScheme' => $this->userPreferences->getColorScheme(),
            'colors' => [
                'primaryColor' => $this->themeService->getThemeProperty('primaryColor'),
                'primaryTextColor' => $this->themeService->getThemeProperty('primaryTextColor'),
                'secondaryColor' => $this->themeService->getThemeProperty('secondaryColor'),
                'secondaryTextColor' => $this->themeService->getThemeProperty('secondaryTextColor'),
                'colorButton' => $this->themeService->getThemeProperty('colorButton'),
                'colorButtonText' => $this->themeService->getThemeProperty('colorButtonText'),
                'colorButtonHover' => $this->themeService->getThemeProperty('colorButtonHover'),
                'colorButtonActive' => $this->themeService->getThemeProperty('colorButtonActive'),
        ]];

        return $payload;
    }

    /**
     * @return array<int, array{id: int|null, text: string|null}>
     */
    private function getLobbyChatMessages(): array
    {
        return array_map(
            static fn (PredefinedLobbyMessages $message): array => [
                'id' => $message->getId(),
                'text' => $message->getText(),
            ],
            $this->predefinedLobbyMessagesRepository->findActiveOrderedByPriority(self::MAX_LOBBY_CHAT_MESSAGES)
        );
    }

    public function generateEncryptedSecret(Server $server): ?string
    {
        if (!$server->isLiveKitServer()) {
            return null;
        }

        $encSecret = null;
        $this->logger->debug('Build JWT for Livekit Server', ['servername' => $server->getServerName()]);

        $cacheKey = 'livekit_public_key_' . $server->getId();
        /** @var string $livekitBaseUrl */
        $livekitBaseUrl = $this->parameterBag->get('LIVEKIT_BASE_URL');
        $url            = ($server->getLivekitMiddlewareUrl() ?: $livekitBaseUrl) . '/public.pem';

        // Fetch the public key from cache or download if not cached
        $publicKey = $this->cache->get($cacheKey, function (ItemInterface $item) use ($url) {
            // Set TTL for 1 hour
            $item->expiresAfter(60);

            // Fetch the public key for encryption
            $response = $this->httpClient->request('GET', $url);
            if ($response->getStatusCode() !== 200) {
                $this->logger->error('Invalid Responsecode to fetch public key for secret encryption', ['url' => $url]);
                throw new \Exception("Unable to fetch public key from URL: $url");
            }

            return $response->getContent();
        });

        $secret = $server->getAppSecret();
        if (!empty($publicKey)) {
            $this->logger->debug('Public Key fetched. the secret is ow encrypted', ['public key' => $publicKey]);
            try {
                @openssl_public_encrypt($secret, $encryptedSecret, $publicKey);
                if ($encryptedSecret === false || $encryptedSecret === null) {
                    $this->logger->error('Encryption Faild', ['error' => openssl_error_string()]);
                    throw new \Exception("Encryption of secret failed");
                }
                $encSecret = base64_encode($encryptedSecret);
            } catch (\Exception $exception) {
                $this->logger->error('There was an error encryptiong the secret', ['error' => $exception->getMessage()]);
                throw new InvalidSSLKeyExeption();
            }
        }

        return urlencode($encSecret);
    }

    public function findUserRoomAttributeForRoomAndUser(
        ?User  $user,
        ?Rooms $rooms
    ): RoomsUser {
        $roomUser = new RoomsUser();
        if (!$user || !$rooms) {
            return $roomUser;
        }

        $roomUser->setUser($user)->setRoom($rooms);
        foreach ($user->getRoomsAttributes() as $data) {
            if ($data->getRoom() === $rooms) {
                return $data;
            }
        }

        return $roomUser;
    }

    public function getRoomName(Rooms $room): string
    {
        if ($room->getServer()->isLiveKitServer()) {
            return $this->livekitRoomNameGenerator->getLiveKitName($room);
        }

        return $room->getUid();
    }
}
