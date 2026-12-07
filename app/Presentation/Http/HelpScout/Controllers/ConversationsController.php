<?php

declare(strict_types=1);

namespace App\Presentation\Http\HelpScout\Controllers;

use App\Application\HelpScout\Queries\ConversationQueryParams;
use App\Application\HelpScout\Services\CachingHelpScoutService;
use App\Application\HelpScout\UseCases\GetConversationsUseCase;
use App\Application\HelpScout\UseCases\GetEscalationsUseCase;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\CustomerService\Exceptions\CustomerServiceAgentNotFoundException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\ConfigurationNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Presentation\Http\HelpScout\Resources\ConversationResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

final readonly class ConversationsController
{
    public function __construct(
        private CachingHelpScoutService $service,
        private GetConversationsUseCase $getConversations,
    ) {}

    /**
     * @throws CustomerServiceAgentNotFoundException When agent email not found in HelpScout
     * @throws ExternalServiceUnavailableException When HelpScout API unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function assigned(Request $request, AuthenticatedUser $user): ResourceCollection
    {
        $forceRefresh = (bool) $request->attributes->get('forceRefresh', false);
        $params = ConversationQueryParams::assigned($this->resolveAgentId($user));
        $conversations = $this->getConversations->execute($params, forceRefresh: $forceRefresh);

        return ConversationResource::collection($conversations);
    }

    /**
     * @throws CustomerServiceAgentNotFoundException When agent email not found in HelpScout
     * @throws ExternalServiceUnavailableException When HelpScout API unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function todos(Request $request, AuthenticatedUser $user): ResourceCollection
    {
        $forceRefresh = (bool) $request->attributes->get('forceRefresh', false);
        $params = ConversationQueryParams::todos($this->resolveAgentId($user));
        $conversations = $this->getConversations->execute($params, forceRefresh: $forceRefresh);

        return ConversationResource::collection($conversations);
    }

    /**
     * @throws ExternalServiceUnavailableException When HelpScout API unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function negativeReviews(Request $request): ResourceCollection
    {
        $forceRefresh = (bool) $request->attributes->get('forceRefresh', false);
        $params = ConversationQueryParams::negativeReviews();
        $conversations = $this->getConversations->execute($params, forceRefresh: $forceRefresh);

        return ConversationResource::collection($conversations);
    }

    /**
     * @throws ConfigurationNotFoundException When escalations config missing or disabled
     * @throws DatabaseOperationFailedException On query failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When HelpScout API or database unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws MalformedStoredDataException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    public function escalations(Request $request, GetEscalationsUseCase $useCase): ResourceCollection
    {
        $forceRefresh = (bool) $request->attributes->get('forceRefresh', false);
        $conversations = $useCase->execute(forceRefresh: $forceRefresh);

        return ConversationResource::collection($conversations);
    }

    /**
     * @throws CustomerServiceAgentNotFoundException When agent email not found in HelpScout
     * @throws ExternalServiceUnavailableException When HelpScout API unavailable
     * @throws InvalidApiResponseException When API response structure is invalid
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     */
    private function resolveAgentId(AuthenticatedUser $user): int
    {
        return $this->service->getAgentProfile($user->email)->id;
    }
}
