<?php

namespace App\EventListener;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener(event: LoginSuccessEvent::class)]
class LoginListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'LAF_DEFAULT_ONLINE_STATUS')]
        private readonly int $defaultOnlineStatus,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        // online_status is the account's manual override: LogoutListener leaves it at 0 and the
        // websocket JWT carries it as the user's presence. Without clearing that leftover here, an
        // account that logged out once keeps being reported "offline" for ad-hoc calls however many
        // live websocket sockets it has.
        if ($user->getOnlineStatus() === $this->defaultOnlineStatus) {
            return;
        }

        $user->setOnlineStatus($this->defaultOnlineStatus);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
    }
}
