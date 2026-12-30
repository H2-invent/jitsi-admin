<?php

namespace App\Tests\ErrorHandling;

use App\Entity\Repeat;
use App\Entity\Rooms;
use App\Entity\User;
use App\Enums\RepeatTypeEnum;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use App\Service\CheckIPService;
use App\Service\Jigasi\JigasiService;
use App\Service\RepeaterService;
use App\Service\RoomService;
use App\Service\StartMeetingService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Regression tests for errors that ended in an HTTP 500 or were not reported at all in 1.7.7.
 */
class CriticalErrorHandlingTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testIsAllowedToEnterIsTrueForOpenRoomAndFalseForClosedRoom(): void
    {
        $service = self::getContainer()->get(StartMeetingService::class);
        $user    = $this->user('test@local2.de');

        self::assertTrue((bool)$service->isAllowedToEnter($this->room('This is a fixed room'), $user));
        self::assertFalse((bool)$service->isAllowedToEnter($this->room('Room Yesterday'), $user));
        self::assertNull($service->getAllowedToEnterString($this->room('This is a fixed room'), $user));
        self::assertNotNull($service->getAllowedToEnterString($this->room('Room Yesterday'), $user));
    }

    public function testJoinRoomWithUnknownTypeIsNotFound(): void
    {
        $this->client->loginUser($this->user('test@local.de'));
        $this->client->request('GET', '/room/join/x/' . $this->room('This is a fixed room')->getId());

        self::assertResponseStatusCodeSame(404);
    }

    public function testWaitingPageWorksForLiveKitGuestWithoutName(): void
    {
        $room = $this->room('Room with Start and no Participants list');
        $this->client->request('GET', '/mywaiting/waiting?' . http_build_query(['uid' => $this->makeFuture($room)->getUid(), 'type' => 'b']));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/mywaiting/check/', (string)$this->client->getResponse()->getContent());
    }

    public function testWaitingPageForUnknownRoomIsNotFound(): void
    {
        $this->client->request('GET', '/mywaiting/waiting?uid=unknown&type=b');

        self::assertResponseStatusCodeSame(404);
    }

    public function testVoteWithUnknownTimeDoesNotFail(): void
    {
        $this->client->request('POST', '/schedule/vote', ['user' => 1, 'time' => 99999999, 'type' => 0]);
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());

        $this->client->request('POST', '/schedule/vote');
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public function testVoteCsvIsNotAvailableForAnonymousUsers(): void
    {
        $this->client->request('GET', '/schedule/download/csv/' . $this->room('Termin finden: 0')->getId());

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('text/csv', (string)$this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testRecordingModalIsOnlyAvailableForModerator(): void
    {
        $room = $this->room('TestMeeting: 1');
        $this->client->loginUser($this->user('test@local2.de'));
        $this->client->request('GET', '/room/recordings/modal/' . $room->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser($room->getModerator());
        $this->client->request('GET', '/room/recordings/modal/' . $room->getId());
        self::assertResponseIsSuccessful();
    }

    /**
     * A server without api key must never be accessible by a request without Authorization header.
     */
    public function testApiRejectsRequestWithoutTokenForServerWithoutApiKey(): void
    {
        $room = $this->room('TestMeeting: 1');
        $room->getServer()->setApiKey(null);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $uid = $room->getUidReal();

        $this->client->request('POST', '/api/v1/user', ['uid' => $uid, 'email' => 'attacker@local.de']);
        self::assertTrue($this->json()['error']);
        $this->client->request('DELETE', '/api/v1/user', ['uid' => $uid, 'email' => 'test@local2.de']);
        self::assertTrue($this->json()['error']);
        $this->client->request('GET', '/api/v1/server/getRooms?minutes=10');
        self::assertTrue($this->json()['error']);
        $this->client->request('DELETE', '/api/v1/room', ['uid' => $uid]);
        self::assertTrue($this->json()['error']);
        self::assertNotNull($this->room('TestMeeting: 1')->getModerator());
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidApiRequests')]
    public function testInvalidApiRequestsReturnJsonError(string $method, string $url, array $parameters, bool $token): void
    {
        $server = $token ? ['HTTP_AUTHORIZATION' => 'Bearer TestApi'] : [];
        $this->client->request($method, $url, $parameters, [], $server);

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
        self::assertTrue($this->json()['error']);
    }

    public static function invalidApiRequests(): iterable
    {
        yield 'room info, unknown room' => ['GET', '/api/v1/info/unknown', [], false];
        yield 'add user, unknown room' => ['POST', '/api/v1/user', ['uid' => 'unknown', 'email' => 'a@local.de'], true];
        yield 'remove user, unknown room' => ['DELETE', '/api/v1/user', ['uid' => 'unknown', 'email' => 'a@local.de'], true];
        yield 'server info, unknown user' => ['GET', '/api/v1/serverInfo', ['email' => 'unknown@local.de'], false];
        yield 'create room without token' => ['POST', '/api/v1/room', ['email' => 'test@local.de', 'server' => 'x'], false];
        yield 'create room, invalid date' => ['POST', '/api/v1/room', ['email' => 'test@local.de', 'server' => 'meet.jit.si2', 'start' => 'no-date', 'duration' => 60, 'name' => 'x'], true];
        yield 'create room without duration' => ['POST', '/api/v1/room', ['email' => 'test@local.de', 'server' => 'meet.jit.si2', 'start' => '2030-01-01T10:00', 'name' => 'x'], true];
        yield 'conference mapper without token' => ['GET', '/api/v1/conferenceMapper', ['confid' => '12340', 'callerid' => '1'], false];
    }

    public function testUnreachableJigasiDoesNotBlockTheMeeting(): void
    {
        $room = $this->room('TestMeeting: 1');
        $room->getServer()->setJigasiApiUrl('https://jigasi.test/conferenceMapper');
        $service = self::getContainer()->get(JigasiService::class);
        $service->setClient(new MockHttpClient(new MockResponse('', ['error' => 'host unreachable'])));

        self::assertNull($service->pingJigasi($room));
    }

    public function testUnreachableLiveKitMiddlewareDoesNotBreakTheJwt(): void
    {
        $room = $this->room('TestMeeting: 1');
        $room->getServer()->setLiveKitServer(true)->setAppId('id')->setAppSecret('secretsecretsecretsecretsecretsecret');
        self::getContainer()->get(CacheInterface::class)->delete('livekit_public_key_' . $room->getServer()->getId());
        $service = self::getContainer()->get(RoomService::class);
        $service->setHttpClient(new MockHttpClient(new MockResponse('', ['error' => 'host unreachable'])));

        $payload = $service->genereateJwtPayload('Test', $room, $room->getServer(), false);
        self::assertArrayHasKey('error', $payload['livekit']);
    }

    public function testIpRangeWithSpacesAndIpv6(): void
    {
        $service = new CheckIPService(new NullLogger());

        self::assertTrue($service->isIPInRange('192.168.1.5', '10.0.0.0/8, 192.168.1.0/24'));
        self::assertTrue($service->isIPInRange('192.168.1.5', 'broken/8,192.168.1.0/24'));
        self::assertTrue($service->isIPInRange('2001:db8::5', '2001:db8::/32'));
        // 3230:: starts with the bytes 0x32 0x30, i.e. the IPv4 network 50.48.0.0/16
        self::assertFalse($service->isIPInRange('3230::1', '50.48.0.0/16'));
    }

    public function testSeriesIsKeptWhenTheRebuildFails(): void
    {
        $em      = self::getContainer()->get(EntityManagerInterface::class);
        $room    = $this->room('TestMeeting: 1');
        $service = self::getContainer()->get(RepeaterService::class);
        $repeat  = new Repeat()->setPrototyp($room)->setStartDate($room->getStart())->setRepeatType(RepeatTypeEnum::DAILY)
            ->setRepeaterDays(1)->setRepetation(3)->setUid('error-handling-test');
        $em->persist($repeat);
        $em->flush();
        $service->rebuildSeries($repeat);
        $id = $repeat->getId();
        self::assertSame(3, $em->getRepository(Rooms::class)->count(['repeater' => $id]));

        $repeat->setRepetation(100000);
        try {
            $service->rebuildSeries($repeat);
            self::fail('The rebuild must fail');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame(3, (int)$em->getConnection()->fetchOne('SELECT COUNT(*) FROM rooms WHERE repeater_id = ?', [$id]));
    }

    public function testAllMigrationsAreFoundByDoctrine(): void
    {
        foreach (glob(self::getContainer()->getParameter('kernel.project_dir') . '/src/Migrations/*.php') as $file) {
            self::assertStringContainsString("namespace DoctrineMigrations;", (string)file_get_contents($file), $file);
        }
    }

    private function json(): array
    {
        return json_decode((string)$this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function user(string $email): User
    {
        return self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
    }

    private function room(string $name): Rooms
    {
        return self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => $name]);
    }

    private function makeFuture(Rooms $room): Rooms
    {
        $room->getServer()->setLiveKitServer(true);
        $room->setStart(new \DateTimeImmutable('+2 days'))->setEnddate(new \DateTimeImmutable('+3 days'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $room;
    }
}
