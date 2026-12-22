<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\RoomDocument;
use App\Entity\Rooms;
use App\Form\Type\RoomDocumentParticipantType;
use App\Form\Type\RoomDocumentUploadType;
use App\Helper\JitsiAdminController;
use App\Service\JoinService;
use App\Service\RoomDocumentNotificationService;
use App\Service\RoomDocumentService;
use App\Service\Theme\ThemeService;
use App\UtilsHelper;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class RoomDocumentController extends JitsiAdminController
{
    public function __construct(
        ManagerRegistry                      $managerRegistry,
        TranslatorInterface                  $translator,
        LoggerInterface                      $logger,
        ParameterBagInterface                $parameterBag,
        private readonly RoomDocumentService $roomDocumentService,
        private readonly ThemeService        $themeService,
    ) {
        parent::__construct($managerRegistry, $translator, $logger, $parameterBag);
    }

    #[Route(path: '/room/documents/modal/{room}', name: 'room_document_modal', methods: ['GET'])]
    public function modal(Rooms $room): Response
    {
        $this->denyUnlessDocumentsAllowed($room);

        return $this->render(
            'room_document/modal.html.twig',
            [
                'room' => $room,
                'form' => $this->uploadForm($room)->createView(),
            ]
        );
    }

    #[Route(path: '/room/documents/upload/{room}', name: 'room_document_upload', methods: ['POST'])]
    public function upload(
        Rooms $room,
        Request $request,
        RoomDocumentService $roomDocumentService,
        RoomDocumentNotificationService $roomDocumentNotificationService
    ): Response {
        $this->denyUnlessDocumentsAllowed($room);

        $isUpload = $request->isXmlHttpRequest();

        $form = $this->uploadForm($room);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->respond($isUpload, false, 'The upload could not be processed');
        }

        $result = $this->roomDocumentService->upload($room, $this->uploadedFiles($form));
        if (!$result->isSuccess()) {
            return $this->respond($isUpload, false, (string) $result->getErrorType()->value);
        }

        $documents = [];
        $uploadedDocuments = $result->getData();
        foreach (is_array($uploadedDocuments) ? $uploadedDocuments : [] as $uploadedDocument) {
            if (!$uploadedDocument instanceof RoomDocument) {
                continue;
            }
            $documents[] = [
                'name' => $uploadedDocument->getOriginalName(),
                'size' => $uploadedDocument->getSize(),
            ];
        }

        if ($this->wantsNotification($form)) {
            $roomDocumentNotificationService->notifyParticipants($room);
        }

        return $this->respond($isUpload, true, 'Documents successfully uploaded', $documents);
    }

    #[Route(path: '/room/documents/remove/{document}', name: 'room_document_remove', methods: ['POST'])]
    public function remove(RoomDocument $document, Request $request): Response
    {
        $room = $document->getRoom();
        if (!$room) {
            throw new NotFoundHttpException('This document does not exist');
        }
        $this->denyUnlessDocumentsAllowed($room);

        $isAjax = $request->isXmlHttpRequest();
        if (!$this->isCsrfTokenValid('room_document_remove' . $document->getId(), (string) $request->get('_token'))) {
            return $this->respond($isAjax, false, 'The document could not be deleted');
        }

        $result = $this->roomDocumentService->delete($document);
        if (!$result->isSuccess()) {
            return $this->respond($isAjax, false, (string) $result->getErrorType()->value);
        }

        return $this->respond($isAjax, true, 'Document successfully deleted');
    }

    #[Route(path: '/documents/{uid}', name: 'room_document_participant', methods: ['GET', 'POST'])]
    public function participant(Request $request, string $uid, JoinService $joinService): Response
    {
        if (!$this->themeService->getApplicationProperties('LAF_ROOM_DOCUMENTS_FUNCTION')) {
            // Anonymous visitors must not be bounced to the login page for a feature
            // that does not exist on this installation.
            throw new NotFoundHttpException('This function is not allowed here');
        }

        $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uid' => $uid]);
        if (!$room) {
            throw new NotFoundHttpException('This conference does not exist');
        }

        $session = $request->getSession();
        $snack = null;

        $form = $this->createForm(RoomDocumentParticipantType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $email */
            $email = $form->get('email')->getData();
            if ($joinService->isParticipant($room, $email)) {
                $session->set($this->accessKey($room), $email);

                return $this->redirectToRoute('room_document_participant', ['uid' => $uid]);
            }

            // Same wording as the join flow, so it is already translated everywhere.
            $snack = $this->translator->trans(
                'Fehler: Ihre E-Mail-Adresse ist nicht in der Teilnehmendenliste!'
                . ' Bitte kontaktieren Sie den Moderator, damit dieser Sie zu der Konferenz einlädt.'
            );
        }

        $hasAccess = $session->get($this->accessKey($room)) !== null;

        return $this->render(
            'room_document/participant.html.twig',
            [
                'room' => $room,
                'form' => $form->createView(),
                'hasAccess' => $hasAccess,
                'snack' => $snack,
                'documents' => $hasAccess ? $room->getDocuments() : [],
            ]
        );
    }

    #[Route(
        path: '/documents/{uid}/{document}',
        name: 'room_document_download',
        methods: ['GET'],
        requirements: ['document' => '\\d+']
    )]
    public function download(
        Request $request,
        string $uid,
        int $document,
        RoomDocumentService $roomDocumentService
    ): Response {
        if (!$this->themeService->getApplicationProperties('LAF_ROOM_DOCUMENTS_FUNCTION')) {
            throw new NotFoundHttpException('This function is not allowed here');
        }

        $room = $this->doctrine->getRepository(Rooms::class)->findOneBy(['uid' => $uid]);
        if (!$room) {
            throw new NotFoundHttpException('This conference does not exist');
        }

        $documentEntity = $this->doctrine->getRepository(RoomDocument::class)->find($document);
        if (!$documentEntity || $documentEntity->getRoom()?->getId() !== $room->getId()) {
            throw new NotFoundHttpException('This document does not exist');
        }

        // The gate is the only way in, exactly like in the join flow: an "open"
        // conference does not lift the participant list for its documents.
        $hasAccess = $request->getSession()->get($this->accessKey($room)) !== null;
        if (!$hasAccess) {
            // The visitor did not pass the gate yet, so send them there instead of a bare error.
            return $this->redirectToRoute('room_document_participant', ['uid' => $uid]);
        }

        $stream = $roomDocumentService->readStream($documentEntity)->getData();
        if (!is_resource($stream)) {
            throw new NotFoundHttpException('The document is no longer available');
        }

        $response = new StreamedResponse();
        $response->setCallback(
            function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            }
        );
        $response->headers->set('Content-Type', $documentEntity->getMimeType() ?? 'application/pdf');
        $response->headers->set(
            'Content-Disposition',
            HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                $documentEntity->getOriginalName() ?? 'document.pdf'
            )
        );
        $size = $documentEntity->getSize();
        if ($size !== null) {
            $response->headers->set('Content-Length', (string) $size);
        }

        return $response;
    }

    /**
     * The gate remembers only the conference access of this browser session; the
     * document download reads it back.
     */
    private function accessKey(Rooms $room): string
    {
        return 'roomDocumentsAccess_' . $room->getId();
    }

    /**
     * @param array<int, array{name: string, size: int}> $documents
     */
    private function respond(bool $isAjax, bool $success, string $message, array $documents = []): Response
    {
        if ($isAjax) {
            $payload = ['ok' => $success, 'documents' => $documents];
            if (!$success) {
                $payload['error'] = $message;
            }

            return $this->json($payload);
        }

        $this->addFlash($success ? 'success' : 'danger', $message);

        return $this->redirectToRoute('dashboard');
    }

    private function denyUnlessDocumentsAllowed(Rooms $room): void
    {
        if (!$this->themeService->getApplicationProperties('LAF_ROOM_DOCUMENTS_FUNCTION')) {
            throw $this->createAccessDeniedException();
        }

        // The documents of a series are provided elsewhere, so neither its terms
        // nor its prototype offer any.
        $isSeries = $room->getRepeater() !== null || $room->getRepeaterProtoype() !== null;
        $isScheduleMeeting = $room->getScheduleMeeting() === true;
        if ($isSeries || $isScheduleMeeting) {
            throw new AccessDeniedHttpException('Documents are not available for series conferences.');
        }

        if (!UtilsHelper::isAllowedToOrganizeRoom($this->getUser(), $room)) {
            throw new AccessDeniedHttpException('You are not allowed to manage the documents of this conference.');
        }
    }

    /**
     * Dropzone copies every button of the form into the upload request, so both submit
     * buttons arrive with an empty value and {@see SubmitButton::isClicked()} reports
     * both of them as pressed. The explicit intent field is what tells them apart.
     *
     * @param FormInterface<array<string, mixed>> $form
     */
    private function wantsNotification(FormInterface $form): bool
    {
        if (!$form->has('intent')) {
            return false;
        }

        return $form->get('intent')->getData() === RoomDocumentUploadType::INTENT_UPLOAD_AND_NOTIFY;
    }

    /**
     * @return FormInterface<array<string, mixed>>
     */
    private function uploadForm(Rooms $room): FormInterface
    {
        return $this->createForm(
            RoomDocumentUploadType::class,
            null,
            [
                'action' => $this->generateUrl('room_document_upload', ['room' => $room->getId()]),
            ]
        );
    }

    /**
     * @param FormInterface<array<string, mixed>> $form
     *
     * @return UploadedFile[]
     */
    private function uploadedFiles(FormInterface $form): array
    {
        $files = $form->get('files')->getData();
        if (!is_array($files)) {
            return [];
        }

        return array_values(
            array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile)
        );
    }
}
