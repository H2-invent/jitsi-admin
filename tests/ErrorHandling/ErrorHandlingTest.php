<?php

namespace App\Tests\ErrorHandling;

use App\Entity\Recording;
use App\Entity\Rooms;
use App\Entity\UploadedRecording;
use App\Entity\User;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use App\Security\KeycloakAuthenticator;
use App\Service\Livekit\LivekitJwtService;
use App\Service\MailerService;
use App\Service\RecordingService;
use App\Service\Webhook\RoomWebhookService;
use Doctrine\ORM\EntityManagerInterface;
use Firebase\JWT\JWT;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Regression tests for errors that ended in an HTTP 500 or were not reported at all in 1.7.7.
 */
class ErrorHandlingTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testBrokenLastConferenceCookieDoesNotBreakPublicConference(): void
    {
        $this->client->getCookieJar()->set(new Cookie('LAST_CONFERENCE', 'no-json'));
        $this->client->request('GET', '/m/errorhandlingtest');

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('anonymousLobbyUrls')]
    public function testLobbyUrlsDoNotFailForAnonymousUsers(string $url, bool $knownRoom): void
    {
        $uid = $knownRoom ? $this->room('This is a room with Lobby')->getUidReal() : 'unknown';
        $this->client->request('GET', sprintf($url, $uid));

        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());
    }

    public static function anonymousLobbyUrls(): iterable
    {
        yield 'moderator page' => ['/room/lobby/moderator/b/%s', true];
        yield 'moderator page, unknown room' => ['/room/lobby/moderator/b/%s', false];
        yield 'start, unknown room' => ['/room/lobby/start/moderator/b/%s', false];
        yield 'start' => ['/room/lobby/start/moderator/b/%s', true];
        yield 'accept all' => ['/room/lobby/acceptAll/%s', true];
        yield 'accept all, unknown room' => ['/room/lobby/acceptAll/%s', false];
        yield 'end meeting' => ['/lobby/moderator/endMeeting/%s', true];
        yield 'participant, unknown room' => ['/lobby/participants/b/%s/unknown', false];
    }

    public function testLiveKitEventWithoutRoomIsIgnored(): void
    {
        $this->client->request('POST', '/livekit/event', [], [], [], '{"event":"egress_updated","egressInfo":{"egressId":"EG_1","roomName":"x"}}');

        self::assertResponseIsSuccessful();
    }

    public function testRoomDestroyedWithSummaryForExternalRoomDoesNotFail(): void
    {
        $service = self::getContainer()->get(RoomWebhookService::class);
        $theme   = $this->createStub(\App\Service\Theme\ThemeService::class);
        $theme->method('getApplicationProperties')->willReturn('1');
        new \ReflectionProperty($service, 'themeService')->setValue($service, $theme);

        self::assertNull($service->roomCreated('external-room', false, null, 'external@jid', time()));
        self::assertNull($service->roomDestroyed(false, null, 'external@jid', time()));
    }

    public function testCalendlyWebhookOfUnknownUserIsNotFound(): void
    {
        $this->client->request('POST', '/calendly/webhook/api', [], [], [], '{"created_by":"unknown","event":"invitee.created"}');

        self::assertResponseStatusCodeSame(404);
    }

    public function testCalendlyRemoveUnregistersWebhookBeforeTokenIsDeleted(): void
    {
        $user = $this->user('test@local.de');
        $user->setCalendlyToken('token')->setCalendlyWebhookId('https://api.calendly.com/webhook_subscriptions/abc');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($user);
        $calendly = $this->createMock(\App\Service\Calendly\CallendlyConnect::class);
        $calendly->expects(self::once())->method('cleanWebhooks')
            ->willReturnCallback(function (User $user, string $id): array {
                self::assertSame('token', $user->getCalendlyToken());
                self::assertSame('https://api.calendly.com/webhook_subscriptions/abc', $id);
                return [];
            });
        self::getContainer()->set(\App\Service\Calendly\CallendlyConnect::class, $calendly);
        $this->client->request('GET', '/room/calendly/remove');

        self::assertResponseRedirects('/room/dashboard');
        self::assertNull($this->user('test@local.de')->getCalendlyToken());
    }

    public function testMailToUserWithoutEmailIsSkipped(): void
    {
        $user = new User();
        $room = $this->room('TestMeeting: 1');

        self::assertFalse(self::getContainer()->get(MailerService::class)->sendEmail($user, 'subject', 'content', $room->getServer(), null, $room));
    }

    public function testRecordingOfDeletedRoomIsFinalizedOnlyOnce(): void
    {
        $em   = self::getContainer()->get(EntityManagerInterface::class);
        $room = $this->room('TestMeeting: 1');
        $room->setModerator(null);
        $recording = new Recording()->setRoom($room)->setUid('error-handling-test')->setCreatedAt(new \DateTimeImmutable());
        $em->persist($recording);
        $em->flush();
        $dir = self::getContainer()->getParameter('kernel.project_dir') . '/upload_chunks/error-handling-test';
        new Filesystem()->dumpFile($dir . '/chunk_0', 'content');

        $result = self::getContainer()->get(RecordingService::class)->finalizeUpload('error-handling-test');

        self::assertTrue($result->isSuccess());
        self::assertDirectoryDoesNotExist($dir);
        $uploaded = $em->getRepository(UploadedRecording::class)->findOneBy(['room' => $room]);
        self::assertNotNull($uploaded);
        $storage = new \ReflectionProperty(RecordingService::class, 'recordingFilesystem')->getValue(self::getContainer()->get(RecordingService::class));
        $storage->delete($uploaded->getFilename());
    }

    public function testExpiredLiveKitJwtIsRejectedWithoutException(): void
    {
        $server = $this->room('TestMeeting: 1')->getServer()->setAppSecret(str_repeat('secret', 10));
        $jwt    = JWT::encode(['exp' => 1, 'room' => 'x'], str_repeat('secret', 10), 'HS256');

        self::assertNull(self::getContainer()->get(LivekitJwtService::class)->getDecryptedJwt($jwt, $server));
    }

    public function testKeycloakLoginWithoutEmailAndNameClaims(): void
    {
        $oauthClient = $this->createStub(OAuth2ClientInterface::class);
        $oauthClient->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token']));
        $oauthClient->method('fetchUserFromToken')
            ->willReturn(new KeycloakResourceOwner(['sub' => 'f:component:external-id', 'preferred_username' => 'only-username']));
        $registry = $this->createStub(ClientRegistry::class);
        $registry->method('getClient')->willReturn($oauthClient);
        $authenticator = self::getContainer()->get(KeycloakAuthenticator::class);
        new \ReflectionProperty(KeycloakAuthenticator::class, 'clientRegistry')->setValue($authenticator, $registry);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        $user = $authenticator->authenticate($request)->getUser();

        self::assertInstanceOf(User::class, $user);
        self::assertSame('only-username', $user->getEmail());
    }

    private function user(string $email): User
    {
        return self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
    }

    private function room(string $name): Rooms
    {
        return self::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => $name]);
    }

}
