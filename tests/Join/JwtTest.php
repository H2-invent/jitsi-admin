<?php

namespace App\Tests\Join;

use App\Entity\PredefinedLobbyMessages;
use App\Entity\RoomsUser;
use App\Entity\User;
use App\Repository\PredefinedLobbyMessagesRepository;
use App\Repository\RoomsRepository;
use App\Service\RoomService;
use App\UtilsHelper;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class JwtTest extends KernelTestCase
{
    public function testJwtModeratorNOJwtOptions(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
                'lobby' => [
                    'chatMessages' => $this->expectedLobbyChatMessages(),
                ],
            ],
            'moderator' => true,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, true, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, true, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtServerhasNoAppId(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $server->setAppId(null);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true);
        $res = null;
        $this->assertEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, true, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, true, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }


    public function testJwtModeratorWithJwtOptions(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
                'lobby' => [
                    'chatMessages' => $this->expectedLobbyChatMessages(),
                ],
            ],
            'moderator' => true,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, true, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, true, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }

    public function testJwtNoModeratorWithJwtOptions(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $room->setDissallowPrivateMessage(false);
        $room->setDissallowScreenshareGlobal(false);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ]
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }

    public function testJwtNoModeratorWithJwtOptionsNoAllowScreenshare(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => false,
                    'private-message' => false,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ]
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }

    public function testJwtModeratorWithJwtOptionsNoAllowScreenshare(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
                'lobby' => [
                    'chatMessages' => $this->expectedLobbyChatMessages(),
                ],
            ],
            'moderator' => true,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, true, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, true, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithUserRoomMOderator(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setModerator(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
                'lobby' => [
                    'chatMessages' => $this->expectedLobbyChatMessages(),
                ],
            ],
            'moderator' => true,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, true, null, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, true, null, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithScreenShare(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setShareDisplay(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => false,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ]
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, $testUser, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, $testUser, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithPrivateMessage(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setPrivateMessage(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => false,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ]
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, $testUser, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, $testUser, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithPrivateMessageandScreenShare(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setPrivateMessage(true);
        $userRoom->setShareDisplay(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ]
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, $testUser, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, $testUser, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithPrivateMessageandScreenShareMOderateinContext(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $server->setJwtModeratorPosition(1);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setPrivateMessage(true);
        $userRoom->setShareDisplay(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'moderator' => false,
                    'lobbyModerator' => false,
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room' => [
                    'name' => 'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
            ],
            'theme' => [
                'colorScheme' => 'light',
            ],

        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, $testUser, 'Test User');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, $testUser, 'Test User');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }
    public function testJwtModeratorWithJwtOptionsNoAllowScreensharewithPrivateMessageandScreenShareMOderateinContextWithAvatar(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $server->setJwtModeratorPosition(1);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setPrivateMessage(true);
        $userRoom->setShareDisplay(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);
        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser, 'https://image.de');
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'moderator' => false,
                    'lobbyModerator' => false,
                    'avatar' => 'https://image.de',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room'=>[
                    'name'=>'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
            ],
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
        $url = $jwtService->createUrl('a', $room, false, $testUser, 'Test User', 'https://image.de');
        $this->assertEquals('jitsi-meet://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
        $url = $jwtService->createUrl('b', $room, false, $testUser, 'Test User', 'https://image.de');
        $this->assertEquals('https://' . $server->getUrl() . '/' . $room->getUid() . '?jwt=' . JWT::encode($payload, $server->getAppSecret(),'HS256') . '#config.subject=%22' . UtilsHelper::slugify($room->getName()) . '%22', $url);
    }

    public function testLobbyModeratorTrueWhenUserIsRoomModerator(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $roomModerator = $room->getModerator();

        $token = $jwtService->generateJwt($room, $roomModerator, 'Test User');
        $decoded = JWT::decode($token, new Key($server->getAppSecret(), 'HS256'));

        $this->assertTrue($decoded->lobbyModerator);
        $this->assertTrue($decoded->moderator);
    }

    public function testLobbyModeratorTrueWhenRoomsUserLobbyModeratorFlagIsSet(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setLobbyModerator(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);

        $token = $jwtService->generateJwt($room, $testUser, 'Test User');
        $decoded = JWT::decode($token, new Key($server->getAppSecret(), 'HS256'));

        $this->assertTrue($decoded->lobbyModerator);
        $this->assertFalse($decoded->moderator);
    }

    public function testLobbyModeratorInContextWhenJwtModeratorPositionIsOne(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(true);
        $server->setJwtModeratorPosition(1);
        $room->setDissallowScreenshareGlobal(true);
        $room->setDissallowPrivateMessage(true);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setPrivateMessage(true);
        $userRoom->setShareDisplay(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);

        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser, lobbyModerator: true);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'moderator' => false,
                    'lobbyModerator' => true,
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => false,
                        'groupId' => null,
                    ],
                ],
                'features' => [
                    'screen-sharing' => true,
                    'private-message' => true,
                ],
                'room' => [
                    'name' => 'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
                'lobby' => [
                    'chatMessages' => $this->expectedLobbyChatMessages(),
                ],
            ],
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
    }

    public function testJwtHotStandbyEnabledUserWithGroupId(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $testUser = new User();
        $testUser->setUid('t35Ti2E4S');
        $testUser->setHotstandbyEnabled(true);

        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, $testUser);
        $res = [
            'aud' => 'jitsi_admin',
            'iss' => $server->getAppId(),
            'sub' => $server->getUrl(),
            'room' => $room->getUid(),
            'context' => [
                'user' => [
                    'name' => 'Test User',
                    'language' => 'de',
                    'timezone' => 'Europe/Berlin',
                    'hotstandby' => [
                        'isEnabled' => true,
                        'groupId' => 't35Ti2E4S',
                    ],
                ],
                'room' => [
                    'name' => 'TestMeeting: 0',
                    'isE2EEEnabled' => false,
                ],
            ],
            'moderator' => false,
            'lobbyModerator' => false,
            'theme' => [
                'colorScheme' => 'light',
            ],
        ];
        $this->assertPayloadEquals($res, $payload);
    }

    public function testLobbyModeratorDerivedInContextWhenJwtModeratorPositionIsOne(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);
        $server->setJwtModeratorPosition(1);
        $userRoom = new RoomsUser();
        $userRoom->setRoom($room);
        $userRoom->setLobbyModerator(true);
        $testUser = new User();
        $testUser->addRoomsAttributes($userRoom);

        $token = $jwtService->generateJwt($room, $testUser, 'Test User');
        $decoded = JWT::decode($token, new Key($server->getAppSecret(), 'HS256'));

        $this->assertTrue($decoded->context->user->lobbyModerator);
        $this->assertFalse($decoded->context->user->moderator);
        $this->assertFalse(property_exists($decoded, 'lobbyModerator'));
    }

    public function testLobbyModeratorOmittedWhenNoModeratorIsTrue(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);

        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, true, null, null, noModerator: true, lobbyModerator: true);

        $this->assertArrayNotHasKey('moderator', $payload);
        $this->assertArrayNotHasKey('lobbyModerator', $payload);
        $this->assertArrayNotHasKey('lobby', $payload['context']);
    }

    public function testLobbyChatMessagesAreAddedForLobbyModerator(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);

        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false, null, null, lobbyModerator: true);

        $messages = $payload['context']['lobby']['chatMessages'];
        $this->assertNotEmpty($messages);
        $this->assertSame($this->expectedLobbyChatMessages(), $messages);
    }

    public function testLobbyChatMessagesAreNotAddedForParticipant(): void
    {
        $kernel = self::bootKernel();

        $this->assertSame('test', $kernel->getEnvironment());
        $jwtService = $this->getContainer()->get(RoomService::class);
        $roomRepo = $this->getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => 'TestMeeting: 0']);
        $server = $room->getServer();
        $server->setFeatureEnableByJWT(false);

        $payload = $jwtService->genereateJwtPayload('Test User', $room, $server, false);

        $this->assertArrayNotHasKey('lobby', $payload['context']);
    }

    /**
     * @return array<int, array{id: int|null, text: string|null}>
     */
    private function expectedLobbyChatMessages(): array
    {
        $messages = $this->getContainer()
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
}
