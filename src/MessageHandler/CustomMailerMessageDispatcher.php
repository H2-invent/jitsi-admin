<?php

namespace App\MessageHandler;

use AllowDynamicProperties;
use App\Entity\Rooms;
use App\Message\CustomMailerMessage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

#[AllowDynamicProperties]
#[AsMessageHandler]
class CustomMailerMessageDispatcher
{
    public function __construct(
        private readonly MailerInterface        $mailer,
        private readonly ParameterBagInterface  $parameterBag,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface        $logger
    ) {
    }

    public function __invoke(CustomMailerMessage $customMailerMessage): void
    {
        $transport = Transport::fromDsn($customMailerMessage->getDsn());
        // The dsn contains the SMTP password and must not be logged.
        $this->logger->debug('We build the new Mailer from the dsn', ['host' => parse_url($customMailerMessage->getDsn(), PHP_URL_HOST)]);

        try {
            $transport->send($customMailerMessage->getEmail());
        } catch (\Exception $exception) {
            $roomId = $customMailerMessage->getRoomId();
            $sender = $customMailerMessage->getAbsender();
            $this->logger->error('Could not deliver the email', ['room' => $roomId, 'exception' => $exception]);
            if (!is_string($sender) || $sender === '') {
                // Nobody to inform: let the messenger retry and keep the message in the failure transport.
                throw $exception;
            }

            $room = $roomId !== null ? $this->entityManager->getRepository(Rooms::class)->find($roomId) : null;
            $this->sendNotdelivery($room, $sender, (string)$customMailerMessage->getTo(), $exception->getMessage());
        }
    }

    private function sendNotdelivery(?Rooms $room, string $to, string $wrongEmail, string $error): void
    {
        /** @var string $sender */
        $sender = $this->parameterBag->get('registerEmailAdress');
        /** @var string $senderName */
        $senderName = $this->parameterBag->get('registerEmailName');

        $message    = new Email()
            ->subject('Invalid email address ')
            ->from(new Address($sender, $senderName))
            ->to($to)
            ->html(
                '<h2>You tried to send an email with an invalid email address.:' . htmlspecialchars($wrongEmail) . '</h2>'
                . '<p>Reason:' . htmlspecialchars($error) . '</p>'
                . '<p>Please doublecheck the email address and try to resend the message again.</p>'
                . ($room ? sprintf('<br><p>%s: %s</p>', 'Room name', htmlspecialchars((string)$room->getName())) : '')
            );
        $this->logger->info('we send an email to', ['to' => $to]);
        $this->mailer->send($message);
    }
}
