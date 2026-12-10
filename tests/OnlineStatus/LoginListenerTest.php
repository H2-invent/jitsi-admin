<?php

namespace App\Tests\OnlineStatus;

use App\Entity\User;
use App\EventListener\LoginListener;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class LoginListenerTest extends KernelTestCase
{
    /**
     * The unit tests below exercise the listener itself; this one also proves it is registered on
     * the dispatcher the AuthenticatorManager uses for the main firewall.
     */
    public function testListenerIsReachedThroughTheSecurityDispatcher(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        /** @var User $user */
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'test@local.de']);
        $user->setOnlineStatus(0);
        $entityManager->flush();

        self::getContainer()->get('security.event_dispatcher.main')
            ->dispatch($this->loginEventFor($user), LoginSuccessEvent::class);

        $entityManager->refresh($user);
        self::assertSame(1, $user->getOnlineStatus());
    }

    public function testStoredOfflineStatusIsClearedOnLogin(): void
    {
        $user = new User();
        $user->setOnlineStatus(0);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with($user);
        $entityManager->expects(self::once())->method('flush');

        (new LoginListener($entityManager, 1))($this->loginEventFor($user));

        self::assertSame(1, $user->getOnlineStatus());
    }

    public function testDefaultStatusIsNotWrittenAgain(): void
    {
        $user = new User();
        $user->setOnlineStatus(1);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        (new LoginListener($entityManager, 1))($this->loginEventFor($user));

        self::assertSame(1, $user->getOnlineStatus());
    }

    public function testTokenWithoutAppUserIsIgnored(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        (new LoginListener($entityManager, 1))($this->loginEventFor($this->createStub(UserInterface::class)));

        $this->addToAssertionCount(1);
    }

    private function loginEventFor(UserInterface $user): LoginSuccessEvent
    {
        return new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('login-test', static fn (): UserInterface => $user)),
            new UsernamePasswordToken($user, 'main', []),
            new Request(),
            null,
            'main'
        );
    }
}
