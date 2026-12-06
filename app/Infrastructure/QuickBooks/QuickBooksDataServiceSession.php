<?php

declare(strict_types=1);

namespace App\Infrastructure\QuickBooks;

use QuickBooksOnline\API\DataService\DataService;

final readonly class QuickBooksDataServiceSession
{
    public function __construct(
        public DataService $dataService,
        public QuickBooksCurlHttpClient $httpClient,
    ) {}
}
