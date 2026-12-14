<?php

namespace App\Tests\Deputy\Controller;

use App\Entity\Deputy;
use App\Entity\Rooms;
use App\Entity\User;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A private conference of the moderator can be opened for single deputies: the released deputy
 * handles it like a conference he created himself, every other deputy keeps the read-only view.
 */
class DeputyOpenRoomControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $master;
    private User $deputy;
    private User $otherDeputy;

    public function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $userRepo = self::getContainer()->get(UserRepository::class);
        $this->master = $userRepo->findOneBy(['email' => 'test@local.de']);
        $this->deputy = $userRepo->findOneBy(['email' => 'test@local2.de']);
        $this->otherDeputy = $userRepo->findOneBy(['email' => 'test@local3.de']);
        self::assertNotNull($this->master);
        self::assertNotNull($this->deputy);
        self::assertNotNull($this->otherDeputy);
    }

    public function testOpenPrivateConferenceIsHandledByTheDeputy(): void
    {
        $room = $this->createPrivateConference('private conference opened for deputy');
        $this->openForDeputy($room, $this->deputy);

        $this->client->loginUser($this->deputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        self::assertResponseIsSuccessful();

        $card = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertEquals(1, $card->count());
        self::assertStringNotContainsString('Private Konferenz', $card->text(), 'The deputy does not see it as private anymore');
        self::assertEquals(1, $crawler->filter('#room_card' . $room->getUidReal() . ' .moderator-edit')->count());

        $crawler = $this->client->request('GET', '/room/new?id=' . $room->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        self::assertFalse($form->has('room[moderator]'));
        $form['room[duration]'] = '45';
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        $crawler = $this->client->request('GET', '/room/dashboard');
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Die Konferenz wurde erfolgreich bearbeitet")')->count());

        $roomRepo = self::getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->find($room->getId());
        self::assertEquals(45, $room->getDuration());
        self::assertEquals($this->master->getId(), $room->getCreator()->getId(), 'The moderator stays the creator');
        self::assertEquals($this->master->getId(), $room->getModerator()->getId());
    }

    public function testPrivateConferenceStaysReadOnlyForTheDeputy(): void
    {
        $room = $this->createPrivateConference('private conference without release');
        $this->getDeputyRelation($this->deputy);

        $this->client->loginUser($this->deputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        self::assertResponseIsSuccessful();

        $card = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertEquals(1, $card->count());
        self::assertStringContainsString('Private Konferenz', $card->text());
        self::assertEquals(0, $crawler->filter('#room_card' . $room->getUidReal() . ' .moderator-edit')->count());

        $this->client->request('GET', '/room/new?id=' . $room->getId());
        $this->assertDenied();
    }

    public function testReleasedConferenceStaysReadOnlyForAnotherDeputy(): void
    {
        $room = $this->createPrivateConference('private conference released for one deputy');
        $this->openForDeputy($room, $this->deputy);
        $this->getDeputyRelation($this->otherDeputy);

        $this->client->loginUser($this->otherDeputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        self::assertResponseIsSuccessful();

        $card = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertEquals(1, $card->count());
        self::assertStringContainsString('Private Konferenz', $card->text());
        self::assertEquals(0, $crawler->filter('#room_card' . $room->getUidReal() . ' .moderator-edit')->count());

        $this->client->request('GET', '/room/new?id=' . $room->getId());
        $this->assertDenied();
    }

    public function testOrganizerReleasesHisPrivateConferenceInTheEditForm(): void
    {
        $room     = $this->createPrivateConference('private conference released in the form');
        $relation = $this->getDeputyRelation($this->deputy);

        $this->client->loginUser($this->master);
        $crawler = $this->client->request('GET', '/room/new?id=' . $room->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        self::assertTrue($form->has('room[allowedDeputies]'), 'The organizer selects his deputies in the edit form');
        $form['room[allowedDeputies]'] = [(string)$relation->getId()];
        $this->client->submit($form);
        self::assertResponseIsSuccessful();

        $room = self::getContainer()->get(RoomsRepository::class)->find($room->getId());
        self::assertEquals(1, $room->getAllowedDeputies()->count());

        $this->client->loginUser($this->deputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        self::assertResponseIsSuccessful();
        $card = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertEquals(1, $card->count());
        self::assertStringNotContainsString('Private Konferenz', $card->text(), 'The released deputy handles it like his own');
    }

    public function testOrganizerTakesTheReleaseBack(): void
    {
        $room = $this->createPrivateConference('private conference released and taken back');
        $this->openForDeputy($room, $this->deputy);

        $this->client->loginUser($this->master);
        $crawler = $this->client->request('GET', '/room/new?id=' . $room->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        $form['room[allowedDeputies]'] = [];
        $this->client->submit($form);
        self::assertResponseIsSuccessful();

        $room = self::getContainer()->get(RoomsRepository::class)->find($room->getId());
        self::assertEquals(0, $room->getAllowedDeputies()->count(), 'The deselected deputy lost the conference');

        $this->client->loginUser($this->deputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        $card    = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertStringContainsString('Private Konferenz', $card->text());
    }

    public function testDeputyDoesNotReleaseTheConferenceForAnotherDeputy(): void
    {
        $room          = $this->createPrivateConference('private conference released for one deputy');
        $this->openForDeputy($room, $this->deputy);
        $otherRelation = $this->getDeputyRelation($this->otherDeputy);

        $this->client->loginUser($this->deputy);
        $crawler = $this->client->request('GET', '/room/new?id=' . $room->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Speichern')->form();
        self::assertFalse($form->has('room[allowedDeputies]'), 'Only the organizer hands out the conference');

        // a forged payload: the field is not part of the form, so it is posted around it
        $data                            = $form->getPhpValues();
        $data['room']['duration']        = '30';
        $data['room']['allowedDeputies'] = [(string)$otherRelation->getId()];
        $this->client->request('POST', $form->getUri(), $data);
        self::assertResponseIsSuccessful();

        $room = self::getContainer()->get(RoomsRepository::class)->find($room->getId());
        self::assertEquals(30, $room->getDuration(), 'The deputy still edits the conference');
        self::assertEquals(1, $room->getAllowedDeputies()->count(), 'but does not hand it to another deputy');

        $this->client->loginUser($this->otherDeputy);
        $crawler = $this->client->request('GET', '/room/dashboard');
        $card    = $crawler->filter('#room_card' . $room->getUidReal());
        self::assertStringContainsString('Private Konferenz', $card->text());
    }

    /**
     * Creates a conference of the moderator himself, i.e. one that is private for his deputies.
     */
    private function createPrivateConference(string $name): Rooms
    {
        $this->client->loginUser($this->master);
        $server = $this->master->getServers()->toArray()[0];

        $crawler = $this->client->request('GET', '/room/new');
        $form = $crawler->selectButton('Speichern')->form();
        $form['room[server]'] = $server->getId();
        if ($form->has('room[moderator]')) {
            $form['room[moderator]'] = $this->master->getId();
        }
        $form['room[name]'] = $name;
        $form['room[start]'] = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $form['room[duration]'] = '60';
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        $roomRepo = self::getContainer()->get(RoomsRepository::class);
        $room = $roomRepo->findOneBy(['name' => $name]);
        self::assertNotNull($room);
        self::assertEquals($this->master->getId(), $room->getCreator()->getId());
        self::assertEquals($this->master->getId(), $room->getModerator()->getId());

        return $room;
    }

    /**
     * Opens the conference for a single deputy. The room is loaded again from the container that is
     * current after the last request, otherwise it belongs to a closed EntityManager.
     */
    private function openForDeputy(Rooms $room, User $deputy): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $room = $em->getRepository(Rooms::class)->find($room->getId());
        $room->addAllowedDeputy($this->getDeputyRelation($deputy, $em));
        $em->flush();
    }

    private function getDeputyRelation(User $deputy, ?EntityManagerInterface $em = null): Deputy
    {
        $em = $em ?? self::getContainer()->get(EntityManagerInterface::class);
        $master = $em->getRepository(User::class)->find($this->master->getId());
        $deputy = $em->getRepository(User::class)->find($deputy->getId());
        $relation = $em->getRepository(Deputy::class)->findOneBy(['manager' => $master, 'deputy' => $deputy]);
        if ($relation === null) {
            $relation = new Deputy();
            $relation->setManager($master)
                ->setDeputy($deputy)
                ->setIsFromLdap(false)
                ->setCreatedAt(new \DateTimeImmutable());
            $em->persist($relation);
            $em->flush();
        }

        return $relation;
    }

    private function assertDenied(): void
    {
        self::assertResponseRedirects('/room/dashboard');
        $crawler = $this->client->followRedirect();
        self::assertEquals(1, $crawler->filter('.snackbar:contains("Keine Berechtigung")')->count());
    }
}
