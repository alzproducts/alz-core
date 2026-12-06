<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Responses;

use Illuminate\Http\JsonResponse;

final readonly class ApiErrorResponseDTO
{
    /**
     * @param array<string, mixed>|null $errors Field-level validation errors (null = omitted from response)
     */
    public function __construct(
        public ApiErrorTypeEnum $type,
        public string $message,
        public int $status,
        public ?array $errors = null,
    ) {}

    public function toJsonResponse(): JsonResponse
    {
        $body = [
            'type' => $this->type->value,
            'message' => $this->message,
        ];

        if ($this->errors !== null) {
            $body['errors'] = $this->errors;
        }

        return new JsonResponse(['error' => $body], $this->status);
    }
}
