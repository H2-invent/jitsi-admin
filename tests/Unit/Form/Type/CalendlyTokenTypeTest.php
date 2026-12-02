<?php

namespace App\Tests\Unit\Form\Type;

use App\Entity\Server;
use App\Entity\User;
use App\Form\CalendlyTokenType;

class CalendlyTokenTypeTest extends FormTypeTestCase
{
    public function testSubmitMapsServerAndTokenToUser(): void
    {
        $server = $this->entityManager()->getRepository(Server::class)->findOneBy([]);
        $user = new User();

        $form = $this->formFactory()->create(
            CalendlyTokenType::class,
            $user,
            ['server' => [$server], 'csrf_protection' => false]
        );
        $form->submit(['calendlyServer' => $server->getId(), 'calendly_token' => 'the-token']);

        self::assertTrue($form->isValid());
        self::assertSame('the-token', $user->getCalendlyToken());
        self::assertSame($server->getId(), $user->getCalendlyServer()->getId());
    }

    public function testSubmitUnknownServerIsInvalid(): void
    {
        $server = $this->entityManager()->getRepository(Server::class)->findOneBy([]);

        $form = $this->formFactory()->create(
            CalendlyTokenType::class,
            new User(),
            ['server' => [$server], 'csrf_protection' => false]
        );
        $form->submit(['calendlyServer' => 999999, 'calendly_token' => 'the-token']);

        self::assertFalse($form->isValid());
    }
}
