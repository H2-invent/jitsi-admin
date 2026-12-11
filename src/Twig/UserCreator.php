<?php

namespace App\Twig;

use App\Service\UserCreatorService;

class UserCreator
{
    public function __construct(private readonly UserCreatorService $userCreatorService)
    {
    }

    #[\Twig\Attribute\AsTwigFunction(name: 'allowUserCreation')]
    public function allowUserCreation(): bool
    {
        return $this->userCreatorService->doAllowUserCreation();
    }
}
