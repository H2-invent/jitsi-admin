<?php

namespace App\Controller;

use App\Entity\Server;
use App\Form\Type\PublicConferenceType;
use App\Helper\JitsiAdminController;
use App\Service\PublicConference\PublicConferenceService;
use App\Service\Theme\ThemeService;
use App\Service\Webhook\RoomStatusFrontendService;
use App\UtilsHelper;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class PublicConferenceController extends JitsiAdminController
{
    private ?Server $server;

    public function __construct(
        ManagerRegistry                            $managerRegistry,
        TranslatorInterface                        $translator,
        LoggerInterface                            $logger,
        ParameterBagInterface                      $parameterBag,
        private readonly ThemeService              $themeService,
        private readonly RequestStack              $requestStack,
        private readonly RoomStatusFrontendService $roomStatusFrontendService,
        private readonly PublicConferenceService   $publicConferenceService,


    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
        $this->server = $this->doctrine->getRepository(Server::class)->find($this->themeService->getApplicationProperties('PUBLIC_SERVER'));
    }

    #[\Symfony\Component\Routing\Attribute\Route('/m', name: 'app_public_form')]
    public function index(Request $request): Response
    {
        if ($this->themeService->getApplicationProperties('SKIP_PUBLIC_ROOMS')===1){
            return $this->redirectToRoute('dashboard');
        }
        if (!$this->server) {
            return $this->redirectToRoute('dashboard');
        }
        $data = [
            'server'   => $this->server,
            'roomName' => UtilsHelper::readableRandomString(5),
            'myName'   => $this->requestStack->getSession()->get('myName') ?: ''
        ];

        $form = $this->createForm(PublicConferenceType::class, $data);
        if ($this->server->isLiveKitServer()) {
            $form->remove('myName');
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $name = $data['myName'] ?? null;
            $this->requestStack->getSession()->set('myName', $name);
            $room = $this->publicConferenceService->createNewRoomFromName($data['roomName'], $this->server);
            return $this->redirectToRoute('app_public_conference', ['confId' => $room->getName()]);
        }

        return $this->render(
            'public_conference/index.html.twig',
            [
                'form'   => $form->createView(),
                'server' => $this->server
            ]
        );
    }

    #[\Symfony\Component\Routing\Attribute\Route('/m/{confId}', name: 'app_public_conference')]
    public function startMeeting(string $confId, Request $request): Response
    {
        if (!$this->server) {
            return $this->redirectToRoute('dashboard');
        }

        $room         = $this->publicConferenceService->createNewRoomFromName($confId, $this->server);
        $this->server = $room->getServer();
        $firstUser    = $this->roomStatusFrontendService->isRoomCreated($room);
        $name         = $this->requestStack->getSession()->get('myName') ?: 'Meetling';
        /** @var string $showNameFrontend */
        $showNameFrontend = $this->parameterBag->get('laf_showNameFrontend');
        $name = $this->getUser() ? $this->getUser()->getFormatedName($showNameFrontend) : $name;
        if ($this->server->isLiveKitServer() && !$this->getUser()) {
            // Anonymous participants enter name and company in the middleware.
            $name = null;
        }
        $response         = $this->render(
            'public_conference/publicConference.html.twig',
            [
                'room'        => $room,
                'user'        => null,
                'name'        => $name,
                'moderator'   => !$firstUser,
                'server'      => $this->server,
                'noModerator' => true,
            ]
        );

        /** @var string|null $lastConf */
        $lastConf = $request->cookies->get('LAST_CONFERENCE');
        if (!$lastConf) {
            $lastConf = [$confId];
        } else {
            // The cookie comes from the browser and may contain anything.
            $lastConf = json_decode($lastConf, true);
            $lastConf = is_array($lastConf) ? array_values(array_filter($lastConf, 'is_string')) : [];
            if (!in_array($confId, $lastConf)) {
                $lastConf[] = $confId;
            }
        }

        // Browsers drop cookies above 4 KB, so keep only the latest conferences.
        $lastConfEncoded = json_encode(array_slice($lastConf, -20), flags: JSON_THROW_ON_ERROR);
        $response->headers->setCookie(
            Cookie::create(
                'LAST_CONFERENCE',
                $lastConfEncoded,
                time() + (2 * 365 * 24 * 60 * 60),
            )
        );

        return $response;
    }

    /**
     * @return Server|mixed|object|null
     */
    public function getServer(): mixed
    {
        return $this->server;
    }

    /**
     * @param Server|mixed|object|null $server
     */
    public function setServer(mixed $server): void
    {
        $this->server = $server;
    }
}
