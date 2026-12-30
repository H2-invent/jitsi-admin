<?php


namespace App\Service;


use App\Entity\Rooms;
use App\Entity\User;
use App\UtilsHelper;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class JoinService
{
    public function __construct(
        private readonly RequestStack           $session,
        private readonly StartMeetingService    $startService,
        private readonly UrlGeneratorInterface  $urlGenerator,
        private readonly ParameterBagInterface  $parameterBag,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface    $translator,
        private readonly Security               $security,
        private readonly LoggerInterface        $logger
    ) {
    }

    /**
     * @param array<string, mixed> $search
     */
    public function join(array  $search,
                         ?string &$snack,
                         string &$color,
                         bool   $appAllowed,
                         ?bool  $appKlicked,
                         bool   $browerAllowed,
                         ?bool  $browserKlicked
    ): RedirectResponse|\Symfony\Component\HttpFoundation\Response|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|null {
        $room = $this->em->getRepository(Rooms::class)->findOneBy(['uid' => $search['uid']]);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $search['email']]);

        if (!$room || !in_array($user, $room->getUser()->toArray())) {
            $snack = $this->translator->trans(
                'Fehler: Ihre E-Mail-Adresse ist nicht in der Teilnehmendenliste! Bitte kontaktieren Sie den Moderator, damit dieser Sie zu der Konferenz einlädt.'
            );
            $color = 'danger';
            return null;
        }

        if ($appAllowed && $appKlicked) {
            $type = 'a';
        } else {
            // The browser is the default, e.g. when the form was submitted without a button.
            $type = 'b';
        }

        $name = $search['name'] ?? null;
        if ($room->getServer()->isLiveKitServer()) {
            // The middleware asks anonymous participants for name and company; the
            // name reaches the JWT only when it comes from a logged-in account.
            $currentUser = $this->security->getUser();
            $name = $currentUser instanceof User
                ? $currentUser->getFormatedName((string) $this->parameterBag->get('laf_showNameInConference'))
                : null;
        }

        if ($this->startService->isAllowedToStartMeeting($room, $user)
            || UtilsHelper::isAllowedToOrganizeRoom($user, $room)
            || $user->getKeycloakId()
        ) {
            if ($user->getKeycloakId()) {
                return new RedirectResponse($this->urlGenerator->generate('room_join', ['room' => $room->getId(), 'type' => $type]));
            }

            if ($this->session->getCurrentRequest()) {
                $this->session->getCurrentRequest()->getSession()->set('userId', $user->getId());
            }

            return $this->startService->startMeeting($room, $user, $type, $name);
        }

        try {
            $startPrint = $room->getTimeZone() ? clone($room->getStartUtc())->setTimeZone(new \DateTimeZone($room->getTimeZone())) : $room->getStart();
            $startPrint = $startPrint->modify('-30min');
            $endPrint   = $room->getTimeZone() ? $room->getEndDateUtc()->setTimeZone(new \DateTimeZone($room->getTimeZone())) : $room->getEnddate();

            $snack = $this->translator->trans('Der Beitritt ist nur von {from} bis {to} möglich', [
                '{from}' => $startPrint->format('d.m.Y H:i T'),
                '{to}'   => $endPrint->format('d.m.Y H:i T')
            ]);
            $color = 'danger';
        } catch (\Throwable $exception) {
            $this->logger->error('Could not build the time restriction message', ['room' => $room->getId(), 'exception' => $exception]);
            $snack = $this->translator->trans('Fehler');
            $color = 'danger';
        }

        return null;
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
            $onlyRegistered = $this->parameterBag->get('laF_onlyRegisteredParticipents');
            return $onlyRegistered == 1 || //only registered Users globally set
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
