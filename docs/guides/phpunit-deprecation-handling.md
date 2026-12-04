# PHPUnit/Pest Deprecation Handling in PHP 8.4+

When tests pass but `make test` exits 1 because of a vendor deprecation (for example an implicit nullable parameter in a third-party SDK), the cause is autoload timing: PHP raises the deprecation when Composer loads the class, before PHPUnit's error handler is registered.

## Do not try

- `failOnDeprecation="false"`, `--do-not-fail-on-deprecation` and `ignoreIndirectDeprecations="true"`: Pest ignores them, and the handler is not active during autoload.
- PHPUnit baselines (`--generate-baseline`): they store test locations and break under random or parallel order.
- Inline `error_reporting()` in a test file: it covers one test, not the parallel suite.

## Fixes, best first

1. Upgrade the vendor package, and track a pending upgrade with a `phpstan-todo-by` entry in `todo.php`.
2. Isolate the triggering tests in their own suite in `phpunit.xml` and run it without `--parallel`.
3. Temporarily disable the triggering test file, and track its re-enablement in `todo.php` or an issue.
4. Last resort: a `set_error_handler` in the test bootstrap that suppresses `E_DEPRECATED` for the one vendor path. It hides every deprecation from that path.

## Suite overlap

`failOnWarning="true"` also fails on test suites that overlap (for example `tests/Unit` and `tests/Unit/Domain`). Define per-layer suites (`Domain`, `Application`, `Infrastructure`) without a parent `Unit` suite.
