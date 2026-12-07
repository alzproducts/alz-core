<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Controllers;

use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\CustomerService\Exceptions\CustomerServiceAgentNotFoundException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Presentation\Http\HelpScout\Resources\AgentProfileResource;

final readonly class ProfileController
{
    public function __construct(
        private CachingHelpScoutService $service,
    ) {}

    /**
     * @throws CustomerServiceAgentNotFoundException When agent email not found in HelpScout
     * @throws ExternalServiceUnavailableException When HelpScout API unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function __invoke(AuthenticatedUser $user): AgentProfileResource
    {
        return new AgentProfileResource($this->service->getAgentProfile($user->email));
    }
}
