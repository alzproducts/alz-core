<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\MatchOneOfTheseNames;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotExtend;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Expression\ForClasses\NotHaveNameMatching;
use Arkitect\Expression\ForClasses\NotResideInTheseNamespaces;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;
use Webmozart\Assert\Assert;

return static function (Config $config): void {
    $classSet = ClassSet::fromDir(__DIR__ . '/app');

    $rules = [];

    $domain         = 'App\Domain';
    $application    = 'App\Application';
    $infrastructure = 'App\Infrastructure';
    $presentation   = 'App\Presentation';

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($domain))
                   ->should(
                       new NotHaveDependencyOutsideNamespace(
                           $domain,
                           [
                               'DateTime',
                               'DateTimeImmutable',
                               'DateTimeZone',
                               'DateTimeInterface',
                               'DateInterval',
                               'DatePeriod',
                               'RuntimeException',
                               'InvalidArgumentException',
                               'LogicException',
                               'ValueError',
                               'Exception',
                               'Throwable',
                               'Override',
                               Assert::class,
                           ],
                       ),
                   )
                   ->because('the Domain layer should be self-contained and not depend on any other layer.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($application))
                   ->should(
                       new NotHaveDependencyOutsideNamespace(
                           $application,
                           [
                               $domain,
                               'DateTime',
                               'DateTimeImmutable',
                               'DateTimeZone',
                               'DateTimeInterface',
                               'DateInterval',
                               'DatePeriod',
                               'Psr\Log\LoggerInterface',
                               'Illuminate\Contracts\Events',
                               'Psr\SimpleCache\CacheInterface',
                               'Closure',
                               'Generator',
                               'Spatie\LaravelData',
                               Assert::class,
                               'RuntimeException',
                               'LogicException',
                               'Exception',
                               'Throwable',
                               'Psr\SimpleCache\CacheException',
                               'Override',
                           ],
                       ),
                   )
                   ->because('the Application layer can only depend on the Domain layer.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($infrastructure))
                   ->should(
                       new NotHaveDependencyOutsideNamespace(
                           $infrastructure,
                           [
                               $application,
                               $domain,
                               'Illuminate',
                               'DateTime',
                               'DateTimeImmutable',
                               'DateTimeZone',
                               'DateTimeInterface',
                               'DateInterval',
                               'DatePeriod',
                               Assert::class,
                               'Exception',
                               'RuntimeException',
                               'InvalidArgumentException',
                               'LogicException',
                               'ValueError',
                               'Throwable',
                               'JsonException',
                               'Spatie\LaravelData',
                               'Carbon\*',
                               'Closure',
                               'Generator',
                               'Google*',
                               'GuzzleHttp*',
                               'Microsoft*',
                               'QuickBooksOnline*',
                               'HelpScout*',
                               'TheIconic*',
                               'libphonenumber*',
                               'SoapClient',
                               'SoapFault',
                               'SoapVar',
                               'ZipArchive',
                               'Psr',
                               'League\Flysystem',
                               'XMLReader',
                               'SimpleXMLElement',
                               'PDOException',
                               'Override',
                               'Laravel\Horizon',
                               'Sentry*',
                               'Monolog*',
                               'Symfony\Component\HttpFoundation',
                               'Random\RandomException',
                               'Reflection*',
                               'BackedEnum',
                               'Firebase\JWT',
                               'Jcupitt\Vips',
                               'Spatie\ImageOptimizer',
                               'stdClass',
                           ],
                       ),
                   )
                   ->because('the Infrastructure layer implements interfaces from Application and Domain layers.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($presentation))
                   ->andThat(new NotResideInTheseNamespaces('App\Presentation\Console\Commands\Dev'))
                   ->should(
                       new NotHaveDependencyOutsideNamespace(
                           $presentation,
                           [
                               $application,
                               $domain,
                               'Illuminate',
                               'Carbon',
                               'DateTime',
                               'DateTimeImmutable',
                               'DateTimeZone',
                               'DateTimeInterface',
                               'DateInterval',
                               'DatePeriod',
                               'RuntimeException',
                               'InvalidArgumentException',
                               'LogicException',
                               'Exception',
                               'Throwable',
                               'Override',
                               'Closure',
                               'BackedEnum',
                               'Symfony\Component\HttpFoundation',
                               'Symfony\Component\HttpKernel',
                               'Spatie\LaravelData',
                           ],
                       ),
                   )
                   ->because(
                       'the Presentation layer uses Application services and may handle Domain objects they return.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces(
                       'App\Presentation\Http\Controllers',
                       'App\Presentation\Http\*\Controllers',
                   ))
                   ->should(new HaveNameMatching('*Controller'))
                   ->because('Controllers should have a "Controller" suffix for clarity.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($presentation))
                   ->andThat(new NotHaveNameMatching('*Exception'))
                   ->should(new MatchOneOfTheseNames(['*Controller', '*Command', '*Middleware', '*Parser', '*Resource', '*Request', '*Trait', '*Factory', '*DTO', '*Mapper', '*Notification', '*Enum']))
                   ->because(
                       'Presentation layer classes should be clearly identifiable as controllers, commands, middleware, parsers, resources, form requests, traits, factories, DTOs, mappers, notifications, or enums.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($application))
                   ->andThat(new NotHaveNameMatching('CacheTimesTrait'))
                   ->andThat(new NotResideInTheseNamespaces(
                       'App\Application\HelpScout\Config',
                       'App\Application\Enums',
                       'App\Application\Catalog\Enums',
                       'App\Application\Checkout\Enums',
                       'App\Application\ContactSubmission\Enums',
                       'App\Application\Conversion\Enums',
                       'App\Application\HelpScout\Queries\Conversation\Enums',
                       'App\Application\Inventory\Enums',
                       'App\Application\Linnworks\Enums',
                       'App\Application\Notifications\Enums',
                       'App\Application\QuickBooks\OrderSync\Enums',
                       'App\Application\Shopwired\Enums',
                   ))
                   ->should(
                       new MatchOneOfTheseNames(['*UseCase', '*Service', '*Transformer', '*Formatter', '*Parser', '*Sorter', '*Resolver', '*Interface', '*DTO', '*Exception', '*Result', '*Params', '*Command', '*Validator']),
                   )
                   ->because(
                       'Application layer classes should be clearly identifiable as use cases, services, transformers, formatters, parsers, sorters, resolvers, interfaces, commands, validators, or parameter objects.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Interface'))
                   ->andThat(new NotHaveNameMatching('DomainConvertibleInterface'))
                   ->andThat(new NotHaveNameMatching('DomainConvertibleChildInterface'))
                   ->andThat(new NotHaveNameMatching('DtoConvertibleInterface'))
                   ->andThat(new NotHaveNameMatching('PaginatableQueryParamsInterface'))
                   ->andThat(new NotHaveNameMatching('EloquentDomainMappableInterface'))
                   ->andThat(new NotHaveNameMatching('LinnworksTransportInterface'))
                   ->andThat(new NotHaveNameMatching('LinnworksQueryInterface'))
                   ->andThat(new NotHaveNameMatching('ShopwiredTransportInterface'))
                   ->andThat(new NotHaveNameMatching('MixpanelTransportInterface'))
                   ->should(new NotResideInTheseNamespaces($infrastructure))
                   ->because(
                       'Public interfaces belong in Domain or Application layers. Infrastructure implements contracts defined by higher layers.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Interface'))
                   ->should(
                       new ResideInOneOfTheseNamespaces(
                           'App\Domain\Contracts',
                           'App\Domain\*\Contracts',
                           'App\Application\Contracts',
                           'App\Infrastructure\Contracts',
                           'App\Infrastructure\*\Contracts',
                       ),
                   )
                   ->because('Interfaces must be organized in Contracts subdirectories for easy discovery.');

    $rules[] = Rule::allClasses()
                   ->that(
                       new ResideInOneOfTheseNamespaces(
                           'App\Domain\Contracts',
                           'App\Domain\*\Contracts',
                           'App\Application\Contracts',
                       ),
                   )
                   ->should(new HaveNameMatching('*Interface'))
                   ->because('Contracts directories should only contain interfaces, not implementations.');

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*DTO'))
                   ->should(new NotResideInTheseNamespaces($domain))
                   ->because(
                       'DTOs are data transfer formats for Infrastructure/Application layers. Domain should only contain ValueObjects representing pure business concepts.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\*\DTOs'))
                   ->should(new HaveNameMatching('*DTO'))
                   ->because('Classes in DTOs/ directories must have "DTO" suffix for clarity.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure\*\Responses'))
                   ->should(new HaveNameMatching('*Response'))
                   ->because(
                       'API response classes should have "Response" suffix to distinguish them from Domain objects.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($domain))
                   ->should(new ResideInOneOfTheseNamespaces(
                       'App\Domain\ValueObjects',
                       'App\Domain\*\ValueObjects',
                       'App\Domain\Entities',
                       'App\Domain\*\Entities',
                       'App\Domain\Enums',
                       'App\Domain\*\Enums',
                       'App\Domain\Exceptions',
                       'App\Domain\Exceptions\*',
                       'App\Domain\*\Exceptions',
                       'App\Domain\Contracts',
                       'App\Domain\*\Contracts',
                       'App\Domain\*\Concerns',
                       'App\Domain\*\Commands',
                       'App\Domain\*\Resolvers',
                       'App\Domain\*\Transformers',
                       'App\Domain\*\Events',
                       'App\Domain\*\Validators',
                   ))
                   ->because(
                       'Domain classes must be organized into Value Objects, Entities, Enums, Exceptions, '
                       . 'Contracts, Concerns, Commands, Resolvers, Transformers, Events, or Validators subdirectories for discoverability and maintainability.',
                   );

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Validator'))
                   ->andThat(new ResideInOneOfTheseNamespaces($domain))
                   ->should(new ResideInOneOfTheseNamespaces('App\Domain\*\Validators'))
                   ->because('Domain validators must reside in Validators/ subdirectories alongside their domain concept.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Domain\*\Validators'))
                   ->should(new MatchOneOfTheseNames(['*Validator', '*Result']))
                   ->because('Validators/ directories may only contain *Validator and *Result classes.');

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Exception'))
                   ->should(new ResideInOneOfTheseNamespaces(
                       'App\Domain\Exceptions',
                       'App\Domain\Exceptions\*',
                       'App\Domain\*\Exceptions',
                       'App\Application\Exceptions',
                       'App\Application\*\Exceptions',
                       'App\Infrastructure\Exceptions',
                       'App\Infrastructure\*\Exceptions',
                       'App\Presentation\*\Exceptions',
                   ))
                   ->because(
                       'All exception classes must reside in Exceptions/ subdirectories '
                       . 'and end with Exception suffix for clarity and consistency.',
                   );

    foreach (['RateLimitException', 'HttpTimeoutException', 'SyncFailedException', 'ApiErrorException'] as $genericException) {
        $rules[] = Rule::allClasses()
                       ->that(new ResideInOneOfTheseNamespaces($domain))
                       ->should(new NotHaveNameMatching($genericException))
                       ->because(
                           'Domain exceptions name a business state: report a failed external service as '
                           . 'ExternalServiceUnavailableException with retryAfter and an API contract violation as InvalidApiResponseException.',
                       );
    }

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Event'))
                   ->should(new ResideInOneOfTheseNamespaces(
                       'App\Domain\Events',
                       'App\Domain\*\Events',
                   ))
                   ->because('Events represent business concepts and must reside in Domain layer Events/ subdirectories.');

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Listener'))
                   ->should(new ResideInOneOfTheseNamespaces(
                       'App\Infrastructure\Listeners',
                       'App\Infrastructure\*\Listeners',
                   ))
                   ->because('Listeners handle side effects and must reside in Infrastructure layer Listeners/ subdirectories.');

    $rules[] = Rule::allClasses()
                   ->that(new HaveNameMatching('*Validator'))
                   ->should(new ResideInOneOfTheseNamespaces(
                       'App\Domain\*\Validators',
                       'App\Application\*\Validators',
                   ))
                   ->because('Validators must be co-located with their concept (Domain or Application Validators/ subdirectories), not in a top-level catch-all.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure\Catalog\Queries\ProductList'))
                   ->andThat(new MatchOneOfTheseNames(['*Assembler', '*Row']))
                   ->should(new NotDependsOnTheseNamespaces([
                       'App\*Repository',
                       'App\*Client',
                       'App\Infrastructure\Database',
                       'Illuminate\Config',
                       'Illuminate\Container',
                       'Illuminate\Contracts\Config',
                       'Illuminate\Contracts\Container',
                       'Illuminate\Contracts\Foundation',
                       'Illuminate\Database',
                       'Illuminate\Foundation',
                       'Illuminate\Support\Facades',
                   ]))
                   ->because('the products list builder may read only the fingerprinted list_inputs row and shared inputs.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($presentation))
                   ->should(new NotExtend('Illuminate\Foundation\Http\FormRequest'))
                   ->because('Presentation validates requests with Spatie Data classes, not Laravel FormRequests.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure\*\Requests'))
                   ->should(new IsFinal())
                   ->because('Infrastructure request DTOs are closed to inheritance.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure\*\Requests'))
                   ->should(new NotDependsOnTheseNamespaces([
                       $application,
                       'Illuminate\Support\Facades',
                       'Illuminate\Container',
                       'Illuminate\Contracts\Container',
                   ]))
                   ->because('a Request is structural mapping: lookups and name-to-ID resolution belong in the UseCase.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App\Infrastructure\*\Responses', 'App\Infrastructure\*\Responses\*'))
                   ->andThat(new NotHaveNameMatching('*Interface'))
                   ->should(new IsFinal())
                   ->because('Infrastructure response DTOs are closed to inheritance.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($infrastructure))
                   ->andThat(new HaveNameMatching('Eloquent*Repository'))
                   ->should(new IsFinal())
                   ->because('Eloquent repositories are closed to inheritance.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces($infrastructure))
                   ->andThat(new HaveNameMatching('*ViewModel'))
                   ->should(new IsFinal())
                   ->because('Eloquent view models are closed to inheritance.');

    $rules[] = Rule::allClasses()
                   ->that(new ResideInOneOfTheseNamespaces('App'))
                   ->andThat(new NotHaveNameMatching('BingAdsTransport'))
                   ->andThat(new NotHaveNameMatching('BingAdsClientFactory'))
                   ->andThat(new NotHaveNameMatching('BingAdsCsvTransformer'))
                   ->should(new NotDependsOnTheseNamespaces(['Microsoft\BingAds']))
                   ->because('the Bing SOAP SDK is deprecated, end of life January 2027: build new Bing calls on the REST SDK (Microsoft\MsAds).');

    $rules[] = Rule::allClasses()
                   ->except(
                       'App\Domain\Shared\Money\ValueObjects\DecimalMoney',
                       'App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate',
                       'App\Domain\QuickBooks\OrderSync\ValueObjects\NetLinePrice',
                       'App\Application\QuickBooks\OrderSync\DTOs\DryRunOrderDTO',
                       'App\Application\QuickBooks\OrderSync\DTOs\GoodsLineDraftDTO',
                       'App\Application\QuickBooks\OrderSync\DTOs\ShippingLineDraftDTO',
                       'App\Application\QuickBooks\OrderSync\DTOs\SyncOrderDTO',
                       'App\Application\QuickBooks\OrderSync\DTOs\SyncOrderLineDTO',
                       'App\Application\QuickBooks\OrderSync\Resolvers\OrderTotalsResolver',
                       'App\Application\QuickBooks\OrderSync\Transformers\LineDraftTransformer',
                       'App\Application\QuickBooks\OrderSync\Transformers\SourceOrderTransformer',
                       'App\Application\Catalog\Results\ProductProfitExceptionDTO',
                       'App\Application\Catalog\Results\ProductProfitReportResult',
                       'App\Application\Catalog\Results\ProductProfitFiguresDTO',
                       'App\Infrastructure\Catalog\Repositories\ProductProfitExceptionQueryRepository',
                       'App\Infrastructure\Catalog\Repositories\ProductProfitReportQueryRepository',
                       'App\Presentation\Console\Commands\Dev\QuickBooksSandboxProofFactory',
                       'App\DevTools\PHPStan\Rules\Architecture\NoDecimalMoneyIdentityComparisonRule',
                   )
                   ->that(new ResideInOneOfTheseNamespaces('App'))
                   ->should(new NotDependsOnTheseNamespaces(['App\Domain\Shared\Money\ValueObjects\DecimalMoney']))
                   ->because('DecimalMoney is for QuickBooks sync money and computed report figures: all other code keeps Money until the planned money unification.');

    $config->add($classSet, ...$rules);
};
