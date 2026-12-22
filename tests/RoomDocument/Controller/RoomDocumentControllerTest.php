<?php

declare(strict_types=1);

namespace App\Tests\RoomDocument\Controller;

use App\Entity\RoomDocument;
use App\Entity\Repeat;
use App\Entity\Rooms;
use App\Enums\RepeatTypeEnum;
use App\Helper\UidGeneratorHelper;
use App\Entity\User;
use App\Form\Type\RoomDocumentUploadType;
use App\Repository\RoomsRepository;
use App\Repository\UserRepository;
use App\Service\RoomDocumentService;
use App\UtilsHelper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class RoomDocumentControllerTest extends WebTestCase
{
    use MailerAssertionsTrait;

    private const string PDF_CONTENT = "%PDF-1.4\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    private const string STORAGE_SERVICE = 'oneup_flysystem.room_documents_fs_filesystem';

    /**
     * @var string[]
     */
    private array $storedFileNames = [];
    private string $uploadDir;

    protected function setUp(): void
    {
        $this->uploadDir = sys_get_temp_dir() . '/' . md5(uniqid('', true));
        mkdir($this->uploadDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if ($this->storedFileNames !== []) {
            foreach ($this->storedFileNames as $fileName) {
                if ($this->storage()->fileExists($fileName)) {
                    $this->storage()->delete($fileName);
                }
            }
        }
        foreach (glob($this->uploadDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->uploadDir);
        $this->setRoomDocumentsFlag(true);

        parent::tearDown();
    }

    public function testModeratorSeesTheUploadForm(): void
    {
        [$client, $room] = $this->loginModerator();

        $crawler = $client->request('GET', $this->url('room_document_modal', $room));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[name="room_document_upload"]'));
        self::assertCount(1, $crawler->filter('input[type="file"][name="room_document_upload[files][]"]'));
        self::assertCount(1, $crawler->filter('input[type="file"][accept="application/pdf"]'));
        self::assertSelectorExists('#roomDocumentEmpty');

        // The intent field is what tells the two buttons apart; it has to be in the form.
        self::assertSame(
            RoomDocumentUploadType::INTENT_UPLOAD,
            $crawler->filter('input[name="room_document_upload[intent]"]')->attr('value')
        );
        $buttons = $crawler->filter('form[name="room_document_upload"] button');
        self::assertGreaterThanOrEqual(2, $buttons->count());
        $values = [];
        foreach ($buttons as $button) {
            $values[] = $button->getAttribute('value');
        }
        self::assertContains(RoomDocumentUploadType::INTENT_UPLOAD_AND_NOTIFY, $values);
    }

    public function testModeratorUploadsADocument(): void
    {
        [$client, $room] = $this->loginModerator();

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => ['_token' => $this->csrfToken($client, $room)]],
            ['room_document_upload' => ['files' => [$this->pdf('Protokoll.pdf')]]]
        );

        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Documents successfully uploaded', $content);

        $document = $this->singleDocument();
        self::assertSame('Protokoll.pdf', $document->getOriginalName());
        self::assertSame('application/pdf', $document->getMimeType());
        self::assertSame(strlen(self::PDF_CONTENT), $document->getSize());
        self::assertSame($room->getId(), $document->getRoom()?->getId());

        $fileName = $document->getFileName();
        self::assertNotNull($fileName);
        $this->trackStoredFiles();
        self::assertTrue($this->storage()->fileExists($fileName));
        self::assertSame(self::PDF_CONTENT, $this->storage()->read($fileName));
    }

    public function testUploadOfANonPdfIsRejected(): void
    {
        [$client, $room] = $this->loginModerator();
        $path = $this->uploadDir . '/notes.txt';
        file_put_contents($path, "just a text file\n");

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => ['_token' => $this->csrfToken($client, $room)]],
            ['room_document_upload' => ['files' => [new UploadedFile($path, 'notes.txt', 'text/plain', null, true)]]]
        );

        self::assertResponseRedirects();
        $client->followRedirect();
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Only PDF documents are allowed', $content);
        self::assertCount(0, $this->documents());
    }

    public function testUploadThroughDropzoneAnswersJson(): void
    {
        [$client, $room] = $this->loginModerator();

        // Dropzone sends every file of one request as room_document_upload[files][n].
        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => ['_token' => $this->csrfToken($client, $room)]],
            [
                'room_document_upload' => [
                    'files' => [0 => $this->pdf('Protokoll.pdf'), 1 => $this->pdf('Anhang.pdf')],
                ],
            ],
            ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($payload);
        self::assertTrue($payload['ok']);
        self::assertCount(2, $payload['documents']);
        self::assertSame('Protokoll.pdf', $payload['documents'][0]['name']);
        self::assertSame('Anhang.pdf', $payload['documents'][1]['name']);
        self::assertCount(2, $this->documents());
        $this->trackStoredFiles();
    }

    public function testRejectedUploadAnswersJson(): void
    {
        [$client, $room] = $this->loginModerator();
        $path = $this->uploadDir . '/notes.txt';
        file_put_contents($path, "just a text file\n");
        $file = new UploadedFile($path, 'notes.txt', 'text/plain', null, true);

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => ['_token' => $this->csrfToken($client, $room)]],
            ['room_document_upload' => ['files' => [0 => $file]]],
            ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($payload);
        self::assertFalse($payload['ok']);
        self::assertSame('Only PDF documents are allowed', $payload['error']);
        self::assertCount(0, $this->documents());
    }

    public function testDashboardLoadsTheDocumentUploadScript(): void
    {
        $client = static::createClient();
        $client->loginUser($this->room()->getModerator());

        $client->request('GET', $this->dashboardUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('script[src*="documents"]');
    }

    public function testDashboardOffersTheDocumentsModalForACommonRoom(): void
    {
        $client = static::createClient();
        $room = $this->futureRoom();
        $client->loginUser($room->getModerator());

        $client->request('GET', $this->dashboardUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href$="' . $this->url('room_document_modal', $room) . '"]');
    }

    public function testSeriesTermIsDenied(): void
    {
        [$client, $room] = $this->loginModerator();
        $this->markAsSeriesTerm($room);

        $client->request('GET', $this->url('room_document_modal', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testSeriesTermCannotUpload(): void
    {
        [$client, $room] = $this->loginModerator();
        $this->markAsSeriesTerm($room);

        $client->request('POST', $this->url('room_document_upload', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertCount(0, $this->documents());
    }

    public function testSeriesTermHasNoDocumentsEntry(): void
    {
        $client = static::createClient();
        $room = $this->futureRoom();
        $client->loginUser($room->getModerator());
        $this->markAsSeriesTerm($room);

        $client->request('GET', $this->dashboardUrl());

        self::assertResponseIsSuccessful();
        // the room is listed, so the missing entry is not just a missing room card
        self::assertStringContainsString((string) $room->getName(), (string) $client->getResponse()->getContent());
        self::assertSelectorNotExists('a[href$="' . $this->url('room_document_modal', $room) . '"]');
    }

    public function testSeriesPrototypeIsDenied(): void
    {
        [$client, $room] = $this->loginModerator();
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $repeat = new Repeat();
        $repeat->setRepeatType(RepeatTypeEnum::DAILY);
        $repeat->setStartDate(new DateTimeImmutable());
        $manager->persist($repeat);
        $room->setRepeaterProtoype($repeat);
        $manager->flush();

        $client->request('GET', $this->url('room_document_modal', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testScheduleMeetingRoomIsDenied(): void
    {
        $client = static::createClient();
        $room = $this->scheduleMeetingRoom();
        $client->loginUser($room->getModerator());

        $client->request('GET', $this->url('room_document_modal', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testScheduleMeetingRoomHasNoDocumentsEntry(): void
    {
        $client = static::createClient();
        $room = $this->scheduleMeetingRoom();
        $client->loginUser($room->getModerator());

        $client->request('GET', $this->dashboardUrl());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $room->getName(), (string) $client->getResponse()->getContent());
        self::assertSelectorNotExists('a[href$="' . $this->url('room_document_modal', $room) . '"]');
    }

    public function testFeatureFlagHidesTheDocumentsEntry(): void
    {
        $this->setRoomDocumentsFlag(false);
        $client = static::createClient();
        $room = $this->futureRoom();
        $client->loginUser($room->getModerator());

        $client->request('GET', $this->dashboardUrl());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $room->getName(), (string) $client->getResponse()->getContent());
        self::assertSelectorNotExists('a[href$="' . $this->url('room_document_modal', $room) . '"]');
    }

    public function testFeatureFlagDisablesTheRoutes(): void
    {
        $this->setRoomDocumentsFlag(false);
        $client = static::createClient();
        $room = $this->futureRoom();
        $client->loginUser($room->getModerator());

        $client->request('GET', $this->url('room_document_modal', $room));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', $this->url('room_document_upload', $room));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertCount(0, $this->documents());
    }

    public function testParticipantGateAsksForTheEmail(): void
    {
        $client = static::createClient();
        $client->request('GET', $this->participantUrl($this->room()));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="room_document_participant[email]"]');
        self::assertSelectorNotExists('#roomDocumentParticipantList');
    }

    public function testParticipantGateShowsTheDocumentsForAParticipant(): void
    {
        $client = static::createClient();
        $room = $this->room();
        $this->documentFor($room);

        $crawler = $client->request('GET', $this->participantUrl($room));
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('input[name="room_document_participant[_token]"]')->attr('value');
        self::assertNotNull($token);

        $client->request(
            'POST',
            $this->participantUrl($room),
            [
            'room_document_participant' => [
                'email' => $this->participantEmail($room),
                '_token' => $token,
            ],
            ]
        );

        self::assertResponseRedirects($this->participantUrl($room));
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#roomDocumentParticipantList');
        self::assertSelectorNotExists('input[name="room_document_participant[email]"]');
        self::assertStringContainsString('Protokoll.pdf', (string) $client->getResponse()->getContent());
    }

    public function testParticipantGateRejectsAnUnknownEmail(): void
    {
        $client = static::createClient();
        $room = $this->room();
        $this->documentFor($room);

        $crawler = $client->request('GET', $this->participantUrl($room));
        $token = $crawler->filter('input[name="room_document_participant[_token]"]')->attr('value');
        self::assertNotNull($token);

        $client->request(
            'POST',
            $this->participantUrl($room),
            [
            'room_document_participant' => [
                'email' => 'not-a-participant@example.com',
                '_token' => $token,
            ],
            ]
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#roomDocumentParticipantSnack');
        self::assertSelectorNotExists('#roomDocumentParticipantList');
    }

    /**
     * An "open" conference only disables the participant list for joining. The join flow
     * still asks for the e-mail, so the document gate does the same.
     */
    public function testParticipantGateAsksForTheEmailEvenForOpenConferences(): void
    {
        $client = static::createClient();
        $room = $this->room();
        $room->setTotalOpenRooms(true);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->documentFor($room);

        $client->request('GET', $this->participantUrl($room));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="room_document_participant[email]"]');
        self::assertSelectorNotExists('#roomDocumentParticipantList');
    }

    public function testParticipantGateRejectsAnUnknownConference(): void
    {
        $client = static::createClient();
        $url = static::getContainer()->get(UrlGeneratorInterface::class)
            ->generate('room_document_participant', ['uid' => 'there-is-no-such-conference']);

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testParticipantGateIsDisabledByTheFeatureFlag(): void
    {
        $this->setRoomDocumentsFlag(false);
        $client = static::createClient();

        $client->request('GET', $this->participantUrl($this->room()));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testParticipantDownloadsTheDocumentAfterTheEmailMatched(): void
    {
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');
        $this->passGate($client, $room);

        $crawler = $client->request('GET', $this->participantUrl($room));
        $link    = $crawler->selectLink('Protokoll.pdf')->link();
        self::assertStringContainsString('/documents/' . $room->getUid() . '/', $link->getUri());
        $client->click($link);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString(
            'Protokoll.pdf',
            (string) $client->getResponse()->headers->get('Content-Disposition')
        );
        self::assertSame(strlen(self::PDF_CONTENT), (int) $client->getResponse()->headers->get('Content-Length'));
        self::assertNotNull($document->getId());
    }

    public function testParticipantDownloadWithoutTheGateRedirectsToTheGate(): void
    {
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');

        $client->request('GET', $this->downloadUrl($room, $document));

        self::assertResponseRedirects($this->participantUrl($room));
    }

    public function testParticipantDownloadOfAnUnknownDocumentIsNotFound(): void
    {
        $client = static::createClient();
        $room   = $this->room();
        $this->passGate($client, $room);

        $client->request('GET', '/documents/' . $room->getUid() . '/999999');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testParticipantDownloadOfAnotherConferenceIsNotFound(): void
    {
        $client        = static::createClient();
        $room          = $this->room();
        $foreignRoom   = $this->futureRoom();
        $foreignDoc    = $this->uploadedDocumentFor($foreignRoom, 'Fremd.pdf');
        $this->passGate($client, $room);

        $client->request('GET', $this->downloadUrl($room, $foreignDoc));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testParticipantDownloadOfAnOpenConferenceStillNeedsTheGate(): void
    {
        $client = static::createClient();
        $room   = $this->room();
        $room->setTotalOpenRooms(true);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $document = $this->uploadedDocumentFor($room, 'Offen.pdf');

        $client->request('GET', $this->downloadUrl($room, $document));

        self::assertResponseRedirects($this->participantUrl($room));
    }

    public function testParticipantDownloadIsDisabledByTheFeatureFlag(): void
    {
        $this->setRoomDocumentsFlag(false);
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');

        $client->request('GET', $this->downloadUrl($room, $document));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testParticipantDownloadReportsAVanishedFile(): void
    {
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');
        $this->passGate($client, $room);
        static::getContainer()
            ->get('oneup_flysystem.room_documents_fs_filesystem')
            ->delete((string) $document->getFileName());

        $client->request('GET', $this->downloadUrl($room, $document));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testModeratorRemovesADocument(): void
    {
        [$client, $room] = $this->loginModerator();
        $document        = $this->uploadedDocumentFor($room, 'Protokoll.pdf');
        $storedName      = (string) $document->getFileName();
        $storage         = static::getContainer()->get('oneup_flysystem.room_documents_fs_filesystem');
        self::assertTrue($storage->fileExists($storedName));

        $client->request(
            'POST',
            $this->removeUrl($document),
            ['_token' => $this->modalRemoveToken($client, $room, $document)]
        );

        self::assertResponseRedirects();
        self::assertCount(0, $this->documents());
        self::assertFalse($storage->fileExists($storedName));
    }

    public function testRemoveRequiresAValidToken(): void
    {
        [$client, $room] = $this->loginModerator();
        $document        = $this->uploadedDocumentFor($room, 'Protokoll.pdf');

        $client->request('POST', $this->removeUrl($document));

        self::assertResponseRedirects();
        self::assertCount(1, $this->documents());
    }

    public function testAnotherUserCannotRemoveADocument(): void
    {
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');
        $client->loginUser($this->otherUser($room));

        // the token is irrelevant: authorization is checked before it
        $client->request('POST', $this->removeUrl($document), ['_token' => 'not-needed']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertCount(1, $this->documents());
    }

    public function testRemoveIsDisabledByTheFeatureFlag(): void
    {
        $client   = static::createClient();
        $room     = $this->room();
        $document = $this->uploadedDocumentFor($room, 'Protokoll.pdf');
        $this->setRoomDocumentsFlag(false);
        $client->loginUser($room->getModerator());

        $client->request('POST', $this->removeUrl($document), ['_token' => 'not-needed']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertCount(1, $this->documents());
    }

    public function testModeratorInformsTheParticipantsAboutAnUpload(): void
    {
        [$client, $room] = $this->loginModerator();

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => [
                '_token' => $this->csrfToken($client, $room),
                'intent' => RoomDocumentUploadType::INTENT_UPLOAD_AND_NOTIFY,
            ]],
            ['room_document_upload' => ['files' => [$this->pdf('Protokoll.pdf')]]]
        );

        self::assertResponseRedirects();
        // one mail per participant of the conference
        self::assertEmailCount($room->getUser()->count());
        self::assertGreaterThan(0, $room->getUser()->count(), 'Test setup: the conference needs participants');
        $message = self::getMailerMessage();
        self::assertInstanceOf(RawMessage::class, $message);
        self::assertEmailSubjectContains($message, $room->getName());
        self::assertEmailHtmlBodyContains($message, '/documents/' . $room->getUid());
        // the deletion deadline is anchored on the end of the conference, not on today
        $end = $room->getEnddate() ?? $room->getStart();
        self::assertInstanceOf(\DateTimeImmutable::class, $end);
        $retentionDays = (int) self::getContainer()->getParameter('room_document_retention_days');
        $deadline = $end->modify('+' . $retentionDays . ' days');
        self::assertEmailHtmlBodyContains($message, $deadline->format('d.m.Y'));
    }

    public function testUploadingWithoutTheInformButtonSendsNoMail(): void
    {
        [$client, $room] = $this->loginModerator();

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => [
                '_token' => $this->csrfToken($client, $room),
                // Dropzone copies every button of the form into the request, so both
                // arrive with an empty value - only the intent decides what happens.
                'submit' => '',
                'submitAndNotify' => '',
                'intent' => RoomDocumentUploadType::INTENT_UPLOAD,
            ]],
            ['room_document_upload' => ['files' => [$this->pdf('Protokoll.pdf')]]]
        );

        self::assertResponseRedirects();
        self::assertEmailCount(0);
    }

    /**
     * Dropzone's _addFormElementData() copies every input AND button of the form into the
     * request, so both submit buttons arrive with an empty value and Symfony reports both
     * of them as clicked. Without the explicit intent the notify button looked pressed on
     * every upload and every moderator mailed all participants by accident.
     */
    public function testTheActualDropzonePayloadDoesNotNotifyOnAPlainUpload(): void
    {
        [$client, $room] = $this->loginModerator();
        self::assertGreaterThan(0, $room->getUser()->count(), 'Test setup: the conference needs participants');

        $client->request(
            'POST',
            $this->url('room_document_upload', $room),
            ['room_document_upload' => [
                '_token'          => $this->csrfToken($client, $room),
                'submit'          => '',
                'submitAndNotify' => '',
                'intent'          => RoomDocumentUploadType::INTENT_UPLOAD,
            ]],
            ['room_document_upload' => ['files' => [$this->pdf('Protokoll.pdf')]]]
        );

        self::assertResponseRedirects();
        self::assertCount(0, self::getMailerMessages(), 'A plain upload must not notify the participants');
        self::assertCount(1, $this->documents());
    }

    public function testAnotherUserCannotOpenTheModal(): void
    {
        $client = static::createClient();
        $room   = $this->room();
        $client->loginUser($this->otherUser($room));

        $client->request('GET', $this->url('room_document_modal', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAnotherUserCannotUpload(): void
    {
        $client = static::createClient();
        $room   = $this->room();
        $client->loginUser($this->otherUser($room));

        $client->request('POST', $this->url('room_document_upload', $room));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertCount(0, $this->documents());
    }

    /**
     * @return array{KernelBrowser, Rooms}
     */
    private function removeUrl(RoomDocument $document): string
    {
        return static::getContainer()->get(UrlGeneratorInterface::class)->generate(
            'room_document_remove',
            ['document' => $document->getId()]
        );
    }

    /**
     * The token is taken from the rendered modal, so the delete form itself is covered.
     */
    private function modalRemoveToken(KernelBrowser $client, Rooms $room, RoomDocument $document): string
    {
        $crawler = $client->request('GET', $this->url('room_document_modal', $room));
        self::assertResponseIsSuccessful();
        $selector = 'form[action="' . $this->removeUrl($document) . '"] input[name="_token"]';
        $token    = $crawler->filter($selector)->attr('value');
        self::assertNotNull($token);

        return $token;
    }

    private function downloadUrl(Rooms $room, RoomDocument $document): string
    {
        return static::getContainer()->get(UrlGeneratorInterface::class)->generate(
            'room_document_download',
            [
                'uid' => $room->getUid(),
                'document' => $document->getId(),
            ]
        );
    }

    private function uploadedDocumentFor(Rooms $room, string $name): RoomDocument
    {
        $result = static::getContainer()->get(RoomDocumentService::class)->upload($room, [$this->pdf($name)]);
        self::assertTrue($result->isSuccess());

        $document = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(RoomDocument::class)
            ->findOneBy(['room' => $room, 'originalName' => $name]);
        self::assertInstanceOf(RoomDocument::class, $document);

        return $document;
    }

    private function passGate(KernelBrowser $client, Rooms $room): void
    {
        $crawler = $client->request('GET', $this->participantUrl($room));
        $token   = $crawler->filter('input[name="room_document_participant[_token]"]')->attr('value');
        self::assertNotNull($token);

        $client->request(
            'POST',
            $this->participantUrl($room),
            [
                'room_document_participant' => [
                    'email' => $this->participantEmail($room),
                    '_token' => $token,
                ],
            ]
        );

        self::assertResponseRedirects($this->participantUrl($room));
    }

    private function participantUrl(Rooms $room): string
    {
        return static::getContainer()->get(UrlGeneratorInterface::class)
            ->generate('room_document_participant', ['uid' => $room->getUid()]);
    }

    private function participantEmail(Rooms $room): string
    {
        $participant = $room->getUser()->first();
        self::assertInstanceOf(User::class, $participant);
        $email = $participant->getEmail();
        self::assertIsString($email);

        return $email;
    }

    private function documentFor(Rooms $room): RoomDocument
    {
        $manager  = static::getContainer()->get(EntityManagerInterface::class);
        $document = new RoomDocument();
        $document->setRoom($room);
        $document->setOriginalName('Protokoll.pdf');
        $document->setFileName(uniqid('doc_', true) . '.pdf');
        $document->setMimeType('application/pdf');
        $document->setSize(2048);
        $document->setCreatedAt(new DateTimeImmutable());
        $manager->persist($document);
        $manager->flush();

        return $document;
    }

    private function loginModerator(): array
    {
        $client = static::createClient();
        $room   = $this->room();
        $client->loginUser($room->getModerator());

        return [$client, $room];
    }

    private function room(): Rooms
    {
        $room = static::getContainer()->get(RoomsRepository::class)->findOneBy(['name' => 'This is a room with Lobby']);
        self::assertInstanceOf(Rooms::class, $room);

        return $room;
    }

    private function otherUser(Rooms $room): User
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local2.de']);
        self::assertInstanceOf(User::class, $user);
        self::assertFalse(
            UtilsHelper::isAllowedToOrganizeRoom($user, $room),
            'Test setup: this user must not be allowed to manage the conference'
        );

        return $user;
    }

    private function url(string $route, Rooms $room): string
    {
        $roomId = $room->getId();
        self::assertNotNull($roomId);

        return static::getContainer()->get(UrlGeneratorInterface::class)->generate($route, ['room' => $roomId]);
    }

    private function csrfToken(KernelBrowser $client, Rooms $room): string
    {
        $crawler = $client->request('GET', $this->url('room_document_modal', $room));
        self::assertResponseIsSuccessful();
        $selector = 'form[name="room_document_upload"] input[name="room_document_upload[_token]"]';
        $token    = $crawler->filter($selector)->attr('value');
        self::assertNotNull($token);

        return $token;
    }

    private function pdf(string $name): UploadedFile
    {
        $path = $this->uploadDir . '/' . $name;
        file_put_contents($path, self::PDF_CONTENT);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function setRoomDocumentsFlag(bool $enabled): void
    {
        $value = $enabled ? '1' : '0';
        $_ENV['LAF_ROOM_DOCUMENTS_FUNCTION'] = $value;
        $_SERVER['LAF_ROOM_DOCUMENTS_FUNCTION'] = $value;
        putenv('LAF_ROOM_DOCUMENTS_FUNCTION=' . $value);
    }

    private function futureRoom(): Rooms
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $template = $this->room();
        $moderator = $template->getModerator();
        self::assertInstanceOf(User::class, $moderator);

        $room = new Rooms();
        $room->setTimeZone('Europe/Berlin');
        $room->setName('Room with documents ' . uniqid());
        $room->setModerator($moderator);
        $room->setCreator($moderator);
        $room->setDuration(60);
        $room->setSequence(0);
        $room->setStart(new DateTimeImmutable('+1 hour'));
        $room->setEnddate(new DateTimeImmutable('+2 hours'));
        $room->setUid(UidGeneratorHelper::generate());
        $room->setUidReal(UidGeneratorHelper::generate());
        $room->setSlug('documents_test');
        $room->setServer($template->getServer());
        $room->setScheduleMeeting(false);
        $room->addUser($moderator);
        $manager->persist($room);
        $manager->flush();

        return $room;
    }

    private function markAsSeriesTerm(Rooms $room): void
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $repeat = new Repeat();
        $repeat->setRepeatType(RepeatTypeEnum::DAILY);
        $repeat->setStartDate(new DateTimeImmutable());
        $manager->persist($repeat);
        $room->setRepeater($repeat);
        $manager->flush();
    }

    private function scheduleMeetingRoom(): Rooms
    {
        $room = static::getContainer()->get(RoomsRepository::class)->findOneBy(['scheduleMeeting' => true]);
        self::assertInstanceOf(Rooms::class, $room);

        return $room;
    }

    private function dashboardUrl(): string
    {
        return static::getContainer()->get(UrlGeneratorInterface::class)->generate('dashboard');
    }

    private function trackStoredFiles(): void
    {
        foreach ($this->documents() as $document) {
            $fileName = $document->getFileName();
            if ($fileName !== null) {
                $this->storedFileNames[] = $fileName;
            }
        }
    }

    private function storage(): FilesystemOperator
    {
        $storage = static::getContainer()->get(self::STORAGE_SERVICE);
        self::assertInstanceOf(FilesystemOperator::class, $storage);

        return $storage;
    }

    /**
     * @return RoomDocument[]
     */
    private function documents(): array
    {
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(RoomDocument::class);

        return $repository->findAll();
    }

    private function singleDocument(): RoomDocument
    {
        $repository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(RoomDocument::class);
        $document   = $repository->findOneBy([]);
        self::assertInstanceOf(RoomDocument::class, $document);

        return $document;
    }
}
