<?php

namespace App\Tests;

use App\Entity\PredefinedLobbyMessages;
use App\Entity\Rooms;
use App\Entity\RoomsUser;
use App\Entity\Server;
use App\Repository\PredefinedLobbyMessagesRepository;
use App\Service\RoomService;
use Composer\Console\Application;
use PhpCsFixer\Console\Output\Progress\NullOutput;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Cache\CacheInterface;


class RoomServiceJWTTest extends KernelTestCase
{


    private CacheInterface $cache;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->cache = self::getContainer()->get('cache.app');
    }

    protected function tearDown(): void
    {
        // Cache leeren, um sicherzustellen, dass kein Caching zwischen Tests auftritt
        if ($this->cache instanceof ResetInterface) {
            $this->cache->reset();
        } elseif (method_exists($this->cache, 'clear')) {
            $this->cache->clear();
        }

        parent::tearDown();
    }
    public function testGenerateJwtPayloadWithValidKey()
    {
        $paramterBag = self::getContainer()->get(ParameterBagInterface::class);
        $validEncryptionKEy = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'public.pem');
        $mockResponses = [
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            ),
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            )
        ];
        $validPrivateKey = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'private.key');
        $httpClient = new MockHttpClient($mockResponses, 'http://etherpadurl.com');

        $roomService = self::getContainer()->get(RoomService::class);
        $roomService->setHttpClient($httpClient);
        $server = new Server();
        $server->setLiveKitServer(true)
            ->setUrl('testLivekit.de')
            ->setAppId('testID')
            ->setAppSecret('testSecrettestSecrettestSecrettestSecret');
        $rooms = new Rooms();
        $rooms->setServer($server);
        $rooms->setName('testRoom');
        $rooms->setUid('testUid')
            ->setUidReal('uidReal');
        $encryptedSecret = $roomService->generateEncryptedSecret($rooms->getServer());
        $encryptedSecret = urldecode($encryptedSecret);

        $decryptedSecret = '';
        openssl_private_decrypt(base64_decode($encryptedSecret), $decryptedSecret, $validPrivateKey);

        self::assertEquals(
            'testSecrettestSecrettestSecrettestSecret',
            $decryptedSecret
        );
        $payload = $roomService->genereateJwtPayload('Testuser', $rooms, $server, true);
        $this->assertPayloadEquals(
            [
                'aud' => 'jitsi_admin',
                'iss' => 'testID',
                'sub' => 'testLivekit.de',
                'room' => 'testuid@localhost:8000',
                'context' =>
                    [
                        'user' =>
                            array(
                                'name' => 'Testuser',
                                'privacyPolicy' => $this->expectedPrivacyPolicy(),
                                'identity' => $payload['context']['user']['identity'],
                                'language' => 'de',
                                'timezone' => 'Europe/Berlin',
                                'hotstandby' => $this->getHotStandbySettings(),
                            ),
                        'room'=>[
                            'name'=>'testRoom',
                            'isE2EEEnabled' => false,
                        ],
                        'lobby' => [
                            'chatMessages' => $this->expectedLobbyChatMessages(),
                        ],
                    ],
                'livekit' =>
                    [
                        'host' => 'testLivekit.de',
                        'key' => 'testID',
                    ],
                'moderator' => true,
                'lobbyModerator' => false,
                'backgroundImages'=>[

                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/27779028/pexels-photo-27779028/free-photo-of-landschaft-natur-himmel-wasser.jpeg'

                    ],
                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/417173/pexels-photo-417173.jpeg'

                    ],
                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/1450353/pexels-photo-1450353.jpeg'

                    ]
                ],
                'theme' => [
                    'colorScheme' => 'light',
                ],

            ],
            $payload
        );

    }
    public function testGenerateJwtPayloadWithValidKeyandBackgrouImage()
    {
        $paramterBag = self::getContainer()->get(ParameterBagInterface::class);
        $validEncryptionKEy = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'public.pem');
        $mockResponses = [
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            ),
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            )
        ];
        $validPrivateKey = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'private.key');
        $httpClient = new MockHttpClient($mockResponses, 'http://etherpadurl.com');

        $roomService = self::getContainer()->get(RoomService::class);
        $roomService->setHttpClient($httpClient);
        $server = new Server();
        $server->setLiveKitServer(true)
            ->setUrl('testLivekit.de')
            ->setAppId('testID')
            ->setAppSecret('testSecrettestSecrettestSecrettestSecret');
        $server->setLivekitBackgroundImages(
            "[
    {
      \"description\":\"Im Land\",
      \"url\": \"https://testland.de\" 
    },
{
    \"description\":\"In den Bergen\",
      \"url\": \"https://testberge.de\" 
    },
{
    \"description\":\"In der Karibik\",
      \"url\":   \"https://testkaribik.de\" 
    }
]"
        );
        $rooms = new Rooms();
        $rooms->setServer($server);
        $rooms->setName('testRoom');
        $rooms->setUid('testUid')
            ->setUidReal('uidReal');
        $encryptedSecret = $roomService->generateEncryptedSecret($rooms->getServer());
        $encryptedSecret = urldecode($encryptedSecret);

        $decryptedSecret = '';
        openssl_private_decrypt(base64_decode($encryptedSecret), $decryptedSecret, $validPrivateKey);

        self::assertEquals(
            'testSecrettestSecrettestSecrettestSecret',
            $decryptedSecret
        );
        $payload = $roomService->genereateJwtPayload('Testuser', $rooms, $server, true);
        $this->assertPayloadEquals(
            [
                'aud' => 'jitsi_admin',
                'iss' => 'testID',
                'sub' => 'testLivekit.de',
                'room' => 'testuid@localhost:8000',
                'backgroundImages'=>[
                    [
                        'description'=>'Im Land',
                        'url'=>'https://testland.de'
                    ],
                    [
                        'description'=>'In den Bergen',
                        'url'=>'https://testberge.de'
                    ],
                    [
                        'description'=>'In der Karibik',
                        'url'=>'https://testkaribik.de'
                    ]
                ],
                'context' =>
                    [
                        'user' =>
                            array(
                                'identity' => $payload['context']['user']['identity'],
                                'name' => 'Testuser',
                                'privacyPolicy' => $this->expectedPrivacyPolicy(),
                                'language' => 'de',
                                'timezone' => 'Europe/Berlin',
                                'hotstandby' => $this->getHotStandbySettings(),
                            ),
                        'room'=>[
                            'name'=>'testRoom',
                            'isE2EEEnabled' => false,
                        ],
                        'lobby' => [
                            'chatMessages' => $this->expectedLobbyChatMessages(),
                        ],
                    ],
                'livekit' =>
                    [
                        'host' => 'testLivekit.de',
                        'key' => 'testID',
                    ],
                'moderator' => true,
                'lobbyModerator' => false,
                'theme' => [
                    'colorScheme' => 'light',
                ],
            ],
            $payload
        );

    }

    public function testGenerateJwtPayloadWithValidKeyandInvalidBackgrouImage()
    {
        $paramterBag = self::getContainer()->get(ParameterBagInterface::class);
        $validEncryptionKEy = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'public.pem');
        $mockResponses = [
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            ),
            new MockResponse(
                $validEncryptionKEy,
                [
                    'http_code' => 200,
                ]
            )
        ];
        $validPrivateKey = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'private.key');
        $httpClient = new MockHttpClient($mockResponses, 'http://etherpadurl.com');

        $roomService = self::getContainer()->get(RoomService::class);
        $roomService->setHttpClient($httpClient);
        $server = new Server();
        $server->setLiveKitServer(true)
            ->setUrl('testLivekit.de')
            ->setAppId('testID')
            ->setAppSecret('testSecrettestSecrettestSecrettestSecret');
        $server->setLivekitBackgroundImages(
            "[
   invalidJsonIshere
]"
        );
        $rooms = new Rooms();
        $rooms->setServer($server);
        $rooms->setName('testRoom');
        $rooms->setUid('testUid')
            ->setUidReal('uidReal');
        $encryptedSecret = $roomService->generateEncryptedSecret($rooms->getServer());
        $encryptedSecret = urldecode($encryptedSecret);

        $decryptedSecret = '';
        openssl_private_decrypt(base64_decode($encryptedSecret), $decryptedSecret, $validPrivateKey);

        self::assertEquals(
            'testSecrettestSecrettestSecrettestSecret',
            $decryptedSecret
        );
        $payload = $roomService->genereateJwtPayload('Testuser', $rooms, $server, true);
        $this->assertPayloadEquals(
            [
                'aud' => 'jitsi_admin',
                'iss' => 'testID',
                'sub' => 'testLivekit.de',
                'room' => 'testuid@localhost:8000',
                'context' =>
                    [
                        'user' =>
                            array(
                                'name' => 'Testuser',

                                'identity' => $payload['context']['user']['identity'],

                                'privacyPolicy' => $this->expectedPrivacyPolicy(),

                                'language' => 'de',
                                'timezone' => 'Europe/Berlin',
                                'hotstandby' => $this->getHotStandbySettings(),
                            ),
                        'room'=>[
                            'name'=>'testRoom',
                            'isE2EEEnabled' => false,
                        ],
                        'lobby' => [
                            'chatMessages' => $this->expectedLobbyChatMessages(),
                        ],
                    ],
                'livekit' =>
                    [
                        'host' => 'testLivekit.de',
                        'key' => 'testID',
                    ],
                'moderator' => true,
                'lobbyModerator' => false,
                'theme' => [
                    'colorScheme' => 'light',
                ],
            ],
            $payload
        );

    }


    public
    function testGenerateJwtPayloadWithInvalidKey()
    {
        $invalidEncryptionKEy = '-----BEGIN RSA PUBLIC KEY-----
invalidKey
-----END RSA PUBLIC KEY-----';
        $mockResponse = new MockResponse(
            $invalidEncryptionKEy,
            [
                'http_code' => 200,
            ]
        );
        $paramterBag = self::getContainer()->get(ParameterBagInterface::class);

        $validPrivateKey = file_get_contents($paramterBag->get('kernel.project_dir') . DIRECTORY_SEPARATOR . 'testJwt' . DIRECTORY_SEPARATOR . 'd1c8dfc1830cc0985d98acb9c6606ccb191ffdeb5c2be295c446dcea80391620.key');


        $httpClient = new MockHttpClient($mockResponse, 'http://etherpadurl.com');

        $roomService = self::getContainer()->get(RoomService::class);
        $roomService->setHttpClient($httpClient);
        $server = new Server();
        $server->setLiveKitServer(true)
            ->setUrl('testLivekit.de')
            ->setAppId('testID')
            ->setAppSecret('testSecrettestSecrettestSecrettestSecret');
        $rooms = new Rooms();
        $rooms->setServer($server);
        $rooms->setName('testRoom');
        $rooms->setUid('testUid')
            ->setUidReal('uidReal');
        $payload = $roomService->genereateJwtPayload('Testuser', $rooms, $server, true, null, null);
        // Arrange

        $this->assertPayloadEquals(
            [
                'aud' => 'jitsi_admin',
                'iss' => 'testID',
                'sub' => 'testLivekit.de',
                'room' => 'testuid@localhost:8000',
                'context' =>
                    [
                        'user' =>
                            array(
                                'name' => 'Testuser',
                                'privacyPolicy' => $this->expectedPrivacyPolicy(),
                                'identity' => $payload['context']['user']['identity'],
                                'language' => 'de',
                                'timezone' => 'Europe/Berlin',
                                'hotstandby' => $this->getHotStandbySettings(),
                            ),
                        'room'=>[
                            'name'=>'testRoom',
                            'isE2EEEnabled' => false,
                        ],
                        'lobby' => [
                            'chatMessages' => $this->expectedLobbyChatMessages(),
                        ],
                    ],
                'livekit' =>
                    [
                        "error" => 'Invalid Foreign encryption key'
                    ],
                'moderator' => true,
                'lobbyModerator' => false,

                'backgroundImages'=>[

                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/27779028/pexels-photo-27779028/free-photo-of-landschaft-natur-himmel-wasser.jpeg'

                    ],
                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/417173/pexels-photo-417173.jpeg'

                    ],
                    [
                        'description'=>'',
                        'url' => 'https://images.pexels.com/photos/1450353/pexels-photo-1450353.jpeg'

                    ]

                ],
                'theme' => [
                    'colorScheme' => 'light',
                ],

            ],
            $payload
        );
    }

    public function testGenerateJwtReturnsEmptyStringWhenServerHasNoAppId(): void
    {
        $roomService = self::getContainer()->get(RoomService::class);

        $server = new Server();
        $server->setUrl('meet.jit.si')
            ->setServerName('Server without JWT credentials')
            ->setAppId(null)
            ->setAppSecret(null);

        $room = new Rooms();
        $room->setServer($server);
        $room->setName('testRoom');
        $room->setUid('testUid')->setUidReal('uidReal');

        self::assertSame('', $roomService->generateJwt($room, null, 'Testuser'));
    }

    public function testGenerateJwtReturnsEmptyStringForLiveKitServerWithoutAppId(): void
    {
        $roomService = self::getContainer()->get(RoomService::class);

        $server = new Server();
        $server->setUrl('livekit.test')
            ->setServerName('LiveKit without JWT credentials')
            ->setLiveKitServer(true)
            ->setAppId(null)
            ->setAppSecret(null);

        $room = new Rooms();
        $room->setServer($server);
        $room->setName('testRoom');
        $room->setUid('testUid')->setUidReal('uidReal');

        self::assertSame('', $roomService->generateJwt($room, null, 'Testuser'));
    }

    public function testLiveKitPayloadOmitsNameForAnonymousParticipant(): void
    {
        $server = $this->createLiveKitServer();
        $room = $this->createRoomForServer($server);

        $payload = self::getContainer()->get(RoomService::class)
            ->genereateJwtPayload(null, $room, $server, false);

        self::assertIsArray($payload);
        self::assertArrayNotHasKey('name', $payload['context']['user']);
        self::assertSame($this->expectedPrivacyPolicy(), $payload['context']['user']['privacyPolicy']);
    }

    public function testLiveKitPayloadKeepsNameOfKnownParticipantAndAddsPrivacyPolicy(): void
    {
        $server = $this->createLiveKitServer();
        $room = $this->createRoomForServer($server);

        $payload = self::getContainer()->get(RoomService::class)
            ->genereateJwtPayload('Testuser', $room, $server, false);

        self::assertIsArray($payload);
        self::assertSame('Testuser', $payload['context']['user']['name']);
        self::assertSame($this->expectedPrivacyPolicy(), $payload['context']['user']['privacyPolicy']);
    }

    private function createLiveKitServer(): Server
    {
        $server = new Server();
        $server->setLiveKitServer(true)
            ->setUrl('testLivekit.de')
            ->setServerName('LiveKit Test')
            ->setSlug('livekitTest')
            ->setAppId('testID')
            ->setAppSecret('testSecrettestSecrettestSecrettestSecret')
            ->setJwtModeratorPosition(0);

        // Avoid a real HTTP fetch of the middleware public key.
        $publicKey = file_get_contents(
            self::getContainer()->getParameter('kernel.project_dir') . '/testJwt/public.pem'
        );
        $cache = self::getContainer()->get('cache.app');
        $cacheItem = $cache->getItem('livekit_public_key_' . $server->getId());
        $cacheItem->set($publicKey);
        $cacheItem->expiresAfter(3600);
        $cache->save($cacheItem);

        return $server;
    }

    private function createRoomForServer(Server $server): Rooms
    {
        $room = new Rooms();
        $room->setServer($server);
        $room->setName('testRoom');
        $room->setUid('testUid')->setUidReal('uidReal');

        return $room;
    }

    private function expectedPrivacyPolicy(): string
    {
        return (string) self::getContainer()->getParameter('dataPrivacy');
    }

    private function assertPayloadEquals(array $expected, array $actual): void
    {
        self::assertArrayHasKey('iat', $actual);
        self::assertArrayHasKey('exp', $actual);
        self::assertSame(
            (int) self::getContainer()->getParameter('JWT_LIFETIME_IN_SEC'),
            $actual['exp'] - $actual['iat']
        );

        unset($actual['iat'], $actual['exp']);

        self::assertEqualsCanonicalizing(
            ['primaryColor', 'primaryTextColor', 'secondaryColor', 'secondaryTextColor', 'colorButton', 'colorButtonText', 'colorButtonHover', 'colorButtonActive'],
            array_keys($actual['theme']['colors'])
        );
        unset($actual['theme']['colors']);

        self::assertEquals($expected, $actual);
    }

    /**
     * @return array<int, array{id: int|null, text: string|null}>
     */
    private function expectedLobbyChatMessages(): array
    {
        $messages = self::getContainer()
            ->get(PredefinedLobbyMessagesRepository::class)
            ->findActiveOrderedByPriority();

        return array_map(
            static fn (PredefinedLobbyMessages $message): array => [
                'id' => $message->getId(),
                'text' => $message->getText(),
            ],
            $messages
        );
    }

    /**
     * @return array{isEnabled: bool, groupId: string|null}
     */
    private function getHotStandbySettings(): array
    {
        return [
            'isEnabled' => false,
            'groupId' => null,
        ];
    }
}
