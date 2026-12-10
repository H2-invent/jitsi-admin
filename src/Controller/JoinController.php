<?php

namespace App\Controller;

use App\Entity\Rooms;
use App\Entity\Server;
use App\Entity\User;
use App\Form\Type\JoinViewType;
use App\Helper\JitsiAdminController;
use App\Service\JoinService;
use App\Service\RoomService;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

class JoinController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry              $managerRegistry,
        TranslatorInterface          $translator,
        LoggerInterface              $logger,
        ParameterBagInterface        $parameterBag,
        private readonly JoinService $joinService
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[\Symfony\Component\Routing\Attribute\Route(path: '/join/{slug}', name: 'join_index')]
    #[\Symfony\Component\Routing\Attribute\Route(path: '/join/{slug}/{uid}', name: 'join_index_uid')]
    #[\Symfony\Component\Routing\Attribute\Route(path: '/join', name: 'join_index_no_slug')]
    public function index(Request $request, TranslatorInterface $translator, RoomService $roomService, ?string $slug = null, ?string $uid = null): Response
    {
        $data   = [];
        $server = $this->doctrine->getRepository(Server::class)->findOneBy(['slug' => $slug]);
        // dataStr wird mit den Daten uid und email encoded übertragen. Diese werden daraufhin als Vorgaben in das Formular eingebaut
        $dataStr = $request->query->get('data', '');
        $snack   = $request->query->get('snack');
        $color   = 'success';
        $dataAll = base64_decode($dataStr);
        $data    = [];
        $room    = null;

        parse_str($dataAll, $data);
        if ($request->cookies->get('name')) {
            $data['name'] = $request->cookies->get('name');
        }

        if (isset($data['uid'])) {
            $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uid' => $data['uid']]);
        }
        if (isset($data['email']) && isset($data['uid'])) {
            $user = $this->doctrine->getRepository(User::class)->findOneBy(['email' => $data['email']]);

            //If the room ID is correctly set and the room exists
            if ($this->onlyWithUserAccount($room)) {
                return $this->redirectToRoute('room_join', ['room' => $room->getId(), 'type' => 'b']);
            }
        } else {
            $snack = $translator->trans('Zugangsdaten in das Formular eingeben');
        }

        /** @var string|int|bool|null $laFOnlyRegisteredParticipents */
        $laFOnlyRegisteredParticipents = $this->parameterBag->get('laF_onlyRegisteredParticipents');
        if ($laFOnlyRegisteredParticipents == 1) {
            return $this->redirectToRoute('dashboard');
        }

        $form = $this->createForm(JoinViewType::class, $data);
        if ($room !== null && $room->getServer()->isLiveKitServer()) {
            // The LiveKit middleware asks anonymous participants for name and company.
            $form->remove('name');
        }
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            //here is where the magic happens
            $joinAppButton     = $form->has('joinApp') ? $form->get('joinApp') : null;
            $joinBrowserButton = $form->has('joinBrowser') ? $form->get('joinBrowser') : null;
            $res               = $this->joinService->join(
                $form->getData(),
                $snack,
                $color,
                $form->has('joinApp'),
                $joinAppButton instanceof ClickableInterface ? $joinAppButton->isClicked() : null,
                $form->has('joinBrowser'),
                $joinBrowserButton instanceof ClickableInterface ? $joinBrowserButton->isClicked() : null
            );

            if ($res instanceof NotFoundHttpException) {
                throw $res;
            }

            if ($res) {
                return $res;
            }
        }
        $this->addFlash($color, $snack);

        return $this->render(
            'join/index.html.twig',
            [
                'form'   => $form->createView(),
                'server' => $server,
            ]
        );
    }

    /**
     * function onlyWithUserAccount
     * Return if only users with account can join the conference
     * @return boolean
     * @author Andreas Holzmann
     */
    public function onlyWithUserAccount(?Rooms $room): bool
    {
        if ($room) {
            /** @var string|int|bool|null $laFOnlyRegisteredParticipents */
            $laFOnlyRegisteredParticipents = $this->parameterBag->get('laF_onlyRegisteredParticipents');
            return $laFOnlyRegisteredParticipents == 1 || //only registered Users globally set
                   $room->getOnlyRegisteredUsers();
        }

        return false;
    }

    /**
     * function userAccountLogin
     * Return boolean if account must login to join the conference
     * @return boolean
     * @author Andreas Holzmann
     */
    public function userAccountLogin(?Rooms $room, ?User $user): bool
    {
        if ($room) {
            return $user && $user->getKeycloakId() !== null; // Registered Users have to login before they can join the conference
        }

        return false;
    }
}
