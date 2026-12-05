<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Notifications\DTOs\AlertNotificationDataDTO;
use App\Application\Notifications\DTOs\PriceUpdateAlertDataDTO;
use App\Application\Notifications\DTOs\VariantSkuNotificationDataDTO;
use App\Application\Notifications\Enums\AlertAudience;
use App\Domain\ContactSubmission\ValueObjects\ContactSubmission;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\InvalidConfigurationException;
use App\Domain\ValueObjects\IntId;

interface ChatNotificationInterface
{
    /**
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function sendAlert(AlertAudience $audience, AlertNotificationDataDTO $data): void;

    /**
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function sendPriceUpdateAlert(PriceUpdateAlertDataDTO $data): void;

    /**
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function sendContactFormProcessed(
        IntId $conversationId,
        string $customerName,
        string $customerEmail,
    ): void;

    /**
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function sendContactFormFailed(
        ContactSubmission $submission,
        string $submissionId,
        string $errorMessage,
        ?bool $emailValid,
    ): void;

    /**
     * @throws InvalidConfigurationException
     * @throws ExternalServiceUnavailableException
     */
    public function sendVariantSkusGenerated(VariantSkuNotificationDataDTO $data): void;
}
