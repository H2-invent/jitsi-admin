<?php

namespace App\Service\AdHocMeeting;

use App\Entity\Rooms;
use App\Entity\User;
use App\Helper\UidGeneratorHelper;
use App\Service\Lobby\DirectSendService;
use App\Service\OnlineStatus\PresenceService;
use App\Service\Theme\ThemeService;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdhocMeetingWebsocketService
{
    public function __construct(

        private readonly ParameterBagInterface $parameterBag,
        private readonly TranslatorInterface   $translator,
        private readonly DirectSendService     $directSendService,
        private readonly UrlGeneratorInterface $urlGen,
        private readonly ThemeService          $theme,
        private readonly PresenceService       $presenceService,
    ) {
    }

//todo umbau auf dialog kein toast mehr
    public function sendAddhocMeetingWebsocket(User $reciever, User $creator, Rooms $room, bool $webCall = false): void
    {
        /** @var string $showName */
        $showName   = $this->parameterBag->get('laf_showName');
        $text       = $this->translator->trans('addhock.notification.pushMessage', ['{name}' => $creator->getFormatedName($showName)]);
        $topic      = 'personal/' . $reciever->getUid();
        $header     = $this->translator->trans('addhock.notification.title');
        $dialogType = 'question';

        // A registered Chrome extension is the only client that may ring: the invite goes to the
        // extension-only topic and the browser tabs (which subscribe to personal/<uid>) stay silent.
        if ($this->presenceService->isExtensionRegistered($reciever)) {
            $this->directSendService->sendCallAdhockmeeding(
                $header,
                'extension/' . $reciever->getUid(),
                $this->buildJoinLink($room),
                $text,
                $this->getSignalingDuration() * 1000,
                UidGeneratorHelper::generate()
            );

            return;
        }

        // Only the web ad-hoc flow lets the callee's browser enforce the configured ringing
        // duration; phone callouts are continued by the SIP callout system.
        $timeoutExtra = [];
        $timeout      = null;
        if ($webCall) {
            $timeout      = $this->getSignalingDuration();
            $timeoutExtra = [
                'timeout'    => $timeout,
                'timeoutUrl' => $this->urlGen->generate('add_hoc_timeout', ['roomId' => $room->getId()]),
            ];
        }
        $button     = [
            [
                'class' => 'btn btn-success ' . ($this->theme->getApplicationProperties('LAF_USE_MULTIFRAME') == 1 ? 'startIframe' : ''),
                'text'  => '<i class="fas fa-phone" ></i > ' . $this->translator->trans('Hier beitreten'),
                'link'  => $this->urlGen->generate('room_join', ['room' => $room->getId(), 'type' => 'b']),
                'data'  =>
                    [
                        'roomname' => $room->getSecondaryName() ?: $room->getName()
                    ]
            ],
            [
                'class' => 'btn btn-danger ',
                'text'  => '<i class="fas fa-phone-slash"></i>',
                'link'  => $this->urlGen->generate('add_hoc_decline', ['roomId' => $room->getId()]),
                'data'  =>
                    [
                        // Marks the button so createDialog.js reports the refusal to the server
                        // before closing the dialog, instead of just hiding it.
                        'action' => 'adhoc-decline',
                    ],
            ]
        ];

//        $format = '%s
//<br><a href="%s"  class="btn btn-sm btn-sucess ' . ($this->theme->getApplicationProperties('LAF_USE_MULTIFRAME') === 1 ? 'startIframe' : '') . '" data-roomname = "%s" ><i class="fas fa-phone" ></i > %s </a ><a class="btn btn-sm btn-danger" ><i class="fas fa-phone-slash" ></i ></a > ';
//        $toastText = sprintf(
//            $format,
//            $this->translator->trans('addhock.notification.pushMessage', ['{name}' => $creator->getFormatedName($this->parameterBag->get('laf_showName'))]),
//            $this->urlGen->generate('room_join', ['room' => $room->getId(), 'type' => 'b']),
//            $room->getSecondaryName() ?: $room->getName(),
//            $this->translator->trans('Hier beitreten'),
//        );
        $this->directSendService->sendDialog(
            $topic,
            $header,
            $text,
            $dialogType,
            $button,
            $timeoutExtra
        );
        $this->directSendService->sendBrowserPush(
            $topic,
            $header,
            $text,
            UidGeneratorHelper::generate()
        );

        $this->directSendService->sendPlaySound(
            $topic,
            'caller',
            UidGeneratorHelper::generate()
        );
    }

    private function getSignalingDuration(): int
    {
        $duration = (int) $this->parameterBag->get('ADHOC_CALL_SIGNALING_DURATION');

        return $duration > 0 ? $duration : 30;
    }

    /**
     * The extension popup extracts the first href from the ring message and opens it to accept
     * the call. The join flow itself marks the callout as answered.
     */
    private function buildJoinLink(Rooms $room): string
    {
        return sprintf(
            '<a href="%s">%s</a>',
            $this->urlGen->generate('room_join', ['room' => $room->getId(), 'type' => 'b']),
            $this->translator->trans('Hier beitreten')
        );
    }
}
