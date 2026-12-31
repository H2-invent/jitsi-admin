<?php

namespace App\Repository;

use App\Entity\Rooms;
use App\Entity\RoomStatus;
use App\Entity\RoomStatusParticipant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RoomStatus>
 */
class RoomStatusRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RoomStatus::class);
    }

    // /**
    //  * @return RoomStatus[] Returns an array of RoomStatus objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('r.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?RoomStatus
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
    public function findCreatedRooms(Rooms $rooms): ?RoomStatus
    {
        $qb = $this->createQueryBuilder('r');

        return $qb->andWhere($qb->expr()->isNull('r.destroyed'))
            ->innerJoin('r.room', 'room')
            ->andWhere('room =:room')
            ->setParameter('room', $rooms)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findCreatedRoomsbyJitsiId(string $jitsiId): ?RoomStatus
    {
        $id = explode('@', strrev($jitsiId), 2);
        $id = strrev($id[sizeof($id) - 1]);
        $qb = $this->createQueryBuilder('r');

        return $qb->andWhere($qb->expr()->isNull('r.destroyed'))
            ->andWhere('r.jitsiRoomId LIKE :jitsiid')
            ->setParameter('jitsiid', '%' . addcslashes($id, '%_') . '%')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findRoomStatusByUid(string $uid): ?RoomStatus
    {
        $qb = $this->createQueryBuilder('r');

        return $qb
            ->andWhere('r.jitsiRoomId LIKE :uid')
            ->setParameter('uid', '%' . $uid . '%')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Open room statuses of rooms that are over since more than the given grace period.
     *
     * Rooms without an end date (persistant rooms) are only selected when $includeRoomsWithoutEndDate is true;
     * the ones with participants still marked as in room are then no longer counted as open.
     *
     * @return RoomStatus[]
     */
    public function findStaleOpenStatuses(\DateTimeImmutable $grace, bool $includeRoomsWithoutEndDate = false): array
    {
        $qb = $this->createQueryBuilder('r');
        $qb->innerJoin('r.room', 'room')
            ->andWhere($qb->expr()->isNull('r.destroyed'))
            ->setParameter('grace', $grace);

        $endDatePassed   = $qb->expr()->andX(
            $qb->expr()->isNotNull('room.endDateUtc'),
            $qb->expr()->lte('room.endDateUtc', ':grace'),
        );
        $withoutEndDate  = $qb->expr()->andX(
            $qb->expr()->isNull('room.endDateUtc'),
            $qb->expr()->lte('r.RoomCreatedAt', ':grace'),
            $qb->expr()->not(
                $qb->expr()->exists(
                    'SELECT participant.id FROM ' . RoomStatusParticipant::class . ' participant
                     WHERE participant.roomStatus = r.id AND participant.inRoom = true'
                )
            ),
        );

        if ($includeRoomsWithoutEndDate) {
            $qb->andWhere($qb->expr()->orX($endDatePassed, $withoutEndDate));
        } else {
            $qb->andWhere($endDatePassed);
        }

        $qb->orderBy('r.id', 'ASC');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param string $uid
     * @return RoomStatus[]
     */
    public function findOpenByRoomUid(string $uid): array
    {
        $qb = $this->createQueryBuilder('r');

        return $qb->innerJoin('r.room', 'room')
            ->andWhere($qb->expr()->isNull('r.destroyed'))
            ->andWhere('room.uid LIKE :uid')
            ->setParameter('uid', '%' . addcslashes($uid, '%_') . '%')
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Participants that are still marked as being in the room.
     *
     * Loaded through a query on purpose: the inverse collection of an already managed RoomStatus is
     * not updated by RoomStatusParticipant::setRoomStatus(), so it can be empty within the same request.
     *
     * @return RoomStatusParticipant[]
     */
    public function findParticipantsInRoom(RoomStatus $roomStatus): array
    {
        return $this->getEntityManager()
            ->getRepository(RoomStatusParticipant::class)
            ->createQueryBuilder('participant')
            ->andWhere('participant.roomStatus = :roomStatus')
            ->andWhere('participant.inRoom = true')
            ->setParameter('roomStatus', $roomStatus)
            ->getQuery()
            ->getResult();
    }
}
