<?php

namespace App\Service\Webhook;

use App\Entity\RoomStatus;
use App\Repository\RoomStatusRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Closes room statuses that were never closed by a Jitsi event sync.
 *
 * The event sync is the only writer of RoomStatus::destroyed, so a lost webhook leaves the
 * room open forever. This service is the safety net: it closes every status of a room that is
 * over for longer than the grace period and releases the participants still marked as in room.
 */
class RoomStatusCleanupService
{
    public const REASON = 'Room status closed by the room status cleanup';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface        $logger,
    ) {
    }

    /**
     * @param int         $graceMinutes grace period after the end of the room, in minutes
     * @param bool        $includeRoomsWithoutEndDate also close persistant rooms with no participant left
     * @param bool        $dryRun report only, change nothing
     * @param string|null $roomUid restrict the cleanup to the room with this uid
     */
    public function cleanup(
        int $graceMinutes = 1440,
        bool $includeRoomsWithoutEndDate = false,
        bool $dryRun = true,
        ?string $roomUid = null,
    ): RoomStatusCleanupResult {
        /** @var RoomStatusRepository $repository */
        $repository    = $this->em->getRepository(RoomStatus::class);
        $grace         = new \DateTimeImmutable('-' . $graceMinutes . ' minutes');
        $staleStatuses = $roomUid !== null
            ? $repository->findOpenByRoomUid($roomUid)
            : $repository->findStaleOpenStatuses($grace, $includeRoomsWithoutEndDate);

        if ($dryRun) {
            return new RoomStatusCleanupResult($staleStatuses, true);
        }

        $now = new \DateTimeImmutable();
        foreach ($staleStatuses as $roomStatus) {
            $roomStatus->setDestroyed(true)
                ->setDestroyedAt($now)
                ->setUpdatedAt($now);
            $this->em->persist($roomStatus);

            foreach ($repository->findParticipantsInRoom($roomStatus) as $participant) {
                $participant->setLeftRoomAt($now)
                    ->setInRoom(false);
                $this->em->persist($participant);
            }

            $this->logger->warning(
                self::REASON,
                [
                'roomStatusId' => $roomStatus->getId(),
                'jitsiRoomId'  => $roomStatus->getJitsiRoomId(),
                'roomUid'      => $roomStatus->getRoom()?->getUid(),
                'graceMinutes' => $graceMinutes,
                ]
            );
        }
        $this->em->flush();

        return new RoomStatusCleanupResult($staleStatuses, false);
    }
}
