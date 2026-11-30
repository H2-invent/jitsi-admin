<?php

namespace App\Tests\Reminder;

use App\Entity\Rooms;
use App\Repository\NotificationRepository;
use App\Service\ReminderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ReminderServiceTest extends WebTestCase
{
    public function testHasNotification(): void
    {
        $client = static::createClient();
        $this->refillReminderWindow();
        $reminderTest = self::getContainer()->get(ReminderService::class);
        $res = $reminderTest->sendReminder(null);
        $this->assertEquals(10, $res['Konferenzen']);
        $this->assertEquals(30, $res['Emails']);
        $this->assertEquals('Cron ok', $res['hinweis']);
        $this->assertEquals(false, $res['error']);
    }
    public function testHasNotificationwithFilter(): void
    {
        $client = static::createClient();
        $this->refillReminderWindow();
        $reminderTest = self::getContainer()->get(ReminderService::class);
        $res = $reminderTest->sendReminder([null]);
        $this->assertEquals(5, $res['Konferenzen']);
        $this->assertEquals(15, $res['Emails']);
        $this->assertEquals('Cron ok', $res['hinweis']);
        $this->assertEquals(false, $res['error']);
    }
    public function testHasNotificationwithFilterLocalhost(): void
    {
        $client = static::createClient();
        $this->refillReminderWindow();
        $reminderTest = self::getContainer()->get(ReminderService::class);
        $res = $reminderTest->sendReminder(['http://localhost:8000']);
        $this->assertEquals(5, $res['Konferenzen']);
        $this->assertEquals(15, $res['Emails']);
        $this->assertEquals('Cron ok', $res['hinweis']);
        $this->assertEquals(false, $res['error']);
    }

    /**
     * Moves the reminder rooms RoomFixture created back into the window the service selects on.
     * Nothing is created here: only start and end of the existing rooms are shifted.
     *
     * Why that is needed: RoomFixture creates its reminder rooms relative to the time the fixtures
     * are loaded - two rooms at offset 0 and then one room per minute up to offset 39 minutes,
     * alternating between the hostUrl 'http://localhost:8000' (odd offsets) and a null hostUrl (even
     * offsets). ReminderService only selects rooms whose startUtc lies inside now..now + 10 minutes,
     * and composer test loads the fixtures once before the whole test suite runs.
     *
     * The 10 rooms these tests expect are therefore only inside that window during roughly the
     * first 30 minutes after the fixture load. As soon as the suite needs longer than that to
     * reach this test, the sliding window has moved past the end of the series, fewer rooms are
     * selected and the assertions fail with '9 matches expected 10' - which is what happened on
     * the GitHub runner.
     *
     * Re-basing the series onto the current time recreates the state a freshly loaded fixture
     * provides, so the assertions keep verifying the 10 minute window of the service without
     * depending on how long the suite has been running.
     */
    private function refillReminderWindow(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $qb = $em->getRepository(Rooms::class)->createQueryBuilder('rooms');
        /** @var Rooms[] $rooms */
        $rooms = $qb->where(
            $qb->expr()->orX(
                $qb->expr()->like('rooms.name', ':online'),
                $qb->expr()->like('rooms.name', ':amerika'),
                $qb->expr()->eq('rooms.name', ':noRight')
            )
        )
            ->andWhere('rooms.startUtc IS NOT NULL')
            ->orderBy('rooms.startUtc', 'ASC')
            ->setParameter('online', 'TestMeeting:%')
            ->setParameter('amerika', 'TestMeeting_Amerika:%')
            ->setParameter('noRight', 'No Right')
            ->getQuery()
            ->getResult();

        if ($rooms === []) {
            self::fail('RoomFixture did not create the reminder rooms');
        }

        // startUtc and not start: Doctrine hydrates the naive start column in the default PHP time
        // zone, while Rooms::setUTCTime() interprets it in the time zone of the room. For the
        // America/Adak rooms of the fixture those differ by 11 hours, so taking the reference from
        // getStart() would shift the series straight out of the window. startUtc is the UTC instant
        // the service queries on and has no such ambiguity.
        $first = $rooms[0]->getStartUtc();
        if ($first === null) {
            self::fail('the first reminder room has no startUtc');
        }

        // 30 seconds and not the exact current time on purpose: the window of the service is an
        // open interval (startUtc > now and startUtc < now + 10 minutes), so anchoring the series
        // 30 seconds in the past keeps all 10 rooms of it inside that window.
        $shift = (new \DateTimeImmutable('-30 seconds'))->getTimestamp() - $first->getTimestamp();

        foreach ($rooms as $room) {
            $start = $room->getStart();
            $end   = $room->getEnddate();
            if ($start === null || $end === null) {
                continue;
            }
            // setStart() and setEnddate() also recalculate startUtc/endDateUtc, which is what
            // the service queries on.
            $room->setStart($start->modify(sprintf('%d seconds', $shift)));
            $room->setEnddate($end->modify(sprintf('%d seconds', $shift)));
        }

        $em->flush();
    }
}
