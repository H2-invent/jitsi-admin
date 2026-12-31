<?php

namespace App\Service\Webhook;

use App\Entity\RoomStatus;

class RoomStatusCleanupResult
{
    /**
     * @param RoomStatus[] $closedRoomStatuses
     */
    public function __construct(
        private readonly array $closedRoomStatuses,
        private readonly bool  $dryRun,
    ) {
    }

    /**
     * @return RoomStatus[]
     */
    public function getClosedRoomStatuses(): array
    {
        return $this->closedRoomStatuses;
    }

    public function getClosedCount(): int
    {
        return count($this->closedRoomStatuses);
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }
}
