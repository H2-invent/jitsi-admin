<?php

namespace App\Controller;

use App\Entity\Rooms;
use App\Form\Type\JoinMyRoomType;
use App\Helper\JitsiAdminController;
use App\Service\RoomService;
use App\Service\StartMeetingService;
use App\UtilsHelper;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class OwnRoomController extends JitsiAdminController
{
    /** Path placeholder for LiveKit guests: they enter their name in the middleware. */
    public const string NO_NAME = '-';

    public function __construct(
        ManagerRegistry                      $managerRegistry,
        TranslatorInterface                  $translator,
        LoggerInterface                      $logger,
        ParameterBagInterface                $parameterBag,
        private readonly StartMeetingService $startMeetingService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[Route(path: '/myRoom/start/{uid}', name: 'own_room_startPage')]
    #[Route(path: '/room/myRoom/start/{uid}', name: 'own_room_startPage_protected')]
    public function index(string              $uid,
                          Request             $request,
                          RoomService         $roomService,
                          TranslatorInterface $translator,
                          StartMeetingService $startMeetingService
    ): Response {
        $session = $request->getSession();
        $room    = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uid' => $uid, 'totalOpenRooms' => true]);
        if (!$room) {
            $this->addFlash('danger', $translator->trans('Konferenz nicht gefunden. Zugangsdaten erneut eingeben'));
            return $this->redirectToRoute('join_index_no_slug');
        }

        if (!$this->startMeetingService->isAllowedToStartMeeting($room)) {
            $startPrint = $room->getTimeZone() ? $room->getStartUtc()->setTimeZone(new \DateTimeZone($room->getTimeZone())) : $room->getStart();
            $startPrint = $startPrint->modify('-30min');
            $endPrint   = $room->getTimeZone() ? $room->getEndDateUtc()->setTimeZone(new \DateTimeZone($room->getTimeZone())) : $room->getEnddate();
            $snack      = $translator->trans(
                'Der Beitritt ist nur von {from} bis {to} möglich',
                [
                    '{from}' => $startPrint->format('d.m.Y H:i T'),
                    '{to}'   => $endPrint->format('d.m.Y H:i T')
                ]
            );
            $color      = 'danger';
            $this->addFlash($color, $snack);
            return $this->redirectToRoute('join_index_no_slug');
        }

        $data = [];
        if (!$this->getUser() && $request->cookies->get('is_loggedIn_user') == 1) { // the user was logged in the past, so we send him to the login page

            if ($session->get('login_attempted')) {// second try
                $session->remove('login_attempted'); // Zurücksetzen
                $response = $this->redirectToRoute('own_room_startPage', ['uid' => $room->getUid()]);
                $response->headers->clearCookie('is_loggedIn_user');
                return $response;
            }
            $session->set('login_attempted', true);
            return $this->redirectToRoute('own_room_startPage_protected', ['uid' => $room->getUid()]);
        }

        if ($this->getUser()) {
            $session->remove('login_attempted'); // Zurücksetzen
            $data['name'] = $this->getUser()->getFirstName() . ' ' . $this->getUser()->getLastName();
        } elseif ($request->get('name')) {
            $data['name'] = base64_decode($request->get('name'));
        } else {
            if ($request->cookies->get('name')) {
                $data['name'] = $request->cookies->get('name');
            }
        }

        $isModerator = false;
        if (UtilsHelper::isAllowedToOrganizeRoom($this->getUser(), $room)) {
            $isModerator = true;
        }

        $form = $this->createForm(JoinMyRoomType::class, $data);
        if ($room->getServer()->isLiveKitServer()) {
            // The LiveKit middleware asks anonymous participants for name and company.
            $form->remove('name');
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() || $request->query->has('userName')) {
            $name = '';
            if ($request->query->has('userName')) {
                $name = $request->get('userName');
            } else {
                $data = $form->getData();
                $name = $data['name'] ?? null;
                if ($room->getServer()->isLiveKitServer()) {
                    // The name reaches the JWT only when it comes from a logged-in account.
                    $showNameInConference = (string) $this->parameterBag->get('laf_showNameInConference');
                    $name = $this->getUser()
                        ? $this->getUser()->getFormatedName($showNameInConference)
                        : null;
                }
            }

            $type              = 'b';
            $joinAppButton     = $form->has('joinApp') ? $form->get('joinApp') : null;
            $joinBrowserButton = $form->has('joinBrowser') ? $form->get('joinBrowser') : null;
            if ($joinAppButton instanceof ClickableInterface && $joinAppButton->isClicked()) {
                $type = 'a';
            } elseif ($joinBrowserButton instanceof ClickableInterface && $joinBrowserButton->isClicked()) {
                $type = 'b';
            }
            $startMeetingService->setAttribute($room, $this->getUser(), $type, $name);

            $url = $roomService->joinUrl($type, $room, $name, $isModerator);
            //der Raum ist als dauerhaft markiert
            if (!$room->getPersistantRoom()) {
                //Die Lobby ist aktiviert und der Teilnehmer wird direkt in die Lobby überführt.
                // Der teilnehmer muss in der Lobby von einem Lobbymoderator in die Konferenz überführt werden
                if ($room->getLobby()) {
                    if ($this->getUser() && UtilsHelper::isAllowedToOrganizeLobby($this->getUser(), $room)) {
                        $res = $startMeetingService->createLobbyModeratorResponse();
                    } else {
                        $wui = null;
                        if ($request->cookies->has('waitinguser')) {
                            /** @var string $wui */
                            $wui = $request->cookies->get('waitinguser');
                        }
                        $res = $startMeetingService->createLobbyParticipantResponse($wui);
                        $res->headers->setCookie(
                            new Cookie('waitinguser', $startMeetingService->getLobbyUser()->getUid(), new \DateTimeImmutable()->modify('+6 hours'))
                        );
                    }
                } else {
                    if ($this->getUser() === $room->getModerator()) {
                        $res = $startMeetingService->roomDefault();
                    } else {
                        $res = $this->redirectToRoute('room_waiting', ['name' => $name, 'uid' => $room->getUid(), 'type' => $type]);
                    }
                }
            } else {
                //Der Raum hat die Lobby aktiviert
                if ($room->getLobby()) {
                    if ($this->getUser() && UtilsHelper::isAllowedToOrganizeLobby($this->getUser(), $room)) {
                        $res = $startMeetingService->createLobbyModeratorResponse();
                    } else {
                        $wui = null;
                        if ($request->cookies->has('waitinguser')) {
                            /** @var string $wui */
                            $wui = $request->cookies->get('waitinguser');
                        }
                        $res = $startMeetingService->createLobbyParticipantResponse($wui);
                        $res->headers->setCookie(
                            new Cookie('waitinguser', $startMeetingService->getLobbyUser()->getUid(), new \DateTimeImmutable()->modify('+6 hours'))
                        );
                    }
                } else {//Der Raum hat keine Lobby Aktiviert -->
                    // Der Fall hier: 1. Keine Zeit angegeben,
                    // 2. es ist keine Lobby aktiviert
                    //Resultat:  also wird der Teilnehmer direkt in die Konferenz überführt. Es wird nichts weiter kontrolliert
                    $res = $startMeetingService->roomDefault();
                }
            }
            if ($res instanceof NotFoundHttpException) {
                throw $res;
            }
            $res->headers->setCookie(new Cookie('name', $name, new \DateTimeImmutable()->modify('+365 days')));
            return $res;
        }

        return $this->render(
            'own_room/index.html.twig',
            [
                'room'   => $room,
                'server' => $room->getServer(),
                'form'   => $form->createView()
            ]
        );
    }

    #[Route(path: '/mywaiting/waiting', name: 'room_waiting')]
    public function waiting(Request $request, StartMeetingService $startMeetingService): Response
    {
        $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uid' => $request->get('uid')]);
        if (!$room) {
            throw new NotFoundHttpException('Room not found');
        }

        $name = $request->get('name');
        $type = $request->get('type') ?: 'b';
        $now  = new \DateTimeImmutable('now', new \DateTimeZone('utc'));

        if (($room->getStartUtc() < $now && $room->getEndDateUtc() > $now)) {
            $startMeetingService->setAttribute($room, null, $type, $name);
            $res = $startMeetingService->roomDefault();
            if ($res instanceof NotFoundHttpException) {
                throw $res;
            }
            return $res;
        }

        return $this->render(
            'own_room/waiting.html.twig',
            [
                'room'   => $room,
                'server' => $room->getServer(),
                'name'   => $name,
                'type'   => $type,
                'noName' => self::NO_NAME,
            ]
        );
    }

    #[Route(path: '/room/enterLink/{uid}', name: 'room_enter_link')]
    public function link(
        #[MapEntity(mapping: ['uid' => 'uid'])]
        Rooms $rooms
    ): Response {
        if (!UtilsHelper::isAllowedToOrganizeRoom($this->getUser(), $rooms)) {
            throw new NotFoundHttpException('Room not Found');
        }

        return $this->render(
            'own_room/__enterLinkModal.html.twig',
            [
                'room' => $rooms,
            ]
        );
    }

    #[Route(path: '/mywaiting/check/{uid}/{name}/{type}', name: 'room_waiting_check')]
    public function checkWaiting(
        #[MapEntity(mapping: ['uid' => 'uid'])]
        Rooms  $rooms,
        string $name,
        string $type,
    ): Response {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('utc'));
        if ($name === self::NO_NAME) {
            $name = null;
        }

        if (($rooms->getStartUtc() < $now && $rooms->getEndDateUtc() > $now)) {
            return new JsonResponse(
                ['error' => false, 'url' => $this->generateUrl('room_waiting', ['name' => $name, 'type' => $type, 'uid' => $rooms->getUid()])]
            );
        }

        return new JsonResponse(['error' => true]);
    }
}
