# Common Linting Errors & Solutions

Work through this guide before adding a suppression. A suppression that is still needed takes the form its error's section below names; with no section, a scoped `phpstan.neon` entry. Never disable a rule.

## General

- PHPStan v2 reads `@phpstan-ignore-next-line` inside a docblock as targeting the next annotation line (an error on a `@throws` or `@param` line); at the end of a docblock it targets the code line. Use `@phpstan-ignore-next-line` in a `//` comment, not a `/** */` docblock, for `@phpstan-ignore` on a code line.
- Symplify naming rules cover `database/`: an interface lives in a `Contracts` namespace with an `Interface` suffix, and an abstract class takes an `Abstract` prefix.
- Pint's `mb_str_functions` fixer rewrites `strlen()` to `mb_strlen()`. Where the code needs a byte count, write `mb_strlen($s, '8bit')`.

## shipmonk.checkedExceptionInCallable

A checked exception thrown inside a closure, arrow function or first-class callable. Pick the first option that applies:

1. You own the method taking the closure and it calls it immediately: add `@param-immediately-invoked-callable` to the parameter. Canonical: `ResilientCacheInterface::remember`.
2. A third-party method always calls the closure immediately: add it to `immediatelyCalledCallables` under `shipmonkRules.forbidCheckedExceptionInCallable` in `phpstan.neon`.
3. A third-party method propagates the closure's exceptions safely without calling it immediately: add it to `allowedCheckedExceptionCallables` in the same block.
4. One-off case: inline `@phpstan-ignore` with the reason in parentheses.
5. A whole directory follows the pattern (`app/Providers/*`, `routes/*`): a path-based entry in `phpstan.neon`.
6. Otherwise refactor the closure to avoid the checked exception.

## shipmonk.checkedExceptionInYieldingMethod

A generator throws during iteration, not at call time. Update the docblock with an `IMPORTANT: Exceptions throw during iteration` note and a `@throws X During iteration` line, then add the file to the path-based ignore in `phpstan.neon`. The docblock update is mandatory.

## missingType.checkedException with @param-immediately-invoked-callable

PHPStan attributes the closure's exceptions to the caller and cannot see the callee's catch blocks. Do not add `@throws` to the public method: the exceptions are caught and translated inside it. Put `// @phpstan-ignore missingType.checkedException, ...` on its own line directly before the closure, repeating the identifier once per exception type on that line. Canonical: `LinnworksHttpTransport`.
