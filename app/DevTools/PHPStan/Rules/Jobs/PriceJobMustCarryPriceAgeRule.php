<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Jobs;

use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use DateTimeInterface;
use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionProperty;

/**
 * A job that carries a price may run hours after a newer one was saved, so it must also carry what tells the two apart.
 *
 * @implements Rule<InClassNode>
 */
final readonly class PriceJobMustCarryPriceAgeRule implements Rule
{
    public function __construct(private ReflectionProvider $reflectionProvider) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        $declaration = $node->getOriginalNode();

        if (! $declaration instanceof Class_ || ! ConcreteJobClass::matches($class) || ! self::retriesAsPriceWrite($declaration) || ! $class->hasConstructor()) {
            return [];
        }

        $carried = self::constructorTypes($class);
        $priceHasNoAge = \array_any($carried, $this->isPrice(...)) && ! \array_any($carried, self::tellsPriceAge(...));

        return ! $priceHasNoAge ? [] : [
            RuleErrorBuilder::message('Job on RetryProfile::PriceWrite carries a price with neither the time of the change nor the earlier price.')
                ->identifier('alz.priceJobMustCarryPriceAge')
                ->tip('Take a DateTimeImmutable or an EarlierPrices from the code that queues the job, and leave a newer price alone in handle().')
                ->build(),
        ];
    }

    /** @return list<Type> */
    private static function constructorTypes(ClassReflection $class): array
    {
        $types = [];

        foreach ($class->getConstructor()->getVariants() as $variant) {
            foreach ($variant->getParameters() as $parameter) {
                $types[] = $parameter->getType();
            }
        }

        return $types;
    }

    private static function retriesAsPriceWrite(Class_ $job): bool
    {
        return new NodeFinder()->findFirst(
            $job->getMethod('retryProfile')->stmts ?? [],
            static fn(Node $node): bool => $node instanceof ClassConstFetch
                && $node->class instanceof Name
                && $node->class->toString() === RetryProfile::class
                && $node->name instanceof Identifier
                && $node->name->toString() === RetryProfile::PriceWrite->name,
        ) !== null;
    }

    private static function tellsPriceAge(Type $type): bool
    {
        $required = TypeCombinator::removeNull($type);

        return ! TypeCombinator::containsNull($type)
            && (new ObjectType(DateTimeInterface::class)->isSuperTypeOf($required)->yes()
                || new ObjectType(EarlierPrices::class)->isSuperTypeOf($required)->yes());
    }

    private function isPrice(Type $type): bool
    {
        return TypeCombinator::removeNull($type)->isFloat()->yes()
            || \array_any($type->getReferencedClasses(), $this->holdsMoney(...));
    }

    private function holdsMoney(string $className): bool
    {
        if ($className === Money::class) {
            return true;
        }

        if ($className === EarlierPrices::class || ! $this->reflectionProvider->hasClass($className)) {
            return false;
        }

        return self::hasMoneyProperty($this->reflectionProvider->getClass($className));
    }

    private static function hasMoneyProperty(ClassReflection $class): bool
    {
        return \array_any(
            $class->getNativeReflection()->getProperties(),
            static fn(ReflectionProperty $property): bool => \in_array(
                Money::class,
                $class->getNativeProperty($property->getName())->getReadableType()->getReferencedClasses(),
                true,
            ),
        );
    }
}
