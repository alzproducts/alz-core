<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Application\Contracts\Shopwired\CategoryRepositoryInterface;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use Psr\Log\LoggerInterface;

final readonly class GetCategoryUseCase
{
    public function __construct(
        private CategoryRepositoryInterface $categoryRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param list<CategoryInclude> $includes
     *
     * @throws ResourceNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function execute(int $categoryId, FieldAccess $access, array $includes = []): GetCategoryResult
    {
        $this->logger->info('Getting category', $this->startLogContext($categoryId, $includes));

        $category = $this->categoryRepository->findCategoryForApi(
            IntId::from($categoryId),
            $includes,
        );

        $this->logger->info('Got category', [
            'category_id' => $categoryId,
            'title' => $category->title,
        ]);

        return new GetCategoryResult(
            category: $category,
            includes: $includes,
            customFields: $category->customFields?->visibleTo($access),
        );
    }

    /**
     * @param list<CategoryInclude> $includes
     *
     * @return array<string, mixed>
     */
    private function startLogContext(int $categoryId, array $includes): array
    {
        return [
            'category_id' => $categoryId,
            'includes' => \array_map(static fn(CategoryInclude $i): string => $i->value, $includes),
        ];
    }
}
