<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Rooms;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Tells the participants of a conference that new documents are available. The mail only
 * links to the protected view, documents are never attached.
 */
class RoomDocumentNotificationService
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ParameterBagInterface $parameterBag,
    ) {
    }

    public function notifyParticipants(Rooms $room): void
    {
        $url = $this->urlGenerator->generate(
            'room_document_participant',
            ['uid' => $room->getUid()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $deadline = $this->retentionDeadline($room);
        $subject = $this->translator->trans(
            '[Videokonferenz] Neue Dokumente zu {name}',
            ['{name}' => $room->getName()]
        );

        foreach ($room->getUser() as $user) {
            $content = $this->twig->render(
                'email/newDocuments.html.twig',
                [
                    'user' => $user,
                    'room' => $room,
                    'url' => $url,
                    'deadline' => $deadline,
                ]
            );
            $this->notificationService->sendNotification($content, $subject, $user, $room->getServer(), $room);
        }
    }

    /**
     * Documents are removed after the retention period; the mail has to state that date.
     */
    private function retentionDeadline(Rooms $room): \DateTimeImmutable
    {
        $days = (int) $this->parameterBag->get('room_document_retention_days');
        $end = $room->getEnddate() ?? $room->getStart();

        return $end instanceof \DateTimeImmutable
            ? $end->modify('+' . $days . ' days')
            : (new \DateTimeImmutable())->modify('+' . $days . ' days');
    }
}
