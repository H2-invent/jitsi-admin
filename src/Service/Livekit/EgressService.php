<?php

namespace App\Service\Livekit;

use Agence104\LiveKit\EgressServiceClient;
use App\Entity\Recording;
use App\Entity\Rooms;
use App\Entity\User;
use App\Helper\UidGeneratorHelper;
use App\Repository\RecordingRepository;
use App\Service\LivekitRoomNameGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Livekit\EncodedFileOutput;
use Livekit\EncodedFileType;
use Psr\Log\LoggerInterface;

class EgressService
{
    public function __construct(
        private readonly RecordingRepository      $recordingRepository,
        private readonly EntityManagerInterface   $entityManager,
        private readonly LoggerInterface          $logger,
        private readonly LivekitRoomNameGenerator $livekitRoomNameGenerator,
    ) {
    }

    /**
     * @return array{error: bool, message?: string, recordingId?: string|null}
     */
    public function startEgress(Rooms $rooms, User $user, string $template): array
    {
        $recording = $this->recordingRepository->findOneBy(['room' => $rooms, 'user' => $user]);
        if (!$recording) {
            $recording = new Recording();
            $recording->setRoom($rooms)
                ->setUser($user)
                ->setUid(UidGeneratorHelper::generate())
                ->setCreatedAt(new \DateTimeImmutable());

            try {
                $egressClient = new EgressServiceClient(
                    'https://' . $rooms->getServer()->getUrl(),
                    $rooms->getServer()->getAppId(),
                    $rooms->getServer()->getAppSecret()
                );
                $res          = $egressClient->startRoomCompositeEgress(
                    $this->livekitRoomNameGenerator->getLiveKitName($recording->getRoom()),
                    $template,
                    new EncodedFileOutput()
                        ->setFilepath('/out/' . $recording->getUid() . '.mp4')
                        ->setFileType(EncodedFileType::MP4)
                );

                $recording->setRecordingId($res->getEgressId());
                $this->entityManager->persist($recording);
                $this->entityManager->flush();
            } catch (\Throwable $exception) {
                $this->logger->error('Could not start the recording', ['room' => $rooms->getId(), 'exception' => $exception]);

                return ['error' => true, 'message' => 'Could not start the recording'];
            }

            $this->logger->debug('Recording started ', [$recording]);
            return ['error' => false, 'recordingId' => $recording->getRecordingId()];
        }

        $this->logger->debug('Recording already exists', [$rooms]);
        return ['error' => true, 'message' => 'Recording already exists'];
    }

    public function stopAllEgress(?Rooms $rooms): void
    {
        if ($rooms) {
            try {
                foreach ($rooms->getLiveKitRecordings() as $liveKitRecording) {
                    if ($liveKitRecording->getUser()) {
                        $this->stopEgress($liveKitRecording);
                    }
                }
            } catch (\Throwable $exception) {
                $this->logger->error('Could not stop all recordings', ['room' => $rooms->getId(), 'exception' => $exception]);
            }
        }
    }

    /**
     * @return array{error: bool, message?: string}
     */
    public function stopEgress(Recording $recording): array
    {
        try {
            $egressClient = new EgressServiceClient(
                'https://' . $recording->getRoom()->getServer()->getUrl(),
                $recording->getRoom()->getServer()->getAppId(),
                $recording->getRoom()->getServer()->getAppSecret()
            );

            $egressClient->stopEgress(
                $recording->getRecordingId()
            );
        } catch (\Throwable $exception) {
            $this->logger->error('Could not stop the recording', ['recording' => $recording->getId(), 'exception' => $exception]);
            return ['error' => true, 'message' => 'Could not stop the recording'];
        } finally {
            $recording->setUser(null);
            $this->entityManager->persist($recording);
            $this->entityManager->flush();
        }

        return ['error' => false];
    }
}