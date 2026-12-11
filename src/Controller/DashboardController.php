<?php

/**
 * Created by PhpStorm.
 * User: andreas.holzmann
 * Date: 15.05.2020
 * Time: 09:15
 */

namespace App\Controller;

use App\Entity\Rooms;
use App\Form\Type\HotStandbyType;
use App\Form\Type\SecondEmailType;
use App\Helper\JitsiAdminController;
use App\Helper\UidGeneratorHelper;
use App\Repository\RoomsRepository;
use App\Repository\SchedulingTimeUserRepository;
use App\Repository\ServerRepository;
use App\Service\Analytics\AnalyticsService;
use App\Service\DashboardService;
use App\Service\FavoriteService;
use App\Service\ServerUserManagment;
use App\Service\TermsAndConditions\TermsAndConditionsService;
use App\Service\Theme\ThemeService;
use App\Service\UserCreatorService;
use App\Service\Webhook\RoomStatusFrontendService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Class DashboardController
 * @package App\Controller
 */
class DashboardController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry                     $managerRegistry,
        TranslatorInterface                 $translator,
        LoggerInterface                     $logger,
        ParameterBagInterface               $parameterBag,
        private readonly ThemeService       $themeService,
        private readonly ServerRepository   $serverRepository,
        private readonly UserCreatorService $userCreatorService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    private function initializeUserFields(): void
    {
        $user    = $this->getUser();
        $em      = $this->doctrine->getManager();
        $changed = false;

        if (!$user->getUid()) {
            $user->setUid(UidGeneratorHelper::generate());
            $changed = true;
        }

        if (!$user->getOwnRoomUid()) {
            $user->setOwnRoomUid(UidGeneratorHelper::generate());
            $changed = true;
        }

        if (!$user->getTimezone()) {
            $user->setTimezone(date_default_timezone_get());
            $changed = true;
        }

        if ($changed) {
            $em->persist($user);
            $em->flush();
        }
    }

    /**
     * @return RedirectResponse|Response
     */
    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/dashboard', name: 'dashboard')]
    public function dashboard(
        Request                      $request,
        ServerUserManagment          $serverUserManagment,
        ParameterBagInterface        $parameterBag,
        FavoriteService              $favoriteService,
        TermsAndConditionsService    $termsAndConditionsService,
        AnalyticsService             $analyticsService,
        RoomStatusFrontendService    $roomStatusFrontendService,
        DashboardService             $dashboardService,
        SchedulingTimeUserRepository $schedulingTimeUserRepository,
    ): Response {
        if (!$termsAndConditionsService->hasAcceptedTerms($this->getUser())) {
            return $this->redirectToRoute('app_terms_and_conditions');
        }

        $stopwatch = new Stopwatch();
        $start     = $stopwatch->start('dashboard');
        if ($request->query->get('join_room') && $request->query->get('type')) {
            return $this->redirectToRoute(
                'room_join',
                [
                    'room' => $request->query->get('join_room'),
                    'type' => $request->query->get('type'),
                ],
            );
        }

        $this->initializeUserFields();
        $favoriteService->cleanFavorites($this->getUser());

        /** @var RoomsRepository $roomsRepository */
        $roomsRepository = $this->doctrine->getRepository(Rooms::class);
        $allRooms        = $roomsRepository->findRoomsForDashboard($this->getUser());
        [
            'roomsFuture'     => $roomsFuture,
            'roomsNow'        => $roomsNow,
            'roomsToday'      => $roomsToday,
            'persistantRooms' => $persistantRooms,
            'scheduledRooms'  => $scheduledRooms,
            'roomIds'         => $roomIds,
        ] = $dashboardService->categorizeRooms($allRooms, $this->getUser());

        $roomsPast = $roomsRepository->findRoomsInPast($this->getUser(), 0);
        foreach ($roomsPast as $room) {
            $roomIds[] = $room->getId();
        }

        $servers   = $serverUserManagment->getServersFromUser($this->getUser());
        $today     = new \DateTimeImmutable('now')->setTimezone(new \DateTimeZone($this->getUser()->getTimeZone()));
        $tomorrow  = $today->modify('+1day');
        $favorites = $roomsRepository->findFavoriteRooms($this->getUser());
        foreach ($favorites as $room) {
            $roomIds[] = $room->getId();
        }

        $uniqueRoomIds          = array_unique($roomIds);
        $roomStatusOpenMap      = $roomStatusFrontendService->getRoomCreatedStatusMap($uniqueRoomIds);
        $roomStatusOccupantsMap = $roomStatusFrontendService->getRoomOccupantsMap($uniqueRoomIds);
        $roomStatusClosedMap    = $roomStatusFrontendService->getRoomClosedStatusMap($uniqueRoomIds);
        $roomHasStatusMap       = $roomStatusFrontendService->getRoomHasStatusMap($uniqueRoomIds);

        $allDisplayedRooms     = array_merge($allRooms, $roomsPast, $favorites);
        $roomClosedForStartMap = $dashboardService->getRoomClosedForStartMap(
            $allDisplayedRooms,
            $this->getUser(),
            $roomStatusOpenMap
        );

        $scheduleUserHasVotedMap = $schedulingTimeUserRepository->findVotesForUserAndRooms(
            $this->getUser(),
            array_unique($roomIds)
        );

        $timer = $stopwatch->stop('dashboard');
        if ($request->query->get('snack')) {
            if ($request->query->get('color')) {
                $this->addFlash($request->query->get('color'), $request->query->get('snack'));
            }
        }

        $date         = new \DateTimeImmutable();
        $timestamp    = $date->getTimestamp();
        $form         = $this->createForm(
            SecondEmailType::class,
            $this->getUser(),
            [
                'action' => $this->generateUrl('second_email_save'),
            ],
        );
        $publicServer = $this->serverRepository->find($this->themeService->getApplicationProperties('PUBLIC_SERVER'));

        $form->remove('profilePicture');
        $res = $this->render(
            'dashboard/index.html.twig',
            [
                'secondEmailForm'         => $form->createView(),
                'roomsFuture'             => $roomsFuture,
                'roomsPast'               => $roomsPast,
                'runningRooms'            => $roomsNow,
                'persistantRooms'         => $persistantRooms,
                'todayRooms'              => $roomsToday,
                'servers'                 => $servers,
                'today'                   => $today,
                'tomorrow'                => $tomorrow,
                'favorite'                => $favorites,
                'scheduledRooms'          => $scheduledRooms,
                'roomStatusOpenMap'       => $roomStatusOpenMap,
                'roomStatusOccupantsMap'  => $roomStatusOccupantsMap,
                'roomStatusClosedMap'     => $roomStatusClosedMap,
                'roomHasStatusMap'        => $roomHasStatusMap,
                'roomClosedMapForStart'   => $roomClosedForStartMap,
                'scheduleUserHasVotedMap' => $scheduleUserHasVotedMap,
                'timestamp'               => $timestamp,
                'time'                    => $timer->getDuration(),
                'publicServer'            => $publicServer,
                'doAllowUserCreation'     => $this->userCreatorService->doAllowUserCreation(),
                'hotStandbyForm'          => $this->createHotStandbyForm()->createView(),
            ],
        );

        $analyticsService->sendAnalytics();
        if ($parameterBag->get('laf_darkmodeAsDefault') && !$request->cookies->has('DARK_MODE')) {
            $res = $this->redirectToRoute('dashboard');
            $res->headers->setCookie(
                Cookie::create(
                    'DARK_MODE',
                    '1',
                    time() + (2 * 365 * 24 * 60 * 60),
                    '/',       // Path.
                    null,    // Domain.
                    false,   // Xmit secure https.
                    false   // HttpOnly Flag
                )
            );
        }

        if (!$request->isXmlHttpRequest()) {
            if ($this->themeService->getApplicationProperties('SECURITY_ALLLOW_UPLOAD_THEME_GROUP') !== '') {
                $groups = $this->getUser()->getGroups();
                if ($groups && in_array($this->themeService->getApplicationProperties('SECURITY_ALLLOW_UPLOAD_THEME_GROUP'), $groups)) {
                    $this->themeService->checkRemainingDays();
                }
            } else {
                $this->themeService->checkRemainingDays();
            }
        }
        $res->headers->setCookie(
            Cookie::create(
                'is_loggedIn_user',
                '1',
                time() + (2 * 365 * 24 * 60 * 60),
                '/',  // Path.
            )
        );

        return $res;
    }

    /**
     * @return RedirectResponse|Response
     */
    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/dashboard/lazy/{type}/{offset}', name: 'dashboard_lazy')]
    public function dashboardLayzLoad(
        ServerUserManagment   $serverUserManagment,
        ParameterBagInterface $parameterBag,
        FavoriteService       $favoriteService,
        string                $type,
        string                $offset
    ): Response {
        $servers = $serverUserManagment->getServersFromUser($this->getUser());
        /** @var RoomsRepository $roomsRepository */
        $roomsRepository = $this->doctrine->getRepository(Rooms::class);

        if ($type === 'fixed') {
            $persistantRooms = $roomsRepository->getMyPersistantRooms($this->getUser(), $offset);
            return $this->render(
                'dashboard/__lazyFixed.html.twig',
                [
                    'persistantRooms' => $persistantRooms,
                    'servers'         => $servers,
                    'offset'          => $offset,
                    'timestamp'       => (new \DateTimeImmutable())->getTimestamp(),
                ]
            );
        }

        if ($type === 'past') {
            $roomsPast = $roomsRepository->findRoomsInPast($this->getUser(), $offset);
            return $this->render(
                'dashboard/__lazyPast.html.twig',
                [
                    'roomsPast' => $roomsPast,
                    'servers'   => $servers,
                    'offset'    => $offset
                ]
            );
        }

        return new JsonResponse(['error' => true]);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/dashboard/adressbook-fragment', name: 'dashboard_adressbook_fragment')]
    public function adressbookFragment(ServerUserManagment $serverUserManagment): Response
    {
        $servers = $serverUserManagment->getServersFromUser($this->getUser());

        return $this->render('addressbook/__addressBook.html.twig', [
            'servers'             => $servers,
            'doAllowUserCreation' => $this->userCreatorService->doAllowUserCreation(),
        ]);
    }

    /**
     * @return \Symfony\Component\Form\FormInterface<\App\Entity\User|null>
     */
    private function createHotStandbyForm(): \Symfony\Component\Form\FormInterface
    {
        return $this->createForm(
            HotStandbyType::class,
            $this->getUser(),
            [
                'action' => $this->generateUrl('hotstandby_save'),
            ],
        );
    }
}
