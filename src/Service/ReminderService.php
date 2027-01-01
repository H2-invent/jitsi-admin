<?php

namespace App\Service;

use App\Entity\Rooms;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class ReminderService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly UserService $userService, private readonly LoggerInterface $logger)
    {
    }

    /**
     * @param array<int, string|null>|null $filter
     * @return array{error: bool, hinweis: string, Konferenzen: int, Emails: int}
     */
    public function sendReminder(?array $filter): array
    {
        set_time_limit(600);
        $now   = new \DateTimeImmutable()->setTimezone(new \DateTimeZone('utc'));
        $now10 = $now->modify('+ 10 minutes');

        $qb = $this->em->getRepository(Rooms::class)->createQueryBuilder('rooms');
        $qb->where('rooms.startUtc > :now')
            ->andWhere('rooms.startUtc < :now10')
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('rooms.scheduleMeeting', ':false'),
                    $qb->expr()->isNull('rooms.scheduleMeeting')
                )
            )
            ->setParameter('now10', $now10)
            ->setParameter('now', $now)
            ->setParameter(':false', false);

        if ($filter) {
            $orX   = $qb->expr()->orX();
            $count = 0;
            foreach ($filter as $data) {
                if ($data === null) {
                    $orX->add($qb->expr()->isNull('rooms.hostUrl'));
                } else {
                    $orX->add($qb->expr()->eq('rooms.hostUrl', ':url' . $count));
                    $qb->setParameter(':url' . $count++, $data);
                }
            }
            $qb->andWhere($orX);
        }

        $query  = $qb->getQuery();
        $rooms  = $query->getResult();
        $emails = 0;
        foreach ($rooms as $room) {
            foreach ($room->getUser() as $data) {
                try {
                    $this->userService->notifyUser($data, $room);
                    ++$emails;
                } catch (\Throwable $exception) {
                    // One broken room or user must not stop the reminders of all others.
                    $this->logger->error('Could not send the reminder', ['room' => $room->getId(), 'user' => $data->getId(), 'exception' => $exception]);
                }
            }
        }
        $message = ['error' => false, 'hinweis' => 'Cron ok', 'Konferenzen' => count($rooms), 'Emails' => $emails];

        return $message;
    }
}
