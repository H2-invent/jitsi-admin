<?php

namespace App\Tests\Addressbook;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\AdHocMeeting\AdhocMeetingWebsocketService;
use App\Service\Lobby\DirectSendService;
use App\Service\OnlineStatus\PresenceService;
use App\Service\Theme\ThemeService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The ad-hoc ring link must be generatable by the *real* router.
 *
 * AdhocMeetingWebsocketServiceTest stubs UrlGeneratorInterface with a fake that ignores the
 * parameter names, so a mistyped route parameter ('t' instead of 'type') stays green there while
 * production throws MissingMandatoryParametersException. These tests hand the service the router
 * from the container instead, so the route contract itself (path and mandatory parameters) is what
 * the assertions run against.
 */
class AdhocMeetingJoinLinkTest extends KernelTestCase
{
    private const ROOM_ID = 42;

    public function testExtensionRingLinkIsGeneratableWithTheRealRouter(): void
    {
        $router = $this->bootRouter();
        $expectedLink = sprintf('<a href="%s">Hier beitreten</a>', $this->joinUrlFromRouter($router));

        $directSendService = $this->createMock(DirectSendService::class);
        $directSendService->expects(self::once())
            ->method('sendCallAdhockmeeding')
            ->with(
                self::anything(),
                'extension/callee-uid',
                $expectedLink,
                self::anything(),
                self::anything(),
                self::anything()
            );

        $service = $this->createService($directSendService, $router, true);
        $service->sendAddhocMeetingWebsocket(
            $this->createUser('callee-uid'),
            $this->createUser('caller-uid'),
            $this->createRoom(),
            true
        );
    }

    public function testBrowserTabRingLinkIsGeneratableWithTheRealRouter(): void
    {
        $router = $this->bootRouter();
        $joinUrl = $this->joinUrlFromRouter($router);

        $directSendService = $this->createMock(DirectSendService::class);
        $directSendService->expects(self::once())
            ->method('sendDialog')
            ->with(
                'personal/callee-uid',
                self::anything(),
                self::anything(),
                'question',
                self::callback(static fn (array $buttons): bool => $buttons[0]['link'] === $joinUrl),
                self::anything()
            );
        $directSendService->expects(self::once())->method('sendBrowserPush');
        $directSendService->expects(self::once())->method('sendPlaySound');

        $service = $this->createService($directSendService, $router, false);
        $service->sendAddhocMeetingWebsocket(
            $this->createUser('callee-uid'),
            $this->createUser('caller-uid'),
            $this->createRoom(),
            true
        );
    }

    /**
     * Generating the URL here with the real router fails loudly if the route ever stops accepting
     * the 'type' parameter, which is the contract the service must honour.
     */
    private function joinUrlFromRouter(UrlGeneratorInterface $router): string
    {
        return $router->generate('room_join', ['room' => self::ROOM_ID, 'type' => 'b']);
    }

    private function bootRouter(): UrlGeneratorInterface
    {
        self::bootKernel();
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);

        return $router;
    }

    private function createService(
        DirectSendService $directSendService,
        UrlGeneratorInterface $router,
        bool $extensionRegistered
    ): AdhocMeetingWebsocketService {
        $parameterBag = $this->createStub(ParameterBagInterface::class);
        $parameterBag->method('get')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed
                => $key === 'ADHOC_CALL_SIGNALING_DURATION' ? '30' : 'Name'
        );

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $theme = $this->createStub(ThemeService::class);
        $theme->method('getApplicationProperties')->willReturn('0');

        $presenceService = $this->createStub(PresenceService::class);
        $presenceService->method('isExtensionRegistered')->willReturn($extensionRegistered);

        return new AdhocMeetingWebsocketService(
            $parameterBag,
            $translator,
            $directSendService,
            $router,
            $theme,
            $presenceService
        );
    }

    private function createUser(string $uid): User
    {
        $user = $this->createStub(User::class);
        $user->method('getUid')->willReturn($uid);
        $user->method('getFormatedName')->willReturn('Max Mustermann');

        return $user;
    }

    private function createRoom(): Rooms
    {
        $room = $this->createStub(Rooms::class);
        $room->method('getId')->willReturn(self::ROOM_ID);
        $room->method('getName')->willReturn('Konferenz');
        $room->method('getSecondaryName')->willReturn(null);

        return $room;
    }
}
