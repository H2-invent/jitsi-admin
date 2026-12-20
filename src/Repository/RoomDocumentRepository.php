<?php

namespace App\Repository;

use App\Entity\RoomDocument;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RoomDocument>
 */
class RoomDocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RoomDocument::class);
    }

    /**
     * Documents of conferences that ended before the given date.
     *
     * @return RoomDocument[]
     */
    public function findOfConferencesEndedBefore(\DateTimeImmutable $date): array
    {
        return $this->createQueryBuilder('d')
            ->innerJoin('d.room', 'r')
            ->andWhere('r.enddate IS NOT NULL')
            ->andWhere('r.enddate < :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->getResult();
    }
}
