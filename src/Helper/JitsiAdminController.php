<?php

namespace App\Helper;

use App\Entity\User;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class JitsiAdminController extends AbstractController
{
    public function __construct(
        protected readonly ManagerRegistry       $doctrine,
        protected readonly TranslatorInterface   $translator,
        protected readonly LoggerInterface       $logger,
        protected readonly ParameterBagInterface $parameterBag
    ) {
    }

    /**
     * @return User|null
     */
    public function getUser(): ?UserInterface
    {
        $user = parent::getUser();
        return $user instanceof User ? $user : null;
    }

    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    public function getDoctrine(): ManagerRegistry
    {
        return $this->doctrine;
    }

    protected function getSessionUser(SessionInterface $session): ?User
    {
        $user = $this->getUser();

        // find(null) throws an ORM exception, e.g. after the guest session has expired
        if (!$user && $session->get('userId') !== null) {
            $user = $this->doctrine->getRepository(User::class)->find($session->get('userId'));
        }

        return $user;
    }
}
